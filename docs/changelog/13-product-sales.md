# Changelog

## 13 — Productos por sucursal y ventas con descuento de stock (2026-12-08)

### Objetivo

Permitir al gimnasio **registrar los productos que vende** (catálogo con precio y stock por sucursal) y **venderlos** en una operación multi-item que descuenta el stock, cobra el total y deja constancia del usuario logueado: `POST /sales`.

### Decisiones (consultadas y aprobadas)

- **Catálogo por sucursal**: cada sucursal define sus propios productos, precios y stock (`products.branch_id` obligatorio; el mismo `codigo` puede repetirse en otra sucursal).
- **Venta con varios productos** (carrito): `items: [{product_id, cantidad}]`; el **total lo calcula el backend** desde `precio × cantidad` (nunca se aceptan precios ni importes del cliente).
- **Pago en `payments`**: la venta genera una fila en el ledger con `sale_id` unique → los reportes de ingresos la incluyen automáticamente; el detalle vive en `sales` + `sale_items`.
- **Stock insuficiente → 409**: nunca stock negativo; venta, items, descuento y cobro se revierten juntos (transacción única con `lockForUpdate`).
- **Anulación con devolución de stock**: `POST /sales/{id}/void` marca `anulada`, devuelve el stock y **no borra nada** (venta, items y pago quedan como histórico); el motivo es obligatorio.
- **Permisos** (7 nuevos → **48**): `products.view/create/update/change-status`, `sales.view/create/void`. super-admin/admin-general/admin-sucursal = 7; recepcionista = 6 (sin `sales.void`); auditor = 2 (view); entrenador = 0.
- **Sin `DELETE` de productos** (patrón de planes/promociones): la baja es `PATCH /products/{id}/status` con `inactivo`; el `stock` es editable vía `PUT` como corrección manual de inventario.
- **Idempotencia obligatoria** en `POST /sales` (misma `idempotency_key` + mismo branch/vendedor/carrito → 200 replay sin doble cobro; carrito distinto → 409).
- **Alcance**: solo backend (el frontend `gym-frontend` queda como pendiente).

### Cambio

- **Migraciones**
  - `2026_12_08_000001_create_products_table`: `products` (FK sucursal, `codigo` unique compuesto `(branch_id, codigo)`, `precio` decimal(10,2) > 0, `stock` unsigned ≥ 0, `estado`, soft deletes).
  - `2026_12_08_000002_create_sales_table`: `sales` (`fecha_venta` en `America/La_Paz`, `vendido_por`, `total`, `estado`, auditoría de anulación, `idempotency_key` unique) + `sale_items` (snapshots `producto_nombre`/`precio_unitario`, unique `(sale_id, product_id)`).
  - `2026_12_08_000003_add_sale_id_to_payments_table`: `payments.sale_id` nullable **unique** FK → `sales` (un pago por venta).
- **Dominio Products (nuevo)**: modelos `Product` (scopes `active`/`forBranches`/`search`), `Sale`, `SaleItem`; `ProductsException`; `ProductService` (`list`/`find`/`create`/`update`/`changeStatus` con validación de código por sucursal y `BranchAccessService`); `SaleService` (`list`/`find`/`sell`/`void`); `ProductController`, `SaleController`; requests (`Index/Store/Update/ChangeProduct`, `Index/StoreSale`, `VoidSale`); resources (`ProductResource`, `SaleResource`, `SaleItemResource`); policies `ProductPolicy` y `SalePolicy` registradas en `AppServiceProvider`.
- **`SaleService::sell()`**: valida sucursal activa + acceso, replay por `idempotency_key`, y en **una transacción**: `lockForUpdate` de productos en orden de `id` (evita deadlocks), valida pertenencia/estado/stock, crea la venta con snapshots, descuenta stock y cobra vía `PaymentService::registerForSale()`; violación concurrente de la unique → replay.
- **`SaleService::void()`**: relee la venta con `lockForUpdate` (doble anulación → 409), devuelve el stock por item y marca `anulada` con `motivo_anulacion`/`anulada_por`/`fecha_anulacion`.
- **Payments**: `PaymentService::registerForSale()` (importe = `total` de la venta, `membership_id`/`attendance_id` en `NULL`, `sale_id` enlazado), `sale_id` en `fillable`, relación `sale()`, `sale_id` en `PaymentResource` (y `attendance_id` que faltaba).
- **ReportService**: `incomes()` y `dashboard().ingresos_mes` excluyen pagos de ventas `anulada` (`whereDoesntHave('sale', ...)`); `GET /payments` sigue mostrando el ledger completo.
- **Rutas**: `GET|POST /products`, `GET|PUT /products/{id}`, `PATCH /products/{id}/status`, `GET|POST /sales`, `GET /sales/{id}`, `POST /sales/{id}/void`.
- **Seeders**: +7 permisos en `PermissionSeeder` y asignación por rol en `RolePermissionSeeder`.

