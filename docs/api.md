# API

## Prefijo de versionado

Todos los endpoints viven bajo:

```
/api/v1
```

- `routes/api.php` monta el grupo con prefijo `v1`.
- `routes/v1.php` contiene las rutas de la versión 1.
- Al romper compatibilidad se creará `routes/v2.php` y un grupo `/api/v2`.

## Convención de respuestas

**Éxito:**

```json
{
    "res": true,
    "message": "Mensaje opcional",
    "data": { }
}
```

**Error:**

```json
{
    "res": false,
    "message": "Descripción detallada del error"
}
```

Excepciones esperadas del framework (sin envoltorio):

- `401` no autenticado (`auth:sanctum`).
- `403` denegado por Policy/FormRequest (`Gate::authorize` / `authorize()`).
- `422` validación fallida (errores en `errors`).

## Flujo de una petición

1. Ruta en `routes/v1.php` → middleware `auth:sanctum` + `active.user`.
2. Validación/autorización con `FormRequest` personalizado.
3. `Log::info("API: [Acción]", [...])` al inicio del Controlador.
4. Lógica en `Service` del dominio.
5. Respuesta transformada con `API Resource`.
6. En `catch`: `Log::error(...)` + `{res:false, message}` (status 400, o `status()` de `AccessControlException`/`MembershipException`/`AttendanceException`).

## Autenticación

- Login: `POST /api/v1/auth/login` → token Bearer (Sanctum).
- Logout: `POST /api/v1/auth/logout` → revoca **solo el token de la petición actual**; los demás tokens del usuario siguen válidos.
- Header: `Authorization: Bearer {token}`.
- Rutas públicas se declaran explícitamente; el resto usa `auth:sanctum` + `active.user`.
- Usuarios con `status = inactive` reciben 403 en cualquier ruta protegida.
- **Rate limiting de login**: clave `login:{ip}|{email}`, máximo 5 intentos fallidos en 60 s → HTTP 429 con header `Retry-After`. Cuentan credenciales inválidas e inactivos; un login exitoso limpia el contador. Solo Bearer Token, sin cookies.

## Endpoints v1 — AccessControl

| Método | Ruta | Permiso requerido | Descripción |
|---|---|---|---|
| POST | `/auth/login` | público | Emite token; 401 credenciales, 403 inactivo, 429 rate limit (`Retry-After`). `data.user.must_change_password` indica si debe cambiar su contraseña antes de usar la app |
| GET | `/auth/me` | autenticado | Usuario actual: `roles`, `permissions` (efectivos: directos + de rol), `is_super_admin`, `must_change_password` y `branches` (todas si acceso global, solo asignadas si no) |
| POST | `/auth/logout` | autenticado | Revoca el token actual; 401 sin token; 403 si el usuario está inactivo |
| POST | `/auth/change-password` | autenticado | `{current_password, new_password}` (min 8, distinta de la actual). Verifica la contraseña actual (422 si no coincide), limpia `must_change_password`. Ruta exenta del bloqueo de cambio forzado |
| GET | `/users` | `users.view` | Lista usuarios (con roles y branches). **Scope**: global → todos; resto → usuarios que comparten sucursal con el actor + usuarios sin sucursales asignadas |
| POST | `/users` | `users.create` | Crea usuario; `roles[]` opcional. **Solo super-admin asigna `super-admin`** (403 si no) |
| PUT | `/users/{id}` | `users.create` | Edita `name` y/o `email` (422 si el email ya existe en otro usuario); 404 si no existe; **solo super-admin edita a un super-admin** (403) |
| PATCH | `/users/{id}/status` | `users.create` | `{status: active\|inactive}`; mismas reglas 404/403 que PUT |
| POST | `/users/{id}/password/reset` | `users.create` | Password → `12345678`, marca `must_change_password=true` y **revoca todos los tokens** del usuario; 404 si no existe; solo super-admin puede resetear a un super-admin |
| PUT | `/users/{id}/roles` | `users.create` | Reemplaza los roles del usuario (sync completo; `roles: []` los quita todos). **Solo super-admin asigna o quita `super-admin`** y solo super-admin modifica roles de un super-admin (403); 404 si el usuario no existe; 422 si `roles` falta o un rol no existe |
| GET | `/users/{id}/branches` | `users.view` | Sucursales del usuario; 404 si no existe |
| POST | `/users/{id}/branches` | `users.assign-branches` + acceso a la sucursal | Cuerpo: `{branch_id, is_default?}`; 403 si la sucursal no está autorizada para el actor; 422 si `branch_id` no existe; 404 si el usuario no existe |
| GET | `/roles` | `roles.view` | Roles con permisos |
| POST | `/roles` | `roles.create` | Crea rol; `permissions[]` opcional; 422 si el nombre existe |
| PUT | `/roles/{id}` | `roles.create` | Edita rol: `name?` opcional (422 si el nombre ya existe en otro rol) y/o `permissions[]` en sync completo (`[]` deja el rol sin permisos; si no se envía la clave, los permisos no cambian). **Solo super-admin modifica el rol `super-admin`** (403); 404 si el rol no existe |
| GET | `/permissions` | `permissions.view` | Catálogo de permisos |

