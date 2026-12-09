# Changelog

## 02.1 — Auditoría y ajustes de AccessControl (2026-11-07)

### Cambios estructurales

- `User::hasGlobalBranchAccess()` (nuevo): `super-admin` **y `admin-general`** acceden a todas las sucursales, incluidas las creadas después de asignar el rol (regla consultada en cada operación, sin hooks en `branches`). `canAccessBranch()` usa este método.
- `UserBranchService::assign()`: `lockForUpdate` sobre la fila de `users` al inicio de la transacción → garantiza a lo sumo una sucursal `is_default=true` ante concurrencia (MariaDB; no-op en sqlite de pruebas).
- `BranchAccessService`: docblock documenta las reglas de acceso.

### Auditoría PSR-4

- Script de auditoría: 45/45 clases coinciden namespace↔ruta (sin cambios necesarios). Factory de `Branch` ya en la ruta convencional `database/factories/Domains/Branches/Models/`.

### Pruebas nuevas (8)

- `AuthTest`: token previo bloqueado tras desactivación; inactivo no puede operaciones de escritura.
- `BranchAccessTest`: admin-general asigna sin asignación previa; admin-general accede a sucursales creadas después; una sola sucursal predeterminada tras reasignaciones; permiso directo permite asignar sucursal propia; permiso directo respeta restricción (branch_id manipulado → 403); permiso heredado de rol respeta restricción.

### Resultado

- `php artisan test`: **51/51 pruebas (140 aserciones)**.
- `vendor/bin/pint --test`: passed.

## 02 — Módulo AccessControl (2026-11-07)

### Migraciones

- `add_status_to_users_table`: columna `status` (`active`/`inactive`), default `active`, indexada.
- `create_branches_table`: `id`, `name`, `code` (unique), `address`, `phone`, `status`, timestamps.
- `create_branch_user_table`: `user_id` FK, `branch_id` FK, `is_default`, unique `(user_id, branch_id)`.

### Modelos

- `App\Domains\Branches\Models\Branch` (nuevo): relación `users()` con pivot `is_default`.
- `App\Models\User`: `status`, `branches()`, `isSuperAdmin()`, `isActive()`, `canAccessBranch()`.

### Autorización

- `Gate::before` en `AppServiceProvider`: acceso global para `super-admin`.
- Middleware `EnsureUserIsActive` (alias `active.user`): bloquea usuarios inactivos (403).
- Policies: `UserPolicy`, `RolePolicy`, `BranchPolicy`.
- `BranchAccessService`: única fuente de verdad de acceso a sucursales; todo `branch_id` pasa por ahí.
- `AccessControlException` con status HTTP configurable (401/403/404).

### Seeders (idempotentes)

- `RoleSeeder` (6 roles), `PermissionSeeder` (7 permisos), `RolePermissionSeeder` (matriz), `AccessControlSeeder` (orquestador).
- Sin usuarios administradores por defecto.

### API (10 endpoints + smoke test)

`POST /auth/login`, `GET /auth/me`, `GET|POST /users`, `GET|POST /roles`, `GET /permissions`, `GET /branches`, `GET|POST /users/{id}/branches`.

### Pruebas

- `tests/Feature/AccessControl/`: `AuthTest` (7), `UserManagementTest` (9), `RolePermissionTest` (10), `BranchAccessTest` (15) — 41 casos.
- Resultado: **43/43 pruebas pasan (114 aserciones)** con `php artisan test`.
- SQLite en memoria (independiente de MariaDB).

### Docs

- Renombrados: `arquitectura.md` → `architecture.md`, `base-de-datos.md` → `database.md`.
- Actualizados `architecture.md`, `database.md`, `api.md`, `autenticacion.md`.

## 01 — Inicialización del backend (2026-10-31)

### Realizado

- Verificado: Laravel 12.70.2, PHP 8.3.32, Composer 2.4.1.
- Sanctum ^4.0 y Spatie Permission ^6.x instalados con configs y migraciones publicadas.
- `User` cableado con `HasApiTokens` y `HasRoles`.
- Estructura de dominios creada: `app/Domains/{AccessControl,Branches,Customers,Memberships,Attendance,Promotions,Reports}` con capas Controllers/Services/Models/Requests/Resources/Policies.
- Namespace `App\Domains\` registrado en `composer.json`.
- Convención de rutas versionadas: `routes/api.php` monta `routes/v1.php` bajo `/api/v1`.
- Documentación inicial en `docs/`.
- `AGENTS.md` actualizado a Laravel 12 / PHP 8.2+.

### Pendiente (manejado por el usuario)

- Conexión MariaDB en `.env` y base de datos `gym_system`.
- Habilitar extensión `pdo_mysql` en `php.ini`.
- Ejecutar `php artisan migrate` sobre la BD local.

### No realizado (reglas de la tarea)

- Sin módulos funcionales, migraciones de negocio ni lógica de negocio.
