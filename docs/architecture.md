# Arquitectura

## Stack

- Laravel 12 / PHP 8.2+
- MariaDB
- Laravel Sanctum (autenticación API)
- Spatie Laravel Permission 6.x (roles y permisos)
- API REST

## Patrón: monolito modular

El backend es un monolito con organización por dominios bajo `app/Domains/`:

```
app/Domains/
├── AccessControl/   # Usuarios, roles, permisos, autenticación, acceso a sucursales
├── Branches/        # Sucursales: CRUD, estado y gestión de usuarios por sucursal
├── Customers/       # Clientes: CRUD, estado, fotos, CI como identificador y lookup por código
├── Memberships/     # Planes, promociones, membresías, snapshots y libro de sesiones
├── Attendance/      # Asistencia: check-in por CI, registro manual, sesión de invitado y descuento de sesiones
├── Payments/        # Pagos: registro inmutable al contratar, al cobrar invitado o al vender y consultas
├── Products/        # Catálogo de productos por sucursal (precio y stock) y ventas con anulación
├── Reports/         # Reportes de solo lectura (dashboard, ingresos, asistencias, membresías, clientes, productos por vencer, cierre de caja por personal)
└── Settings/        # Configuración global clave/valor (precio de sesión de invitado)
```

Cada dominio expone las siguientes capas:

| Capa | Responsabilidad |
|---|---|
| `Controllers/` | Delgados: reciben request, validan con FormRequest, llaman Services, retornan Resources |
| `Services/` | Toda la lógica de negocio de un dominio específico |
| `Models/` | Modelos Eloquent del dominio |
| `Requests/` | FormRequests de validación |
| `Resources/` | API Resources / ResourceCollections |
| `Policies/` | Autorización |

## Reglas de dependencias

- Los Controllers nunca contienen lógica de negocio.
- Un Service no debe importar Controllers ni Requests.
- Entre dominios, la comunicación se hace vía Services (`app(Service::class)` dentro de transacciones).
- No crear dependencias circulares entre dominios.

## Autenticación y autorización (AccessControl)

Capas de control, de más general a más específica:

1. **Sanctum** (`auth:sanctum`): exige token válido en todas las rutas protegidas.
2. **Middleware `active.user`** (`EnsureUserIsActive`): rechaza con 403 a usuarios con `status = inactive`.
3. **`Gate::before`** en `AppServiceProvider`: si el usuario tiene el rol `super-admin`, toda habilidad se concede globalmente (acceso global).
4. **Permisos Spatie**: checks `users.*`, `roles.*`, `permissions.view`, `branches.*`, `customers.*`, `membership-plans.*`, `promotions.*`, `memberships.*`, `attendances.*`, `payments.*`, `products.*`, `sales.*`, `reports.*`, `settings.*` vía Policies y `Gate::authorize`.
   - `BranchPolicy` (en AccessControl, registrado en `AppServiceProvider`): `viewAny`/`view` → `branches.view`; `create` → `branches.create`; `update`/`delete` → permiso + acceso a la sucursal; `viewUsers` → `users.view` + acceso; `manageUsers` → `users.assign-branches` + acceso.
   - `CustomerPolicy` (en Customers): `viewAny`/`view` → `customers.view`; `create` → `customers.create`; `update` → `customers.update` + acceso a `registro_branch_id`; `delete` → `customers.delete` + acceso; `changeStatus` → `customers.change-status` + acceso; `uploadPhoto`/`deletePhoto` → permiso + acceso; `lookupCode` → `customers.lookup` (autorización dedicada para la consulta por código —igual al CI—, payload mínimo y sin filtro de sucursal).
   - `MembershipPlanPolicy` (en Memberships): `viewAny` → `membership-plans.view`; `view` → permiso + (plan global visible para cualquiera con el permiso, plan de sucursal solo para esa sucursal); `create` → `membership-plans.create` (el acceso a la sucursal destino se valida en el Service); `update`/`changeStatus` → permiso + acceso a la sucursal del plan, y los planes globales (`branch_id null`) solo son editables por roles globales.
   - `PromotionPolicy` (en Memberships): permiso puro (`promotions.*`) sin filtro de sucursal; la exclusión de roles de sucursal en `create`/`update`/`change-status` la impone la matriz de permisos en los seeders.
   - `MembershipPolicy` (en Memberships): `viewAny` → `memberships.view`; `view`/`update`/`changeStatus`/`sessionsView`/`sessionsAdjust` → permiso (`memberships.*`) + acceso a `branch_id` de la membresía; `create` → `memberships.create` (la sucursal de contratación se valida en el Service vía `BranchAccessService`).
   - `AttendancePolicy` (en Attendance): `viewAny` → `attendances.view`; `view` → `attendances.view` + acceso a `branch_id`; `create` → `attendances.create` (check-in y sesión de invitado); `createManual` → `attendances.create-manual`; `summary` → `attendances.summary`. Los listados además se restringen a las sucursales accesibles salvo `attendances.view-all` (solo super-admin y admin-general).
   - `ProductPolicy` (en Products): `viewAny` → `products.view`; `view` → `products.view` + acceso a la sucursal del producto; `create` → `products.create` (el acceso a `branch_id` se valida en el Service); `update`/`changeStatus` → permiso (`products.update`/`products.change-status`) + acceso a la sucursal.
   - `SalePolicy` (en Products): `viewAny` → `sales.view`; `view` → `sales.view` + acceso a la sucursal; `create` → `sales.create` (+ `payments.create` en el FormRequest, ya que la venta cobra); `void` → `sales.void` + acceso a la sucursal. La validación de la sucursal de destino de la venta se hace en el Service vía `BranchAccessService`.
   - `ReportPolicy` (en Reports): `viewAny` → `reports.view` (permiso puro sin filtro de sucursal; el scope por sucursales se aplica en el Service). No hay `view`: los reportes son endpoints únicos sin recurso individual.
   - `SettingPolicy` (en Settings): `update` → `settings.update` (permiso puro; la lectura solo exige autenticación en el FormRequest).
5. **`BranchAccessService`**: única fuente de verdad para verificar el acceso de un usuario a una sucursal (`canAccessBranch` / `assertCanAccessBranch`). Todo `branch_id` recibido del frontend pasa por aquí antes de usarse — incluido `registro_branch_id` en el registro/actualización de clientes.
   - **Acceso global**: `super-admin` y `admin-general` (mediante `User::hasGlobalBranchAccess()`) acceden a **todas** las sucursales, incluidas las creadas después de asignar el rol — sin hooks ni eventos, la regla se evalúa en cada consulta.
   - **Resto de usuarios**: solo las sucursales registradas en `branch_user`.
6. **Regla de auto-elevación**: solo un `super-admin` puede asignar el rol `super-admin` (validado en `StoreUserRequest` y reforzado en `UserService`).
7. **Sucursal predeterminada**: `UserBranchService::assign()` toma un `lockForUpdate` sobre la fila del usuario dentro de la transacción antes de modificar `is_default`, garantizando a lo sumo una sucursal predeterminada ante concurrencia.

Los controles visuales del frontend nunca son el mecanismo de seguridad.

## Modelo de datos de acceso