## Endpoints v1 — Branches

| Método | Ruta | Permiso requerido | Descripción |
|---|---|---|---|
| GET | `/branches` | `branches.view` | Lista paginada **solo de las sucursales accesibles** para el actor (roles globales → todas; resto → sus asignadas). El scope se aplica antes de los filtros. Query: `search` (nombre o código), `status` (`active`\|`inactive`, default `active`), `per_page` (1–100, default 15). Respuesta: `{res, data: {data, links, meta}}` |
| POST | `/branches` | `branches.create` | Crea sucursal; 422 si `code` ya existe |
| GET | `/branches/{id}` | `branches.view` + acceso a la sucursal | Detalle; 403 si la sucursal no está autorizada para el actor; 404 si no existe |
| PUT | `/branches/{id}` | `branches.update` + acceso a la sucursal | Actualiza; 422 si `code` pertenece a otra sucursal; 403 si la sucursal no está autorizada para el actor |
| PATCH | `/branches/{id}/status` | `branches.update` + acceso a la sucursal | Cuerpo `{status: active\|inactive}`; 422 si el valor no es válido |
| DELETE | `/branches/{id}` | `branches.delete` + acceso a la sucursal | 409 si tiene usuarios asignados; 404 si no existe |
| GET | `/branches/{id}/users` | `users.view` + acceso a la sucursal | Usuarios asignados (con `roles` e `is_default`) |
| POST | `/branches/{id}/users` | `users.assign-branches` + acceso a la sucursal | Cuerpo `{user_id, is_default?}`; 409 si la sucursal está inactiva; 422 si `user_id` no existe |
| DELETE | `/branches/{id}/users/{userId}` | `users.assign-branches` + acceso a la sucursal | 404 si el usuario no tiene la sucursal asignada |

## Endpoints v1 — Customers

| Método | Ruta | Permiso requerido | Descripción |
|---|---|---|---|
| GET | `/customers` | `customers.view` | Lista paginada **solo de las sucursales accesibles** para el actor. Query: `search` (código, nombre, CI, celular), `status` (`active`\|`inactive`, default `active`), `per_page` (1–100, default 15). Respuesta: `{res, data: {data, links, meta}}` |
| POST | `/customers` | `customers.create` + acceso a `registro_branch_id` | Registra cliente; `ci` **obligatorio** (1–10 dígitos, único) y `codigo` se rellena con el CI (no se acepta del cliente); 403 si la sucursal no está autorizada; 422 si `ci` ya existe |
| GET | `/customers/search` | `customers.view` | Igual que el listado pero con `search` obligatorio (422 si falta) |
| GET | `/customers/code/{code}` | `customers.lookup` | Búsqueda exacta por código (igual al CI). Payload **mínimo**: `{id, codigo, nombres, apellidos, estado, registro_branch_id}` (sin CI, celular, notas, foto, etc.). 404 si no existe o está eliminado; 422 si no es numérico. Global (sin filtro de sucursal) |
| GET | `/customers/{id}` | `customers.view` + acceso a la sucursal | Detalle completo con `registration_branch`; 404 si no existe o está eliminado; 403 si la sucursal no está autorizada |
| PUT | `/customers/{id}` | `customers.update` + acceso a la sucursal | Actualiza; `estado` es inmutable y `codigo` sigue al `ci` cuando se actualiza el CI; 422 si `ci` pertenece a otro cliente o es `null`; 403 si intenta mover el cliente a una sucursal no autorizada |
| PATCH | `/customers/{id}/status` | `customers.change-status` + acceso a la sucursal | Cuerpo `{estado: active\|inactive}`; 422 si el valor no es válido |
| POST | `/customers/{id}/photo` | `customers.upload-photo` + acceso a la sucursal | `multipart/form-data` con campo `fotografia`: JPG/JPEG/PNG/WebP, máx. 2 MB (422). Reemplaza y borra la foto anterior |
| DELETE | `/customers/{id}/photo` | `customers.delete-photo` + acceso a la sucursal | Elimina el archivo y limpia el campo; 404 si no tiene foto |
| DELETE | `/customers/{id}` | `customers.delete` + acceso a la sucursal | Borrado lógico (soft delete); 404 si ya fue eliminado |

