# Changelog

## 03 — Módulo Branches (2026-11-09)

### Permisos nuevos (7 → 10)

- `PermissionSeeder`: `branches.create`, `branches.update`, `branches.delete`.
- `RolePermissionSeeder`: `super-admin` y `admin-general` reciben los 3; `admin-sucursal` recibe `branches.update` (aislamiento por policy, sin crear/eliminar); resto de roles sin cambios.

### Autorización

- `BranchPolicy` extendido (permanece en AccessControl para no romper el registro de `AppServiceProvider`):
  - `create` → `branches.create`.
  - `update` / `delete` → permiso + `canAccessBranch` (aislamiento de sucursal).
  - `viewUsers` → `users.view` + acceso a la sucursal.
  - `manageUsers` → `users.assign-branches` + acceso a la sucursal.
- `viewAny`/`view` sin cambio (`branches.view`): lectura del catálogo igual que en la Tarea 02.

### Dominio Branches (nuevo)

- `Exceptions/BranchException` (status HTTP configurable, espejo de `AccessControlException`).
- `Requests/`: `IndexBranchRequest`, `StoreBranchRequest`, `UpdateBranchRequest`, `ChangeBranchStatusRequest`, `AssignBranchUserRequest`.
- `Services/BranchService`: listado paginado con filtros (`search` por nombre/código, `status` default `active`, `per_page` 1–100), create, update, changeStatus y delete bloqueado con 409 si la sucursal tiene usuarios asignados (`branch_user` hace cascade delete y los desasignaría en silencio).
- `Services/BranchUserService`: valida sucursal activa (409) y delega el pivot en `app(UserBranchService::class)`.
- `Controllers/BranchController`, `Controllers/BranchUserController`.

### Modificaciones en AccessControl

- Eliminados `BranchController` y `BranchService` (absorbidos por el dominio Branches).
- `UserBranchService::remove()`: retira una sucursal del usuario; valida acceso del actor (`BranchAccessService`) y devuelve 404 si no estaba asignada.
- `UserResource`: campo adicional `is_default` cuando el modelo trae el pivot cargado (listado de usuarios por sucursal).

### API (9 endpoints de sucursal)

`GET|POST /branches`, `GET|PUT|DELETE /branches/{id}`, `PATCH /branches/{id}/status`, `GET|POST /branches/{id}/users`, `DELETE /branches/{id}/users/{userId}`.

- El listado paginado resuelve `{res, data: {data, links, meta}}` (payload paginado estándar de Laravel envuelto en el envelope).

### Pruebas

- Nuevos: `tests/Feature/Branches/BranchCrudTest` (30), `tests/Feature/Branches/BranchUserManagementTest` (20).
- Actualizadas: `BranchAccessTest` (shape paginado `data.data`), `RolePermissionTest` (10 permisos + matriz de sucursales).
- Auditoría PSR-4: 55/55 clases coinciden namespace↔ruta.
- Resultado: **`php artisan test`: 102/102 pruebas (285 aserciones)**; `vendor/bin/pint --test`: passed.

### Pendiente (manejado por el usuario)

- `php artisan db:seed --class=AccessControlSeeder` en la BD local `gym_system` para crear los 3 permisos nuevos (idempotente).
