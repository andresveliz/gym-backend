# Changelog

## 14 — Fecha de vencimiento en productos (control informativo) (2026-12-08)

### Objetivo

Agregar `fecha_vencimiento` al catálogo de productos para **controlar productos prontos a vencer o vencidos**, con filtro en el listado y un reporte dedicado. La venta **nunca se bloquea** por vencimiento.

### Decisiones (consultadas y aprobadas)

- **Solo informativo**: `POST /sales` no valida vencimiento; un producto vencido se vende normalmente (test de regresión incluido).
- **Consulta doble**: reporte nuevo `GET /reports/products-expiring` (como `memberships-expiring`, con `dias` paramétrico) **y** filtro `vencimiento=por_vencer|vencido` en `GET /products`.
- **Fechas pasadas permitidas** en store/update (para registrar stock recibido ya vencido); validación solo de formato `date`.
- **Campo opcional**: `NULL` = producto que no vence (agua, toallas, etc.).
- **Convención de fechas** alineada con membresías: **hoy cuenta como "por_vencer"** (`>= hoy` por vencer, `< hoy` vencido), todo en `America/La_Paz`; "por_vencer" en el listado = ventana fija de 30 días (`Product::DIAS_AVISO_VENCIMIENTO`).
- **Sin permisos nuevos**: el reporte usa `reports.view` y el filtro `products.view` → **48 permisos intactos**.
- **Alcance**: solo backend (el frontend `gym-frontend` queda como pendiente).

### Cambio

- **Migración**
  - `2026_12_08_000004_add_fecha_vencimiento_to_products_table`: `products.fecha_vencimiento` date **nullable** + índice.
- **Modelo `Product`**: `fillable`/`casts` (`date:Y-m-d` — el cast simple `date` guarda `Y-m-d 00:00:00` y rompe las comparaciones string contra límites `Y-m-d`), constantes `TIMEZONE`, `DIAS_AVISO_VENCIMIENTO = 30` y los 4 estados `VENCIMIENTO_*`; scopes `vencidos()` / `porVencer(int $dias)` (bindings en string `Y-m-d`, nunca Carbon) y `estadoVencimiento()` → `sin_vencimiento` \| `vencido` \| `por_vencer` \| `vigente`.
- **`ProductResource`**: expone `fecha_vencimiento` (`Y-m-d`) y `estado_vencimiento` (calculado, umbral 30 días).
- **Requests**: `StoreProductRequest`/`UpdateProductRequest` aceptan `fecha_vencimiento` (`sometimes|nullable|date`; `null` limpia); `IndexProductRequest` acepta `vencimiento` (`in:por_vencer,vencido`).
- **`ProductService`**: `create()`/`update()` persisten la fecha; `list()` aplica el scope según el filtro (componible con `estado`, `search` y `branch_id`).
- **Reporte `GET /reports/products-expiring`** (`reports.view`): `ExpiringProductsReportRequest` (`dias` 1–365 default 30, `branch_id`), `ReportService::expiringProducts()` espejo de `expiringMemberships` — solo productos **`activo`**, `por_vencer` ordenado por fecha asc + `vencidos` desc, item `{id, branch, nombre, codigo, precio, stock, estado, fecha_vencimiento, dias_restantes|dias_vencida}` — `ReportController::expiringProducts()` y ruta.
- **Factory `ProductFactory`**: estados `expired()` (−5 días) y `expiring()` (+5 días).

### Archivos modificados

- `database/migrations/2026_12_08_000004_add_fecha_vencimiento_to_products_table.php` (nueva)
- `app/Domains/Products/{Models/Product.php, Resources/ProductResource.php, Services/ProductService.php, Requests/{Store,Update,Index}ProductRequest.php}`
- `app/Domains/Reports/{Requests/ExpiringProductsReportRequest.php (nueva), Services/ReportService.php, Controllers/ReportController.php}`
- `routes/v1.php`
- `database/factories/Domains/Products/Models/ProductFactory.php`
- Tests: `tests/Feature/Reports/ExpiringProductsReportTest.php` (nuevo, 8); actualizados `ProductCrudTest` (+5 → 27) y `SaleTest` (+1 → 27)
- Docs: `docs/api.md`, `docs/database.md`, `docs/architecture.md`

### Pruebas

- `tests/Feature/Products/ProductCrudTest`: +5 — store con fecha pasada/vencida y con `null` (`sin_vencimiento`), 422 formato inválido, update set/clear (`por_vencer` → `sin_vencimiento`), `estado_vencimiento` `por_vencer` (hoy+30) vs `vigente` (hoy+31), filtro `vencimiento=por_vencer|vencido` (cada uno con 1 resultado; valor inválido → 422).
- `tests/Feature/Products/SaleTest`: +1 — **producto vencido se vende y descuenta stock** (bloquea regresiones de la decisión "no bloquear").
- `tests/Feature/Reports/ExpiringProductsReportTest`: 8 — ventana (hoy +0 y +10 incluidos, +31 fuera; hoy primero con `dias_restantes = 0`), vencidos (−1 y −5, orden desc por fecha más reciente primero; excluye `sin_fecha` e `inactivo`), `dias` paramétrico (7 → 0, 10 → 1), `dias` 0/400 → 422, scope por sucursal, 403 branch ajena, 403 entrenador, 200 auditor.
- Suite completa: **564 tests** (1 falla preexistente no relacionada: `AttendanceCheckInTest::test_sunday_exception_allows_cross_branch_only_on_sundays`, fecha fija `2026-11-15`).
- `vendor/bin/pint --test` → passed; `composer dump-autoload --strict-psr` → exit 0.

### Comportamiento y riesgos conocidos

- El vencimiento **no** cambia `estado` automáticamente (no hay cron): el producto sigue `activo` hasta que un admin lo desactive; el reporte y el filtro son la herramienta de control.
- El reporte considera **solo `estado = activo`**: los inactivos vencidos quedan fuera (decisión, espejo de `expiringMemberships` que usa `active()`).
- `estado_vencimiento` del listado usa la ventana fija de 30 días aunque el reporte acepte otro `dias`.
- `GET /payments` y los ingresos no se afectan: el vencimiento es un atributo del producto, no del cobro.

### Pendiente

- Frontend `gym-frontend`: campo en el formulario de producto, badge `estado_vencimiento` en el catálogo, filtro de vencimiento y pantalla del reporte `products-expiring`.
