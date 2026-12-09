# Changelog

## 04 — Módulo Customers (2026-11-09)

### Permisos nuevos (10 → 18)

- `PermissionSeeder`: `customers.view`, `customers.create`, `customers.update`, `customers.delete`, `customers.change-status`, `customers.upload-photo`, `customers.delete-photo`, `customers.lookup`.
- `RolePermissionSeeder`:

| Rol | Permisos customers |
|---|---|
| super-admin, admin-general | los 8 |
| admin-sucursal | los 8 (aislamiento por policy sobre `registro_branch_id`) |
| recepcionista | view, create, change-status, upload-photo, delete-photo, lookup (sin update ni delete) |
| entrenador | ninguno |
| auditor | view, lookup |

### Autorización

- `CustomerPolicy` (nuevo, en el dominio Customers; registrado con `Gate::policy` en `AppServiceProvider`):
  - `viewAny`/`view` → `customers.view` (+ acceso a `registro_branch_id` en `view`).
  - `create` → `customers.create` (el acceso a la sucursal se valida en el Service vía `BranchAccessService`).
  - `update` / `delete` / `changeStatus` / `uploadPhoto` / `deletePhoto` → permiso + `canAccessBranch(registro_branch_id)`.
  - `lookupCode` → `customers.lookup`: autorización dedicada para la consulta por código de futuras asistencias. Payload mínimo y **sin** filtro de sucursal (un cliente puede ser consultado en cualquier sede).
- El listado se filtra por las sucursales accesibles del actor (`scopeForBranches`): super-admin/admin-general ven todo (acceso global por rol); el resto solo sus sucursales de `branch_user`.
- `registro_branch_id` nunca se confía del frontend: se valida `exists:branches,id` en el FormRequest y `BranchAccessService::assertCanAccessBranch` dentro de la transacción de creación/actualización.
- Clientes eliminados (soft delete) inaccesibles en listados, detalle, búsqueda y lookup.

### Dominio Customers (nuevo)

- Migraciones:
  - `2026_11_09_000001_create_customer_code_sequences_table` — tabla de secuencia con fila sembrada (`last_value = 100000`).
  - `2026_11_09_000002_create_customers_table` — `registro_branch_id` FK, `codigo` unique global, `ci` unique nullable, `celular` indexado, `(registro_branch_id, estado)`, soft deletes.
- `Models/Customer` (soft deletes, `registrationBranch` belongsTo, scopes `active`/`inactive`/`forBranches`/`search`) y `Models/CustomerCodeSequence`.
- `Services/CustomerCodeService`: códigos numéricos secuenciales de 6 dígitos desde `100001`, generados con `lockForUpdate` sobre la secuencia dentro de transacción (independiente del ID, protegido contra colisiones concurrentes; reintento ante unique violation).
- `Services/CustomerService`: listado paginado con filtros y scope por sucursal, create (transacción: acceso a sucursal + código + CI único), update (inmutables `codigo`/`estado`), changeStatus, delete lógico, uploadPhoto/deletePhoto (disco `public`, carpeta `customers/`, solo se persiste la ruta; reemplazo seguro que borra el archivo anterior tras confirmar la BD y descarta el nuevo si falla la escritura), findByCode.
- `Exceptions/CustomersException` (status HTTP configurable, espejo de `BranchException`).
- `Requests/`: `IndexCustomerRequest`, `SearchCustomerRequest`, `StoreCustomerRequest`, `UpdateCustomerRequest`, `ChangeCustomerStatusRequest`, `StoreCustomerPhotoRequest` (mimes jpg/jpeg/png/webp + max 2 MB con mensajes en español), `LookupCustomerCodeRequest` (valida el parámetro de ruta `{code}`).
- `Resources/CustomerResource` (con `registration_branch` y URL pública de la foto) y `Resources/CustomerLookupResource` (payload mínimo).
- `Controllers/CustomerController`, `Policies/CustomerPolicy`, factory `CustomerFactory`.

### Fotografías

- Formatos JPG/JPEG/PNG/WebP, máximo 2 MB, validados en backend.
- Almacenamiento en `storage/app/public/customers` (disco `public`, preparado para Hostinger con `php artisan storage:link`); en MariaDB solo se guarda la ruta en `customers.fotografia`.
- El frontend nunca envía rutas: solo el campo `fotografia` como archivo.

### API (10 endpoints)

`GET|POST /customers`, `GET /customers/search`, `GET /customers/code/{code}`, `GET|PUT|DELETE /customers/{id}`, `PATCH /customers/{id}/status`, `POST|DELETE /customers/{id}/photo`.

### Modificaciones en módulos anteriores

- `PermissionSeeder` / `RolePermissionSeeder`: +8 permisos y matriz de roles (idempotente).
- `AppServiceProvider`: registro de `CustomerPolicy`.
- `routes/v1.php`: 10 rutas nuevas dentro del grupo autenticado (las rutas fijas `search` y `code/{code}` se declaran antes de `/{id}`).
- `RolePermissionTest`: aserción de conteo de permisos actualizada de 10 a 18.

### Pruebas

- Nuevos: `tests/Feature/Customers/CustomerCrudTest` (28), `CustomerSearchTest` (12), `CustomerPhotoTest` (12), `CustomerBranchAccessTest` (18), `CustomerLookupTest` (12), `tests/Unit/Customers/CustomerCodeServiceTest` (6). Total nuevas: **88**.
- Cobertura: registro, generación/unicidad de códigos, CI duplicado, actualización, búsquedas, paginación, cambio de estado, carga/formato/tamaño/borrado de fotos, eliminación lógica, restricciones por sucursal, permisos, acceso no autorizado y manipulación de `registro_branch_id`. Fotos probadas con `Storage::fake('public')`.
- Auditoría PSR-4: 78/78 clases coinciden namespace↔ruta.
- Resultado: **`php artisan test`: 190/190 pruebas (531 aserciones)**; `vendor/bin/pint --test`: passed.

### Pendiente (manejado por el usuario)

- `php artisan db:seed --class=AccessControlSeeder` en la BD local `gym_system` para crear los 8 permisos nuevos (idempotente).
- `php artisan storage:link` en Hostinger para servir `storage/app/public/customers`.

### No realizado (reglas de la tarea)

- Membresías y asistencias no desarrolladas.
- No se borró el archivo de foto al hacer delete lógico del cliente (permite restauración); queda como pendiente futuro.
