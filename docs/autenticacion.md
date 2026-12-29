# Autenticación y autorización

## Sanctum (tokens de API)

- Paquete: `laravel/sanctum` ^4.0.
- Modelo `User` usa el trait `HasApiTokens`.
- Login: `POST /api/v1/auth/login` → token Bearer.
- Logout: `POST /api/v1/auth/logout` → revoca **solo** el `PersonalAccessToken` de la petición actual; los demás tokens del usuario permanecen válidos (con `Sanctum::actingAs` — `TransientToken` — no hay registro que eliminar y la respuesta sigue siendo 200).
- Rate limiting del login (`RateLimiter` nativo): clave `login:{ip}|{email}` (minúsculas), máximo 5 intentos en 60 s. Cuentan credenciales inválidas (401) e inactivos (403); el login exitoso limpia el contador. Al superarse → 429 con header `Retry-After`.
- Rutas protegidas con middleware `auth:sanctum` + `active.user`.
- Migración base: `create_personal_access_tokens_table`.

## Spatie Laravel Permission (roles y permisos)

- Paquete: `spatie/laravel-permission` ^6.x.
- Modelo `User` usa el trait `HasRoles`.
- Config: `config/permission.php` (`teams = false`, `register_permission_check_method = true`).
- Migración base: `create_permission_tables`.
- Tablas: `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`.
- Guard: `web`.

### Roles

`super-admin`, `admin-general`, `admin-sucursal`, `recepcionista`, `entrenador`, `auditor` (seeder idempotente `AccessControlSeeder`).

### Permisos

Permisos principales: `users.view`, `users.create`, `users.assign-branches`, `roles.view`, `roles.create`, `permissions.view`, `branches.view`, `branches.create`, `branches.update`, `branches.delete`, `payments.view`, `payments.create`, `reports.view`, `settings.update`, `products.view`, `products.create`, `products.update`, `products.change-status`, `sales.view`, `sales.create`, `sales.void` (**48 en total**).

Matriz rol→permisos en `docs/database.md` y en `database/seeders/RolePermissionSeeder.php`.

## Control de usuarios activos

- Campo `users.status` (`active`/`inactive`).
- Login rechaza inactivos (403).
- Middleware `EnsureUserIsActive` (alias `active.user`) bloquea peticiones de usuarios inactivos en rutas protegidas.
- Un token emitido mientras el usuario estaba activo **deja de funcionar** al desactivarlo: el middleware se evalúa en cada request contra el estado actual de la fila `users`.

## Multi-sucursal

- Acceso a sucursales verificado por `BranchAccessService` (relación `branch_user`).
- **Acceso global**: `super-admin` y `admin-general` (`User::hasGlobalBranchAccess()`) acceden a todas las sucursales, incluidas las nuevas — la regla es consultada en cada operación, no se materializa en la tabla `branch_user`.
- Resto de usuarios: solo sus filas en `branch_user`.
- **Listados scopeados server-side**: `GET /branches` y `GET /users` aplican las mismas reglas — roles globales ven todo; el resto solo ve sucursales/usuarios de sus asignaciones. En `GET /users` también se incluyen los usuarios **sin** sucursales asignadas (conserva el flujo crear usuario → asignar sucursales).
- **Detalle de sucursal**: `GET /branches/{id}` exige `branches.view` **y** acceso a la sucursal (`BranchPolicy::view` → `User::canAccessBranch()`, la misma regla que `update`/`delete`): global → cualquier sucursal; resto → solo sus asignadas.
- `GET /auth/me` devuelve `branches` según la misma regla (todas para acceso global, asignadas para el resto), además de `roles`, `permissions` efectivos (`getAllPermissions()`: directos + heredados de rol) e `is_super_admin`.
- Nunca confiar en `branch_id` del frontend: siempre validar con `BranchAccessService`.
- Restricción única `(user_id, branch_id)` en `branch_user`.
- **Sucursal predeterminada**: a lo sumo una por usuario; `UserBranchService` serializa los cambios con `lockForUpdate` sobre la fila del usuario dentro de la transacción (desmarca la anterior y marca la nueva de forma atómica).

## Protección de privilegios

- Solo `super-admin` puede asignar o quitar el rol `super-admin` (FormRequest + Service), así como modificar el propio rol `super-admin` o los roles de un usuario que lo tiene.
- Los permisos se asignan a roles vía seeder o con `PUT /roles/{id}` (sync completo, exige `roles.create`); los endpoints de roles (`POST`/`PUT`) exigen `roles.create`.
- Los roles de un usuario existente se reemplazan con `PUT /users/{id}/roles` (sync completo, exige `users.create`).
- Editar un usuario (`PUT /users/{id}`), cambiar su estado (`PATCH /users/{id}/status`) y resetear su password (`POST /users/{id}/password/reset`) reutilizan el permiso `users.create`; solo `super-admin` puede operar sobre usuarios `super-admin`.

## Cambio forzado de contraseña

- `POST /users/{id}/password/reset` (admin) deja el password en **`12345678`**, marca `users.must_change_password = true` y **revoca todos los tokens** del usuario (fuerza re-login).
- El login devuelve `data.user.must_change_password`; `GET /auth/me` también lo incluye para que el frontend redirija al cambio.
- El middleware `must.change.password` bloquea **todas** las rutas autenticadas con 403 (`"Debe cambiar su contraseña antes de continuar."`) mientras la flag esté activa, **excepto** `POST /auth/change-password`, `POST /auth/logout` y `GET /auth/me`.
- `POST /auth/change-password` exige `{current_password, new_password}` (min 8, distinta de la actual), verifica la actual con `Hash::check` (422 si no coincide) y limpia la flag.
- La columna `users.must_change_password` (boolean, default false) se crea con la migración `2026_12_20_000001_add_must_change_password_to_users_table` → `php artisan migrate --force` en producción.
- Los permisos **directos** (`model_has_permissions`) y los **heredados de roles** (`model_has_roles`) pasan por la misma autorización; las restricciones de sucursal se aplican además de cualquier permiso y no pueden saltarse manipulando `branch_id`.

## Comandos

```bash
php artisan db:seed --class=AccessControlSeeder   # idempotente
```