Notas:

- Ningún endpoint acepta rutas de archivo desde el frontend: la foto solo se envía como archivo y el backend guarda la ruta en `customers.fotografia`.
- Los clientes eliminados no aparecen en listados, detalle, búsqueda ni lookup (consultas ordinarias excluyen `trashed`).

## Endpoints v1 — Memberships

### Planes de membresía

| Método | Ruta | Permiso requerido | Descripción |
|---|---|---|---|
| GET | `/membership-plans` | `membership-plans.view` | Lista paginada de planes globales + los de las sucursales accesibles. Query: `search`, `tipo` (`por_tiempo`\|`por_sesion`\|`hibrido`), `estado` (default `activo`), `branch_id`, `per_page` (1–100) |
| POST | `/membership-plans` | `membership-plans.create` | Crea plan. `branch_id` `null` = global (solo roles globales, 403 en otro caso); sucursal destino debe ser accesible (403). `dias_duracion` requerido en `por_tiempo`/`por_sesion`/`hibrido` (ventana de fechas obligatoria también para planes por sesión), `total_sesiones` en `por_sesion`/`hibrido`; los campos que no aplican quedan en `null` (normalización) |
| GET | `/membership-plans/{id}` | `membership-plans.view` + alcance del plan | Detalle con `branch` y `promotions`; 403 si es de otra sucursal no accesible; 404 si no existe |
| PUT | `/membership-plans/{id}` | `membership-plans.update` + alcance del plan | Edición libre: **no** afecta membresías ya contratadas (protegidas por snapshots). Plan global solo editable por roles globales (403) |
| PATCH | `/membership-plans/{id}/status` | `membership-plans.change-status` + alcance del plan | Cuerpo `{estado: activo\|inactivo}`; 422 si el valor no es válido |

### Promociones

| Método | Ruta | Permiso requerido | Descripción |
|---|---|---|---|
| GET | `/promotions` | `promotions.view` | Lista paginada. Query: `search`, `estado` (default `activo`), `en_vigencia` (1 = solo vigentes hoy), `per_page` |
| POST | `/promotions` | `promotions.create` | Crea promoción global. `plan_ids[]` obligatorio (≥1, 422 si no existe); `fecha_fin >= fecha_inicio`; `porcentaje` 0–100, `fixed` > 0 |
| GET | `/promotions/{id}` | `promotions.view` | Detalle con `plans` vinculados; 404 si no existe |
| PUT | `/promotions/{id}` | `promotions.update` | Actualiza; `plan_ids[]` opcional reemplaza la vinculación; valida `fecha_fin` contra la fecha de inicio vigente |
| PATCH | `/promotions/{id}/status` | `promotions.change-status` | Cuerpo `{estado: activo\|inactivo}` |

### Membresías

| Método | Ruta | Permiso requerido | Descripción |
|---|---|---|---|
| GET | `/memberships` | `memberships.view` | Lista paginada **solo de las sucursales accesibles**. Query: `search` (nombre/CI/celular del cliente), `estado`, `customer_id`, `plan_id`, `branch_id`, `per_page` |
| POST | `/memberships` | `memberships.create` + `payments.create` + acceso a la sucursal + `customers.view` del cliente | Contrata **y cobra en la misma transacción**: valida sucursal (403), plan activo y disponible en la sucursal (409), promoción opcional (`promotion_id`: activa, vigente, vinculada al plan → 409/422; que deje el precio en 0 → 422), congela snapshots, `fecha_fin = fecha_inicio + días` (o `NULL` sin duración), estado inicial derivado de la fecha, `created_by` = actor; abre el ledger de sesiones con el crédito inicial si el plan las incluye y registra el pago. Cuerpo **obligatorio** `payment: {metodo: efectivo\|transferencia, referencia?, observaciones?}`; `payment.importe` enviado por el cliente → 422; `precio_final ≤ 0` → 422 |
| GET | `/memberships/{id}` | `memberships.view` + acceso a la sucursal | Detalle con `customer`, `plan`, `branch`, `promotion` y `createdBy`; 404 si no existe |
| GET | `/customers/{customerId}/memberships` | `memberships.view` + `customers.view` + acceso a la sucursal del cliente | Historial del cliente (solo membresías de sucursales accesibles); 404 si el cliente no existe |
| PATCH | `/memberships/{id}/status` | `memberships.change-status` + acceso a la sucursal | Cuerpo `{estado: pendiente\|activo\|expirado\|suspendido\|cancelado}`. `expirado` → **422** (estado derivado); transición inválida → 409; reactivar vencida → 409; `cancelado` es terminal |

