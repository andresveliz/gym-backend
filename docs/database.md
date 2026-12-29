# Base de datos

## Motor

- MariaDB (desarrollo local vía XAMPP).
- Conexión configurada en `.env` (`DB_CONNECTION=mysql`).
- Nombre de BD de desarrollo: `gym_system`.
- Las pruebas Feature usan SQLite en memoria (`phpunit.xml`): BD de pruebas independiente.

## Reglas

- Usar migraciones de Laravel (`database/migrations/`).
- Usar foreign keys e índices en columnas consultadas.
- Transacciones en operaciones críticas de negocio (asistencia, pagos, membresías).
- Columnas monetarias en `decimal`.
- Fotos de clientes: guardar rutas de archivo, no binarios.
- Timestamps consistentes (`created_at`, `updated_at`).
- Nunca migrar contra una base de datos de producción sin proceso aprobado.

## Esquema AccessControl

### `users`

| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| name | string | |
| email | string unique | |
| password | string | bcrypt |
| status | string(20) default `active`, index | `active` \| `inactive` |
| timestamps | | |

Relaciones: `roles` (Spatie), `permissions` (Spatie), `branches` (pivot `branch_user`).

### `branches`

| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| name | string | |
| code | string unique | Código corto de sucursal |
| address | string nullable | |
| phone | string(30) nullable | |
| status | string(20) default `active`, index | |
| timestamps | | |

### `branch_user`

| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| user_id | FK → users, cascade delete | índice implícito |
| branch_id | FK → branches, cascade delete | índice explícito |
| is_default | boolean default false | Sucursal por defecto del usuario |
| timestamps | | |

**Restricción única:** `(user_id, branch_id)` — un usuario no puede repetir sucursal.

**Sucursal predeterminada:** el invariante «a lo sumo una `is_default=true` por usuario» se garantiza a nivel de aplicación (MariaDB no soporta índices únicos parciales): `UserBranchService` toma `lockForUpdate` sobre la fila de `users` dentro de la transacción antes de desmarcar la anterior y marcar la nueva.

### Tablas Spatie

`roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` — creadas por `create_permission_tables`, guard `web`, `teams = false`.

### Permisos y matriz rol→permisos

48 permisos (seeder idempotente `AccessControlSeeder`):

| Permiso | super-admin | admin-general | admin-sucursal | recepcionista | entrenador | auditor |
|---|---|---|---|---|---|---|
| `users.view` | ✓ | ✓ | ✓ | ✓ | | ✓ |
| `users.create` | ✓ | ✓ | | | | |
| `users.assign-branches` | ✓ | ✓ | ✓ | | | |
| `roles.view` | ✓ | ✓ | | | | ✓ |
| `roles.create` | ✓ | ✓ | | | | |
| `permissions.view` | ✓ | ✓ | | | | ✓ |
| `branches.view` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `branches.create` | ✓ | ✓ | | | | |
| `branches.update` | ✓ | ✓ | ✓ | | | |
| `branches.delete` | ✓ | ✓ | | | | |
| `customers.view` | ✓ | ✓ | ✓ | ✓ | | ✓ |
| `customers.create` | ✓ | ✓ | ✓ | ✓ | | |
| `customers.update` | ✓ | ✓ | ✓ | | | |
| `customers.delete` | ✓ | ✓ | ✓ | | | |
| `customers.change-status` | ✓ | ✓ | ✓ | ✓ | | |
| `customers.upload-photo` | ✓ | ✓ | ✓ | ✓ | | |
| `customers.delete-photo` | ✓ | ✓ | ✓ | ✓ | | |
| `customers.lookup` | ✓ | ✓ | ✓ | ✓ | | ✓ |
| `membership-plans.view` | ✓ | ✓ | ✓ | ✓ | | ✓ |
| `membership-plans.create` | ✓ | ✓ | ✓ | | | |
| `membership-plans.update` | ✓ | ✓ | ✓ | | | |
| `membership-plans.change-status` | ✓ | ✓ | ✓ | | | |
| `promotions.view` | ✓ | ✓ | ✓ | ✓ | | ✓ |
| `promotions.create` | ✓ | ✓ | | | | |
| `promotions.update` | ✓ | ✓ | | | | |
| `promotions.change-status` | ✓ | ✓ | | | | |
| `memberships.view` | ✓ | ✓ | ✓ | ✓ | | ✓ |
| `memberships.create` | ✓ | ✓ | ✓ | ✓ | | |
| `memberships.update` | ✓ | ✓ | ✓ | | | |
| `memberships.change-status` | ✓ | ✓ | ✓ | ✓ | | |
| `memberships.sessions.view` | ✓ | ✓ | ✓ | ✓ | | |
| `memberships.sessions.adjust` | ✓ | ✓ | ✓ | | | |
| `attendances.view` | ✓ | ✓ | ✓ | ✓ | | ✓ |
| `attendances.create` | ✓ | ✓ | ✓ | ✓ | | |
| `attendances.create-manual` | ✓ | ✓ | ✓ | ✓ | | |
| `attendances.view-all` | ✓ | ✓ | | | | |
| `attendances.summary` | ✓ | ✓ | ✓ | ✓ | | ✓ |
| `payments.view` | ✓ | ✓ | ✓ | ✓ | | ✓ |
| `payments.create` | ✓ | ✓ | ✓ | ✓ | | |
| `reports.view` | ✓ | ✓ | ✓ | | | ✓ |
| `settings.update` | ✓ | ✓ | ✓ | | | |
| `products.view` | ✓ | ✓ | ✓ | ✓ | | ✓ |
| `products.create` | ✓ | ✓ | ✓ | ✓ | | |
| `products.update` | ✓ | ✓ | ✓ | ✓ | | |
| `products.change-status` | ✓ | ✓ | ✓ | ✓ | | |
| `sales.view` | ✓ | ✓ | ✓ | ✓ | | ✓ |
| `sales.create` | ✓ | ✓ | ✓ | ✓ | | |
| `sales.void` | ✓ | ✓ | ✓ | | | |