- `User.status`: `active` | `inactive` (usuarios inactivos no pueden autenticarse ni operar; los tokens previamente emitidos quedan bloqueados por el middleware `active.user`).
- `branches`: sucursales (`code` único).
- `branch_user`: relación usuario↔sucursal con `is_default` y unicidad `(user_id, branch_id)`.
- `customers`: clientes con `registro_branch_id`, `ci` obligatorio (1–10 dígitos, unique) como identificador, `codigo` unique global (copia del CI), soft deletes y `fotografia` como ruta de archivo.
- `membership_plans`: planes globales (`branch_id null`) o por sucursal; `tipo_membresia` (`por_tiempo`|`por_sesion`|`hibrido`) con `dias_duracion` (obligatorio en los tres tipos vía API; ventana de fechas para planes por sesión) y `total_sesiones` (`NULL` solo para `por_tiempo`); `precio`, `access_scope` (`single_branch`|`all_branches`), `domingo_acceso` y `estado` (`activo`|`inactivo`); soft deletes.
- `promotions`: promociones globales con `tipo_descuento` (`porcentaje` 0–100 | `fixed` > 0), rango de fechas y soft deletes; relacionadas con planes vía el pivot `membership_plan_promotion` (con timestamps).
- `memberships`: contratos con snapshots congelados al momento de contratar (`tipo_membresia_snapshot`, `dias_duracion_snapshot`, `total_sesiones_snapshot`, `access_scope_snapshot`, `domingo_acceso_snapshot`, `precio_original`, `cantidad_descuento`, `precio_final`), `fecha_inicio`/`fecha_fin`, `estado` derivable (`pendiente`|`activo`|`expirado`|`suspendido`|`cancelado`), `created_by` y soft deletes.
- `membership_session_movements`: ledger de sesiones sin soft deletes; `tipo_movimiento` (`credit`|`debit`|`adjustment`) y `cantidad` firmada (+/− para `adjustment`); el saldo siempre se calcula como `Σcredit + Σadjustment − Σdebit` (no existe columna editable de saldo). `debit` lo consume Attendance al registrar ingresos.
- `attendances`: registro histórico de ingresos sin soft deletes ni endpoints de edición/borrado; `customer_id`/`membership_id`/`branch_id` (FK restrict; `membership_id` **nullable** para sesiones de invitado), `asistencia`, `tipo_asistencia` (`teclado`|`manual`|`invitado`), `session_consumida`, `session_movement_id`, `registrado_por`, `notas` y `idempotency_key` única (NULL libre) para reintentos idempotentes; múltiples ingresos diarios por cliente permitidos.
- `payments`: registro financiero inmutable; `membership_id` unique **nullable** (o `attendance_id` unique enlazado a la asistencia para cobros de invitado, o `sale_id` unique enlazado a la venta para ventas de productos), `importe` siempre > 0 calculado por backend.
- `products`: catálogo **por sucursal** (`branch_id` obligatorio) con `precio` > 0, `stock` entero ≥ 0, `codigo` unique compuesto `(branch_id, codigo)`, `fecha_vencimiento` opcional (date, solo informativo: nunca bloquea la venta; el control es `GET /reports/products-expiring`), `estado` (`activo`|`inactivo`) y soft deletes; sin `DELETE` (baja por estado).
- `sales` + `sale_items`: venta multi-item con `fecha_venta` (`America/La_Paz`), `vendido_por` (usuario que hizo la venta, seleccionable vía `user_id`; default: usuario logueado), `total` calculado por backend, `estado` (`activa`|`anulada`) con auditoría de anulación (`motivo_anulacion`, `anulada_por`, `fecha_anulacion`), `idempotency_key` única, y snapshots de `producto_nombre`/`precio_unitario` en los items; la anulación devuelve el stock sin borrar filas.
- `settings`: configuración global clave/valor con `key` unique; sembrada con `guest_session_price = 15` y expuesta solo por `Setting::ALLOWED_KEYS`.
- Roles Spatie: `super-admin`, `admin-general`, `admin-sucursal`, `recepcionista`, `entrenador`, `auditor` (48 permisos en total).

## Auditoría PSR-4

Los namespaces de las 204 clases del proyecto coinciden con sus rutas de archivo bajo los prefijos `App\`, `Database\Factories\`, `Database\Seeders\` y `Tests\` (auditoría PSR-4: 204/204 sin desajustes; `composer dump-autoload --strict-psr` OK). Los factories de dominio viven en `database/factories/Domains/<Dominio>/Models/` para cumplir la convención de nombres de Laravel con modelos en dominios.

## Ver también

- [API](api.md)
- [Base de datos](database.md)
- [Autenticación](autenticacion.md)