### Sesiones de una membresía

| Método | Ruta | Permiso requerido | Descripción |
|---|---|---|---|
| GET | `/memberships/{id}/sessions` | `memberships.sessions.view` + acceso a la sucursal | `{saldo, movimientos: paginado}`; el saldo se calcula del ledger (`Σcredit + Σadjustment − Σdebit`), no es una columna editable |
| POST | `/memberships/{id}/sessions/adjustments` | `memberships.sessions.adjust` + acceso a la sucursal | Cuerpo `{cantidad (>0), direccion: increase\|decrease, motivo (obligatorio)}`; registra un `adjustment` firmado +/− con `creado_por`; saldo resultante < 0 → **409**; membresía suspendida/cancelada/vencida/no vigente → **409**; 201 con `{movimiento, saldo}` |

Notas Memberships:

- No existen endpoints `DELETE` (módulos sin borrado directo) ni `PUT /memberships` (el permiso `memberships.update` queda sin endpoint por diseño; documentado como pendiente).
- `POST /memberships` exige el objeto `payment` y registra el pago en la misma transacción (ver la sección **Payments**).
- El estado `pendiente` pasa a usable cuando llega su `fecha_inicio` (sin cron), evaluando todas las fechas en `America/La_Paz`.
- Las reglas de uso por sucursal (`canUse`: estado, vigencia, `access_scope` del snapshot, excepción de domingo) viven en `MembershipAccessService` y son reutilizadas por Attendance.
- `POST /memberships/{id}/sessions/adjustments` es el único movimiento manual del ledger; `debit` lo consume `POST /attendances/check-in` y `POST /attendances/manual`.

Smoke test (Tarea 01): `GET /user` dentro del grupo autenticado.

## Endpoints v1 — Attendance

| Método | Ruta | Permiso requerido | Descripción |
|---|---|---|---|
| POST | `/attendances/check-in` | `attendances.create` + acceso a `branch_id` | Cuerpo `{ci, branch_id, idempotency_key (obligatoria, 8–100)}`. Busca al cliente por CI (422 si el CI no tiene 1–10 dígitos; 404 si no existe; 409 si está `inactive`), valida sucursal (403 sin acceso, 409 inactiva), selecciona la membresía vigente más próxima a vencer que pueda usarse en la sucursal con saldo ≥ 1 (409 si no hay), y en **una sola transacción** registra la asistencia y descuenta 1 sesión (`por_sesion`/`hibrido`; `por_tiempo` no descuenta). **201** con `CheckInResource` (cliente con foto, sucursal, plan, vigencia, `saldo_sesiones` post-descuento, `session_consumida`) o **200** si la `idempotency_key` repite la misma operación (replay sin doble descuento; clave reutilizada para otra operación → 409). Fallo al descontar → rollback completo → 409 |
| POST | `/attendances/manual` | `attendances.create-manual` + acceso a `branch_id` | Cuerpo `{ci, branch_id, motivo (obligatorio), notas?, membership_id?, idempotency_key?}`. Mismas reglas de membresía que check-in; `membership_id` explícito restringe la selección a esa membresía (sin fallback → 409); sin clave, cada petición crea un registro nuevo (201). `notas` = motivo + notas opcionales |
| POST | `/attendances/guest` | `attendances.create` + `payments.create` + acceso a `branch_id` | **Sesión casual de invitado sin membresía**: cuerpo `{branch_id, idempotency_key (obligatoria, 8–100), metodo (efectivo\|transferencia), referencia?, notas?}` — **no acepta `importe` ni `ci`**. Usa el placeholder compartido `Cliente Sesión` (CI `invitado`, `firstOrCreate`; se restaura si fue borrado) y en **una sola transacción** crea la asistencia (`tipo_asistencia = invitado`, `membership_id = NULL`, `session_consumida = false`) y cobra el precio de `settings.guest_session_price` (default 15; si falta o ≤ 0 → 500 **sin** asistencia parcial). **201** con `{attendance: CheckInResource, payment: PaymentResource}` o **200** en replay de la misma `idempotency_key` (sin doble cobro; clave usada para otra operación → 409). Precio calculado **exclusivamente** por backend |
| GET | `/attendances` | `attendances.view` | Lista paginada con `with()` de cliente, membresía+plan, sucursal y usuario. Query: `fecha_inicio`, `fecha_fin`, `customer_id`, `codigo`, `branch_id`, `membership_id`, `tipo_asistencia` (`teclado`\|`manual`\|`invitado`), `registrado_por`, `per_page` (1–100). **Solo sucursales accesibles** salvo `attendances.view-all`. Respuesta: `{res, data: {data, links, meta}}` |
| GET | `/attendances/{id}` | `attendances.view` + acceso a la sucursal | Detalle; 404 si no existe |
| GET | `/attendances/customer/{customerId}` | `attendances.view` + `customers.view` del cliente | Historial paginado del cliente (scopeado por sucursales); 404 si el cliente no existe |
| GET | `/attendances/today` | `attendances.view` | Ingresos de hoy (`America/La_Paz`), scopeado; misma paginación que el listado |
| GET | `/attendances/summary` | `attendances.summary` | Query `fecha` (default hoy). `{fecha, total_ingresos, clientes_unicos, por_sucursal[], ingresos_manuales, por_tipo_membresia}`; `clientes_unicos` usa `COUNT(DISTINCT customer_id)`; `por_tipo_membresia` usa `LEFT JOIN` e incluye `sin_membresia` para las sesiones de invitado; scopeado por sucursales accesibles salvo `attendances.view-all`; 422 si `fecha` no es válida |