`super-admin` opera además vía `Gate::before` (acceso global sin necesidad de permisos). La autorización a nivel de sucursal (aislamiento entre sedes) se aplica **además** del permiso, en `BranchPolicy`, `CustomerPolicy` y las policies de Memberships.

## Esquema Memberships

### `membership_plans`

| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| branch_id | FK → branches, restrict delete, nullable, índice `(branch_id, estado)` | `NULL` = plan global (contratable en cualquier sucursal accesible; solo editable por roles globales) |
| nombre | string(100) | |
| descripcion | string(1000) nullable | |
| tipo_membresia | string(20) | `por_tiempo` \| `por_sesion` \| `hibrido` |
| dias_duracion | integer nullable | Días de vigencia; obligatorio vía API en `por_tiempo`, `por_sesion` e `hibrido` (ej.: 15 sesiones en 30 días). `NULL` solo en datos legacy |
| total_sesiones | integer nullable | Sesiones incluidas; `NULL` para `por_tiempo` (normalizado en el Service) |
| precio | decimal(10,2) | Mínimo `0.01`: los planes con precio cero se rechazan al crear/editar (F05.0) |
| access_scope | string(20) default `single_branch` | `single_branch` \| `all_branches` (snapshot al contratar) |
| domingo_acceso | boolean default false | Excepción de acceso los domingos (snapshot al contratar) |
| estado | string(20) default `activo` | `activo` \| `inactivo` |
| timestamps / deleted_at | | soft deletes |

**Normalización:** `por_tiempo` → `total_sesiones = null`; `por_sesion` e `hibrido` → ambos campos (la ventana de fechas es obligatoria para `por_sesion`). Ediciones posteriores **no** afectan membresías ya contratadas (protegidas por snapshots).

### `promotions`

| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| nombre | string(100) | |
| descripcion | string(1000) nullable | |
| tipo_descuento | string(20) | `porcentaje` (0–100) \| `fixed` (> 0) |
| valor_descuento | decimal(10,2) | |
| fecha_inicio / fecha_fin | date | `fecha_fin >= fecha_inicio` |
| estado | string(20) default `activo` | `activo` \| `inactivo` |
| timestamps / deleted_at | | soft deletes |

### `membership_plan_promotion` (pivot)