### Archivos modificados

- `database/migrations/2026_12_08_00000{1,2,3}_*.php` (nuevas)
- `app/Domains/Products/**` (nuevo dominio: Models, Services, Controllers, Requests, Resources, Policies, Exception)
- `database/factories/Domains/Products/Models/*` (nuevos: `ProductFactory`, `SaleFactory`, `SaleItemFactory`)
- `app/Domains/Payments/{Models,Services,Resources}/*`
- `app/Domains/Reports/Services/ReportService.php`
- `app/Providers/AppServiceProvider.php`, `routes/v1.php`
- `database/seeders/{PermissionSeeder,RolePermissionSeeder}.php`
- Tests: `tests/Feature/Products/ProductCrudTest.php` (nuevo, 19) y `tests/Feature/Products/SaleTest.php` (nuevo, 29); actualizados `AuthMeTest` y `RolePermissionTest` (41 → 48 permisos)
- Docs: `docs/api.md`, `docs/database.md`, `docs/architecture.md`, `docs/autenticacion.md`

### Pruebas

- `tests/Feature/Products/ProductCrudTest`: 19 — 201 con sucursal/acceso; 403 sin acceso; código duplicado en la sucursal → 422 (mismo código en otra sucursal → 201); precio 0 / stock negativo / `branch_id` ausente → 422; listado scopeado (recepcionista solo ve su sucursal, super-admin ve todas) con default `activo` y `search`; detalle/404/403; update de precio/stock/código sin poder mover de sucursal; estado; 403 entrenador; auditor ve pero no crea.
- `tests/Feature/Products/SaleTest`: 29 — 201 con total calculado, stock descontado, snapshots y pago enlazado (`sale_id`, `recibido_por`); replay sin doble cobro/descuento; replay con carrito distinto → 409; 409 sin stock **sin registros parciales**; producto de otra sucursal/inactivo/sucursal inactiva → 409; 422 items vacíos/duplicados/cantidad 0/método/clave; 403 sin acceso/entrenador/auditor; listado scopeado y filtrado por estado; detalle con items y pago; pago visible en `GET /payments`; anulación devuelve stock y audita (doble anulación → 409, recepcionista no anula → 403, `motivo` obligatorio → 422, 404 inexistente); **ingresos excluyen la venta anulada** y `dashboard.ingresos_mes` la incluye mientras esté activa.
- Suite completa: **550 tests** (1 falla preexistente no relacionada: `AttendanceCheckInTest::test_sunday_exception_allows_cross_branch_only_on_sundays`, fecha fija `2026-11-15` vs membresía `now()-10d`).
- `vendor/bin/pint --test` → passed; `composer dump-autoload --strict-psr` → exit 0 (**200/200** clases de proyecto).

### Comportamiento y riesgos conocidos

- Anular una venta **no** toca el pago: la fila permanece en `GET /payments` pero se excluye de `GET /reports/incomes` y de `ingresos_mes`; si en el futuro se necesitan notas de crédito visibles, sería un trabajo aparte.
- No existen ajustes de stock con ledger (solo el `PUT /products/{id}` como corrección manual) ni alertas de stock mínimo.
- Las ventas no aceptan cliente, descuento ni notas: son operaciones de caja directa.
- El `codigo` de producto se valida en la aplicación (y por la unique de BD como respaldo ante carreras).
- Productos con `soft deletes`: si un producto borrado tiene ventas, sus items conservan el snapshot (FK restringe el borrado físico).

### Pendiente

- Frontend `gym-frontend`: catálogo de productos (CRUD + cambio de estado), pantalla de venta (carrito con búsqueda de productos y método de pago), listado de ventas con anulación y ajuste de stock.