Notas Attendance:

- No existen endpoints `PUT`/`DELETE`: el registro histórico es inmutable.
- Múltiples ingresos diarios por cliente están permitidos (no hay deduplicación por fecha).
- La concurrencia se resuelve con la unique `idempotency_key` + transacción única; el replay ante violación concurrente devuelve 200 con el registro original.
- `attendances.view-all` (solo super-admin y admin-general) habilita la visión entre todas las sucursales en listados, historial y resumen.
- Las sesiones de invitado (`tipo_asistencia = invitado`) no tienen membresía (`membership_id = NULL`); su cliente es siempre el placeholder compartido `Cliente Sesión` (aparece en el listado de clientes y suma a sus conteos).

## Endpoints v1 — Payments

El pago se crea al contratar (`POST /memberships`), al registrar una sesión de invitado (`POST /attendances/guest`) o al registrar una venta de productos (`POST /sales`); los endpoints de este módulo son de consulta.

| Método | Ruta | Permiso requerido | Descripción |
|---|---|---|---|
| GET | `/payments` | `payments.view` | Lista paginada **solo de las sucursales accesibles**. Query: `customer_id`, `membership_id`, `branch_id`, `metodo_pago` (`efectivo`\|`transferencia`), `fecha_inicio`, `fecha_fin`, `per_page` (1–100) |
| GET | `/payments/{id}` | `payments.view` + acceso a la sucursal del pago | Detalle con `membership` (+`customer`), `branch` y `recibidoPor`; 404 si no existe; sucursal ajena → 403 |
| GET | `/memberships/{id}/payments` | `payments.view` + `memberships.view` + acceso a la sucursal de la membresía | Historial de pagos de una membresía; 404 si la membresía no existe |
| GET | `/customers/{customerId}/payments` | `payments.view` + `customers.view` + acceso a la sucursal del cliente | Historial de pagos del cliente (scopeado por sucursales); 404 si el cliente no existe |

Notas Payments:

- **No existen endpoints de creación, edición o eliminación** (`POST /payments`, `PUT`/`PATCH`/`DELETE /payments/{id}` → 405): el registro financiero es inmutable y solo nace de la contratación o del cobro de invitado.
- El pago se registra en la **misma transacción** que su origen (membresía o asistencia de invitado): un fallo revierte todo lo registrado (sin registros parciales; sin membresías sin pago, sin asistencia de invitado sin cobro).
- `importe` = `precio_final` de la membresía (snapshot) o `settings.guest_session_price` (invitado), calculado **exclusivamente** por backend; si el cliente envía `payment.importe` → **422** (regla `prohibited`).
- Catálogo de métodos: `efectivo`, `transferencia` (etiquetas validadas en backend, sin integraciones ni datos de tarjeta). `referencia` y `observaciones` opcionales.
- **Importe cero rechazado**: crear/editar un plan con `precio ≤ 0` → 422; promoción que deja `precio_final = 0` → 422; contratación con `precio_final ≤ 0` → 422; precio de invitado ausente o ≤ 0 → 500.
- **Un pago por membresía**: restricción `unique(membership_id)` en la BD + guard en `PaymentService` (segundo pago → 409). **Un pago por asistencia**: restricción `unique(attendance_id)` (solo pagos de invitado la usan). **Un pago por venta**: restricción `unique(sale_id)` (solo pagos de venta la usan); `membership_id` y `attendance_id` quedan en `NULL`.
- Los pagos de invitado tienen `membership_id = NULL` y `attendance_id` enlazado; `GET /customers/{id}/payments` filtra por membresía, por lo que **no** muestra el cobro del placeholder (sí aparece en `GET /payments` y en los reportes de ingresos). Los pagos de venta tienen `membership_id` y `attendance_id` en `NULL` con `sale_id` enlazado.
- Sin `payments.view-all`: los roles globales ya ven todas las sucursales y el resto queda scopeado (misma regla que el resto de módulos).
- Importe congelado: cambios posteriores del precio del plan o de la promoción **no** modifican `importe` ni `precio_final` de la membresía; el precio de `settings.guest_session_price` solo afecta a los cobros futuros.