| Columna | Tipo | Notas |
|---|---|---|
| membership_plan_id | FK → membership_plans, cascade delete | |
| promotion_id | FK → promotions, cascade delete | |
| timestamps | | `withTimestamps()` |

**Restricción única:** `(membership_plan_id, promotion_id)` + índice en `promotion_id`.

### `memberships`

| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| customer_id | FK → customers, restrict delete, índice | |
| membership_plan_id | FK → membership_plans, restrict delete, índice | |
| branch_id | FK → branches, restrict delete, índice | Sucursal de contratación |
| promotion_id | FK → promotions, nullOnDelete, nullable | |
| fecha_inicio | date | Estado inicial derivado: `<= hoy` → `activo`, futuro → `pendiente` |
| fecha_fin | date nullable | `fecha_inicio + dias_duracion` (días exactos) o `NULL` si el plan no tiene duración |
| tipo_membresia_snapshot | string(20) | Snapshot del plan al contratar |
| dias_duracion_snapshot | integer nullable | Snapshot |
| total_sesiones_snapshot | integer nullable | Snapshot (`NULL` = plan sin sesiones) |
| access_scope_snapshot | string(20) | Snapshot (`single_branch` \| `all_branches`) |
| domingo_acceso_snapshot | boolean | Snapshot |
| precio_original | decimal(10,2) | Precio del plan al contratar |
| cantidad_descuento | decimal(10,2) | Descuento aplicado (0 si no hubo promoción) |
| precio_final | decimal(10,2) | `precio_original − cantidad_descuento` |
| estado | string(20) default `pendiente` | `pendiente` \| `activo` \| `expirado` \| `suspendido` \| `cancelado` |
| notas | text nullable | |
| created_by | FK → users, restrict delete | Quién contrató |
| timestamps / deleted_at | | soft deletes |

**Estados:** `expirado` es **derivado** de `fecha_fin` (nunca seteable vía API → 422) y `pendiente` pasa a usable por fecha (sin cron en hosting compartido). Máquina de transiciones: `pendiente → activo|suspendido|cancelado`, `activo → suspendido|cancelado`, `suspendido → activo|cancelado` (reactivar vencida → 409), `cancelado` es terminal.

### `membership_session_movements`

| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| membership_id | FK → memberships, restrict delete, índice | |
| tipo_movimiento | string(20) | `credit` \| `debit` \| `adjustment` |
| cantidad | integer | Firmada para `adjustment` (+ aumento / − descuento) |
| descripcion | string(500) | Motivo (obligatorio en ajustes) |
| creado_por | FK → users, restrict delete | |
| created_at | | Sin `updated_at` ni soft deletes: el ledger es inmutable |

**Saldo:** siempre calculado (`Σ credit + Σ adjustment − Σ debit`), no existe columna editable. Las operaciones usan `DB::transaction` + `lockForUpdate` sobre la fila de `memberships`; saldo resultante < 0 → 409. `debit` lo invoca `AttendanceService` dentro de la transacción del check-in (el `DB::transaction` anidado es un savepoint; el lock se mantiene hasta el commit de la transacción externa).

## Esquema Customers

### `customers`

| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| registro_branch_id | FK → branches, restrict delete, índice `(registro_branch_id, estado)` | Sucursal de registro (no es pertenencia exclusiva: el cliente puede asistir a otras sucursales) |
| codigo | string(10) **unique global** | Copia del `ci` (se asigna en `CustomerService::create` y se sincroniza al actualizar el CI; el cliente no puede enviarlo) |
| nombres | string(100) | |
| apellidos | string(100) | |
| ci | string(30) **unique**, obligatorio | Identificador del cliente: 1–10 dígitos; duplicado → 422 |
| celular | string(20), index | |
| fecha_nacimiento | date nullable | |
| genero | string(20) nullable | `male` \| `female` \| `other` |
| fotografia | string(500) nullable | Ruta relativa en el disco `public` (`customers/…`), nunca binario |
| notas | text nullable | |
| estado | string(20) default `active`, index | `active` \| `inactive` |
| timestamps | | |
| deleted_at | soft delete | Los clientes eliminados quedan fuera de las consultas ordinarias |

Relación: `registrationBranch` → `belongsTo(Branch, 'registro_branch_id')`.

## Esquema Attendance