## Endpoints v1 — Products

Catálogo de productos **por sucursal** (cada sede define sus propios productos, precios y stock) y ventas de uno o varios productos en una sola operación.

### Productos

| Método | Ruta | Permiso requerido | Descripción |
|---|---|---|---|
| GET | `/products` | `products.view` | Lista paginada **solo de las sucursales accesibles**. Query: `search` (nombre o código), `estado` (default `activo`), `branch_id`, `vencimiento` (`por_vencer` = fecha en [hoy, hoy+30] \| `vencido` = fecha < hoy), `per_page` (1–100) |
| POST | `/products` | `products.create` + acceso a `branch_id` | Cuerpo `{branch_id (obligatorio), nombre, descripcion?, codigo?, precio, stock?, fecha_vencimiento?}` — `precio` numérico `0.01–9999999.99` (422 en `≤ 0`), `stock` entero ≥ 0 (default 0), `fecha_vencimiento` fecha `Y-m-d` opcional (**se permiten fechas pasadas**; `null` = no vence). **201** con `ProductResource`. Código duplicado en la misma sucursal → 422; sin acceso a la sucursal → 403 |
| GET | `/products/{id}` | `products.view` + acceso a la sucursal | Detalle; 404 si no existe; sucursal ajena → 403 |
| PUT | `/products/{id}` | `products.update` + acceso a la sucursal | Cuerpo parcial `{nombre?, descripcion?, codigo?, precio?, stock?, fecha_vencimiento?}` (`null` limpia la fecha). **La sucursal no cambia** (`branch_id` se ignora). `stock` es la corrección manual de inventario. Código ya usado por otro producto de la sucursal → 422 |
| PATCH | `/products/{id}/status` | `products.change-status` + acceso a la sucursal | Cuerpo `{estado: activo\|inactivo}` (422 en otro valor). Inactivo = no vendible; el histórico sigue intacto |

### Ventas

| Método | Ruta | Permiso requerido | Descripción |
|---|---|---|---|
| POST | `/sales` | `sales.create` + `payments.create` + acceso a `branch_id` | Cuerpo `{branch_id, idempotency_key (obligatoria, 8–100), metodo (efectivo\|transferencia), referencia?, user_id?, items: [{product_id, cantidad}]}` — **nunca acepta precios ni totales**. `user_id` opcional: usuario que hizo la venta (select del frontend; default: usuario logueado; debe existir —422— y tener acceso a la sucursal —403—; se registra en `vendido_por`; el cobro sigue registrando al usuario logueado en `recibido_por`). En **una sola transacción**: valida sucursal (403 sin acceso, 409 inactiva), bloquea los productos (`FOR UPDATE` en orden de `id`), valida pertenencia a la sucursal (409), estado `activo` (409) y stock (409 si `stock < cantidad`), crea la venta con snapshots de nombre/precio, descuenta stock y cobra el total vía `PaymentService::registerForSale`. **201** con `SaleResource` o **200** si la `idempotency_key` repite la misma operación (replay sin doble cobro ni doble descuento; clave reutilizada para otra operación —otro carrito, otra sucursal u otro `user_id`— → 409). Items vacíos, duplicados o `cantidad < 1` → 422 |
| GET | `/sales` | `sales.view` | Lista paginada scopeada por sucursales accesibles. Query: `fecha_inicio`, `fecha_fin`, `branch_id`, `vendido_por`, `estado` (`activa`\|`anulada`), `per_page` (1–100) |
| GET | `/sales/{id}` | `sales.view` + acceso a la sucursal | Detalle con `items` (snapshots), `payment`, `vendidoPor`, `branch`; 404 si no existe |
| POST | `/sales/{id}/void` | `sales.void` + acceso a la sucursal | Cuerpo `{motivo (obligatorio, 3–500)}`. Marca la venta `anulada` (`motivo_anulacion`, `anulada_por`, `fecha_anulacion`), **devuelve el stock** y no borra nada: venta, items y pago permanecen como histórico. **200** con `SaleResource`; venta ya anulada → 409; 422 sin `motivo`; 404 si no existe |