### `attendances`

| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| customer_id | FK → customers, restrict delete, índice `(customer_id, asistencia)` | |
| membership_id | FK → memberships, restrict delete, índice `(membership_id, asistencia)`, **nullable** | Membresía usada en el ingreso; `NULL` en sesiones de invitado |
| branch_id | FK → branches, restrict delete, índice `(branch_id, asistencia)` | Sucursal donde ocurrió la asistencia |
| asistencia | datetime, índice | Instante del ingreso (`America/La_Paz` al registrar) |
| tipo_asistencia | string(20) | `teclado` \| `manual` \| `invitado` |
| session_consumida | boolean default false | `true` si el ingreso descontó una sesión |
| session_movement_id | FK → membership_session_movements, nullOnDelete, nullable | Movimiento `debit` generado |
| registrado_por | FK → users, nullOnDelete, nullable | Usuario que registró el ingreso |
| notas | text nullable | En manual: motivo (+ notas opcionales) |
| idempotency_key | string(100) **unique**, nullable | Reintentos idempotentes; `NULL` = sin clave (manual sin clave) |
| timestamps | | |

**Sin soft deletes:** el historial es inmutable vía API (no existen endpoints de edición/borrado). **Sin unique cliente+fecha:** se permiten múltiples ingresos por cliente al mismo día. La clave única `idempotency_key` (múltiples `NULL` admitidos en MariaDB y SQLite) es la red de integridad ante reintentos concurrentes; ante una violación la transacción se revierte y se resuelve como replay (mismo cliente, sucursal y tipo) o 409.

## Esquema Payments

### `payments`

| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| membership_id | FK → memberships, restrict delete, **unique**, **nullable** | **Un solo pago por membresía, garantizado por la BD** (segundo pago → violación de restricción); `NULL` en pagos de sesión de invitado |
| attendance_id | FK → attendances, restrict delete, **unique**, nullable | Asistencia que cancela el pago (solo invitados); un pago por asistencia |
| sale_id | FK → sales, restrict delete, **unique**, nullable | Venta que cobra el pago (solo ventas de productos); un pago por venta |
| branch_id | FK → branches, restrict delete, índice | Sucursal donde se cobró (heredada de la membresía, de la asistencia o de la venta) |
| importe | decimal(10,2) | Cobrado exactamente; **siempre > 0**; calculado solo por backend (`precio_final`, `settings.guest_session_price` o `total` de la venta) |
| metodo_pago | string(20), index | Catálogo cerrado: `efectivo` \| `transferencia` (etiquetas, sin pasarelas ni datos de tarjeta) |
| referencia | string(100) nullable | Referencia externa opcional (p. ej. transferencia) |
| observaciones | text nullable | |
| fecha_pago | datetime, índice | Instante del cobro (`America/La_Paz` al registrar) |
| recibido_por | FK → users, restrict delete, índice | Usuario que recibió el pago |
| timestamps | | |

**Sin soft deletes:** registro financiero inmutable; no existen endpoints de creación standalone, edición (`PUT`/`PATCH`) ni eliminación (`DELETE` → 405). El pago se crea **únicamente** dentro de la transacción de `POST /memberships` (`MembershipService::contract` → `PaymentService::registerForMembership`), de `POST /attendances/guest` (`AttendanceService::guest` → `PaymentService::registerForGuest`) o de `POST /sales` (`SaleService::sell` → `PaymentService::registerForSale`): si el pago falla, se revierte todo lo que se registró en la misma transacción (sin registros parciales). Si el plan deja `precio_final ≤ 0` (plan legacy en cero o promoción del 100%), la contratación se rechaza con **422**. El importe se congela junto con los snapshots de la membresía: cambios posteriores de precio o promoción no lo afectan. Al anular una venta (`POST /sales/{id}/void`) el pago **no** se borra: la fila permanece en el ledger y los reportes de ingresos excluyen los pagos de ventas `anulada`.

## Esquema Products

Catálogo por sucursal y ventas de productos (ej. proteínas, camisetas, toallas).

### `products`

| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| branch_id | FK → branches, restrict delete, índice compuesto `(branch_id, estado)` | **Catálogo por sucursal**: cada sucursal define sus propios productos |
| nombre | string(100) | |
| descripcion | text nullable | |
| codigo | string(30) nullable | **Unique compuesto `(branch_id, codigo)`**: un código por sucursal; `NULL` repetible |
| precio | decimal(10,2) | Precio de venta; **siempre > 0** (422 en `≤ 0`) |
| stock | unsigned int, default 0 | Existencia **por sucursal**; nunca negativo (venta sin stock → 409) |
| fecha_vencimiento | date nullable, índice | Vencimiento opcional (`Y-m-d`); `NULL` = no vence. Se **permiten fechas pasadas** (stock recibido vencido); **solo informativo: nunca bloquea la venta** |
| estado | string(20), default `activo`, índice | `activo` \| `inactivo`; inactivo no se vende |
| timestamps | | |
| soft deletes | | |

**Sin `DELETE`** (patrón de planes/promociones): la baja es `PATCH /products/{id}/status` con `estado = inactivo`. `stock` es editable vía `PUT /products/{id}` como corrección manual de inventario; `fecha_vencimiento` también es editable (y limpiable con `null`) por el mismo endpoint. El control de vencimientos es `GET /reports/products-expiring` (solo `estado = activo`).

### `sales`

| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| branch_id | FK → branches, restrict delete, índice `(branch_id, fecha_venta)` | Sucursal donde se vendió |
| fecha_venta | datetime, índice | `America/La_Paz` al registrar |
| vendido_por | FK → users, restrict delete, índice | **Usuario que hizo la venta** (select del frontend vía `user_id`; default: usuario logueado) |
| total | decimal(10,2) | Suma de `subtotal` de los items; calculado **exclusivamente** por backend |
| estado | string(20), default `activa`, índice | `activa` \| `anulada` |
| motivo_anulacion | text nullable | Obligatorio al anular (min 3 caracteres) |
| anulada_por | FK → users, null on delete | Quién anuló |
| fecha_anulacion | datetime nullable | Cuándo se anuló |
| idempotency_key | string(100) **unique** | Protección contra doble envío (obligatoria en `POST /sales`) |
| timestamps | | |

**Nunca se borra ni edita el histórico**: anular marca `estado = anulada` y devuelve el stock; la fila y su pago permanecen.

### `sale_items`

| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| sale_id | FK → sales, cascade delete | |
| product_id | FK → products, restrict delete, índice | **Unique `(sale_id, product_id)`**: un producto por venta |
| producto_nombre | string(100) | **Snapshot** congelado al vencer |
| cantidad | unsigned int | ≥ 1 |
| precio_unitario | decimal(10,2) | **Snapshot** del precio al vencer |
| subtotal | decimal(10,2) | `precio_unitario × cantidad` |
| timestamps | | |

El lock de stock (`SELECT ... FOR UPDATE` en orden de `id`) se hace dentro de la transacción de venta: dos ventas concurrentes del mismo producto se serializan y el stock nunca queda negativo.

## Esquema Settings

### `settings`

| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| key | string(100) **unique** | Clave de configuración; solo se exponen las de `Setting::ALLOWED_KEYS` |
| value | string(255) | Valor en texto (el Service lo interpreta, p. ej. precio numérico) |
| timestamps | | |

Filas sembradas por la migración: `guest_session_price = 15` (precio de la sesión de invitado en Bs). Solo lectura vía `GET /settings/{key}` (autenticado) y escritura vía `PUT /settings/{key}` (permiso `settings.update`).

## Relación con sucursales

- Las entidades específicas de sucursal llevan `branch_id` con foreign key.
- Los clientes usan `registro_branch_id` (sucursal de registro) y el acceso se valida con `BranchAccessService`; el listado se filtra por las sucursales accesibles del actor.
- La asistencia registra la sucursal donde ocurrió.
- El catálogo de productos es **por sucursal** (`products.branch_id`): precio y stock son propios de cada sede; cada venta queda en la sucursal donde ocurrió.
- El acceso a sucursales se verifica con `BranchAccessService` (nunca confiar en `branch_id` del frontend).

## Comandos

```bash
php artisan migrate                    # solo local, nunca producción
php artisan db:seed --class=AccessControlSeeder   # roles + permisos (idempotente)
```