Notas Products/Sales:

- **Catálogo por sucursal**: un producto pertenece a una sola sucursal; el mismo `codigo` puede repetirse en otra sucursal. No existe `DELETE` de productos (baja por `estado = inactivo`, patrón de planes/promociones).
- **Vencimiento (solo informativo)**: `fecha_vencimiento` es opcional y **nunca bloquea la venta**; `ProductResource` expone `fecha_vencimiento` (`Y-m-d`) y `estado_vencimiento` (`sin_vencimiento` \| `vencido` \| `por_vencer` (≤ 30 días) \| `vigente`), y el filtro `vencimiento` acota el listado. El control completo está en `GET /reports/products-expiring`.
- El **total** se calcula exclusivamente en backend desde `precio × cantidad` de cada item (suma de `subtotal`); los importes llegan redondeados a 2 decimales.
- **Stock nunca negativo**: si falta stock se responde **409** y no se registra nada (venta, items, descuento y pago se revierten juntos). El lock `FOR UPDATE` serializa ventas concurrentes del mismo producto.
- **Idempotencia**: la misma `idempotency_key` con el mismo branch, vendedor y carrito devuelve **200** con la venta original (sin doble cobro); con un carrito distinto → **409**.
- **Anulación** (`sales.void`, solo super-admin/admin-general/admin-sucursal): devuelve el stock exacto de los items, nunca borra filas y no modifica el pago; un doble intento → 409.
- **Reportes**: los pagos de ventas anuladas se **excluyen** de `GET /reports/incomes` y de `ingresos_mes` del dashboard; en `GET /payments` siguen visibles (ledger completo).
- Las ventas **no** aceptan `customer_id` ni descuentos: son operaciones de caja directa.

## Endpoints v1 — Reports

Los siete reportes usan el permiso único `reports.view` (super-admin, admin-general, admin-sucursal, auditor), son de solo lectura y aplican el scope de sucursales accesibles. `branch_id` opcional se valida con `BranchAccessService` (403 si no es accesible). Las fechas se interpretan en `America/La_Paz`.

| Método | Ruta | Permiso requerido | Descripción |
|---|---|---|---|
| GET | `/reports/dashboard` | `reports.view` | KPIs: `fecha` (default hoy), `clientes_registrados`, `membresias_activas`, `asistencias_dia`, `ingresos_mes` (mes calendario de `fecha`), `serie_asistencia_semana` (7 días con ceros) y `distribucion_membresias` por tipo. Query: `fecha`, `branch_id` |
| GET | `/reports/incomes` | `reports.view` | Ingresos por rango: `total_importe`, `total_pagos`, `por_metodo`, `por_sucursal`, `por_dia` (días sin pagos en 0). Query: `fecha_inicio`+`fecha_fin` (default mes actual; si se envía una se exige la otra y `fecha_fin >= fecha_inicio`), `branch_id`, `metodo_pago` (`efectivo`\|`transferencia`) |
| GET | `/reports/attendances` | `reports.view` | Asistencias por rango: `total`, `clientes_unicos`, `por_dia`, `por_sucursal`, `por_tipo_asistencia`. Query: `fecha_inicio`+`fecha_fin` (default últimos 7 días), `branch_id` |
| GET | `/reports/memberships-expiring` | `reports.view` | `por_vencer` (estado `activo`, `fecha_fin` en [hoy, hoy+dias]) y `expiradas` (`estado=expirado`, o `activo` con `fecha_fin` < hoy), con cliente, sucursal y `dias_restantes`/`dias_vencida`. Query: `dias` (1–365, default 30), `branch_id` |
| GET | `/reports/products-expiring` | `reports.view` | Productos **activos** con `fecha_vencimiento`: `por_vencer` (fecha en [hoy, hoy+dias], hoy incluido) y `vencidos` (fecha < hoy), con sucursal, nombre, código, precio, stock y `dias_restantes`/`dias_vencida`. Query: `dias` (1–365, default 30), `branch_id`. **Solo informativo: no bloquea ventas** |
| GET | `/reports/new-customers` | `reports.view` | Clientes nuevos por rango (`created_at` convertido a `America/La_Paz`): `total`, `por_dia`, `por_sucursal` (por `registro_branch_id`). Query: `fecha_inicio`+`fecha_fin` (default mes actual), `branch_id` |
| GET | `/reports/staff-cash-close` | `reports.view` | Cierre de caja por personal: `resumen` (`total_pagos`, `total_cobros`, ventas activas/anuladas por cantidad y total) y `por_personal` (solo quienes tuvieron movimientos, orden por nombre) con `cobros` (`cantidad`, `total`, `por_metodo`, `por_origen` (`membresia`\|`invitado`\|`venta`)) y `ventas` (`cantidad`, `total`, `cantidad_anuladas`, `total_anuladas`). Query: `fecha_inicio`+`fecha_fin` (**default hoy/hoy**, cierre del turno), `branch_id`, `user_id` (una sola persona) |

Notas Reports:

- Sin paginación: respuestas `{res, data}` planas.
- Series diarias completas (días sin datos en 0) para gráficas.
- En `staff-cash-close` los cobros excluyen pagos de ventas anuladas (igual que `incomes`); una venta anulada sí aparece en `ventas.cantidad_anuladas` de quien la vendió. Cobros y ventas se reportan en secciones separadas (no se suman entre sí).
- 422 en `ReportsException` (rango invertido, `dias` fuera de 1–365) y en validaciones de formato; 403 en `branch_id` ajeno o sin `reports.view`.

## Endpoints v1 — Settings

Configuración global (clave/valor). `{key}` se valida contra `Setting::ALLOWED_KEYS` (422 si no está permitida).

| Método | Ruta | Permiso requerido | Descripción |
|---|---|---|---|
| GET | `/settings/{key}` | Autenticado (cualquier usuario activo) | Lee una clave. **200** `{res, data: {key, value}}`; `value` puede ser `NULL` si la fila no existe; clave no permitida → 422 |
| PUT | `/settings/{key}` | `settings.update` (super-admin, admin-general, admin-sucursal) | Cuerpo `{value}` numérico `0.01–9999999.99` (422 en otro caso). Upsert de la fila. **200** `{res, message, data: {key, value}}`; sin permiso → 403 |

Notas Settings:

- Claves actuales: `guest_session_price` (precio en Bs de `POST /attendances/guest`, default `15` sembrado por la migración).
- El backend **nunca** acepta un importe enviado por el cliente: los cobros de invitado leen esta clave en el momento del registro.

## Ejemplos de autenticación (respuestas reales)

### Login

```http
POST /api/v1/auth/login
{"email": "admin@example.com", "password": "secret123"}
```

```json
{
    "res": true,
    "message": "Autenticación exitosa.",
    "data": {
        "token": "1|...",
        "token_type": "Bearer",
        "user": {
            "id": 3,
            "name": "Alfred Kuphal",
            "email": "admin@example.com",
            "status": "active",
            "is_super_admin": true,
            "roles": ["super-admin"],
            "branches": [],
            "created_at": "2026-11-13T16:09:22.000000Z",
            "updated_at": "2026-11-13T16:09:22.000000Z"
        }
    }
}
```

> `permissions` no viaja en el login (la relación no está cargada); el frontend lo obtiene de `GET /auth/me`. Para roles globales, `branches` del login muestra solo las asignadas (vacío si no tiene): la lista completa se consulta en `/auth/me`.

### GET /auth/me (recepcionista con una sucursal asignada)

```json
{
    "res": true,
    "data": {
        "id": 1,
        "name": "Ana Recepción",
        "email": "ana@example.com",
        "status": "active",
        "is_super_admin": false,
        "roles": ["recepcionista"],
        "permissions": ["users.view", "branches.view", "customers.view", "customers.create", "..."],
        "branches": [
            {
                "id": 1,
                "name": "Sucursal Centro",
                "code": "CTR-001",
                "address": "914 Timmothy Burg Suite 470\nPort Tito, IA 11103-5288",
                "phone": "2666531297",
                "status": "active",
                "is_default": false,
                "created_at": "2026-11-13T16:09:22.000000Z",
                "updated_at": "2026-11-13T16:09:22.000000Z"
            }
        ],
        "created_at": "2026-11-13T16:09:22.000000Z",
        "updated_at": "2026-11-13T16:09:22.000000Z"
    }
}
```

Para `super-admin`/`admin-general`: `is_super_admin: true`, `permissions` con los 48 permisos 
efectivos y `branches` con **todas** las sucursales.

### Credenciales inválidas (401)

```json
{"res": false, "message": "Credenciales inválidas."}
```

### Rate limiting (429 + header `Retry-After: 60`)

```json
{
    "res": false,
    "message": "Demasiados intentos de autenticación. Intenta de nuevo más tarde."
}
```

### Logout

```http
POST /api/v1/auth/logout
Authorization: Bearer {token}
```

```json
{"res": true, "message": "Sesión cerrada."}
```
