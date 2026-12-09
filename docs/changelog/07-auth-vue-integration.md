# Changelog

## 07 — Integración de autenticación para frontend Vue (2026-11-13) [F02.0.1]

### Alcance

Ajustes del backend para la integración de autenticación Vue: sesión (`/auth/me` + logout), scoping multisucursal de listados y rate limiting del login. Sin cookies, sin dependencias nuevas, sin cambios de nombres de permisos/roles ni de reglas de negocio de membresías/clientes/asistencia. Se mantiene Bearer Token (Sanctum).

### AccessControl — sesión

- `UserResource`: nuevos campos `is_super_admin` (siempre presente) y `permissions` (solo cuando la relación `permissions` está cargada) con los permisos efectivos vía `getAllPermissions()` (directos + heredados de rol).
- `AuthService::me()`: carga `roles` + `permissions`; `branches` ahora respeta `hasGlobalBranchAccess()` — roles globales reciben **todas** las sucursales (incluidas las creadas después), el resto solo sus asignadas.
- `AuthService::logout()`: revoca únicamente el `PersonalAccessToken` de la petición actual; los demás tokens del usuario siguen válidos. Maneja `TransientToken` (tests con `Sanctum::actingAs`) sin intentar `delete()`.
- `AuthController::logout()` + ruta `POST /api/v1/auth/logout` dentro del grupo autenticado (`auth:sanctum` + `active.user`).

### AccessControl — rate limiting del login

- `AuthService::login($data, $ip)`: `RateLimiter` nativo con clave `login:{ip}|{email}` (minúsculas), máximo **5 intentos en 60 s**.
- `hit()` en credenciales inválidas (401) e inactivos (403); `clear()` en login exitoso. Al superarse → 429 con envelope estándar y header `Retry-After`.
- `AccessControlException`: tercer parámetro opcional `retryAfter` (compatibilidad retroactiva con los usos existentes de 2 argumentos).
- `AuthController::login` pasa `$request->ip()` y agrega `Retry-After` cuando corresponde.

### Scoping multisucursal (auditoría F02.0)

- `BranchService::list($filters, $actor)`: sin acceso global → `whereIn(branches.id, asignadas)`. El scope se aplica **antes** de `search`/`status` (un `search` no puede "escapar" el filtro).
- `UserService::list($actor)`: sin acceso global → usuarios que comparten ≥1 sucursal con el actor **o** usuarios sin sucursales asignadas (conserva el flujo crear → asignar; un usuario recién creado es visible para quien lo creó).
- `BranchController::index` y `UserController::index` pasan el actor autenticado al service.

### Decisiones de diseño

1. `GET /users` incluye usuarios sin sucursales para no romper `POST /users/{id}/branches` (flujo de asignación posterior a la creación) y no ocultar usuarios recién creados.
2. `GET /branches` scopea **todos** los roles sin acceso global (no solo `admin-sucursal`): la regla de `BranchAccessService` es global vs. asignadas; sería incoherente que un recepcionista sin asignación viera más sucursales que un admin de sucursal.
3. Logout revoca solo el token actual: el frontend limpia su estado local; no hay sesiones server-side que invalidar globalmente.
4. El rate limiting usa una única clave IP+email (como pide la tarea): evita ataques repetidos a una cuenta desde un IP y, al incluir el IP, impide que un tercero bloquee el login de una víctima desde otro IP.
5. El login no incluye `permissions` (relación no cargada); el frontend los obtiene de `GET /auth/me` en el arranque de sesión.

### Archivos modificados

- `app/Domains/AccessControl/Resources/UserResource.php`
- `app/Domains/AccessControl/Services/AuthService.php`
- `app/Domains/AccessControl/Controllers/AuthController.php`
- `app/Domains/AccessControl/Exceptions/AccessControlException.php`
- `app/Domains/AccessControl/Services/UserService.php`
- `app/Domains/AccessControl/Controllers/UserController.php`
- `app/Domains/Branches/Services/BranchService.php`
- `app/Domains/Branches/Controllers/BranchController.php`
- `routes/v1.php`
- `docs/api.md`, `docs/autenticacion.md`

### Archivos nuevos (tests)

- `tests/Feature/AccessControl/AuthMeTest.php` (5)
- `tests/Feature/AccessControl/LogoutTest.php` (4)
- `tests/Feature/AccessControl/LoginRateLimitTest.php` (5)
- `tests/Feature/AccessControl/MultiBranchScopeTest.php` (7)

### Tests actualizados (justificado por el scoping)

- `BranchAccessTest::test_user_with_permission_can_list_assigned_branches_only` — antes asumía visibilidad global para `recepcionista`; ahora adjunta la sucursal esperada y verifica que solo aparece esa.
- `BranchCrudTest::test_user_with_permission_can_list_assigned_branches_only` — mismo cambio, conservando la aserción de estructura paginada.

### Resultado

- `composer test`: **390/390 (1109 aserciones)** — +21 pruebas nuevas sobre la base de 369.
- `vendor/bin/pint --test`: passed.
- `composer dump-autoload --strict-psr`: OK.

### Pendientes detectados

- `GET /branches/{id}` (detalle) solo exigía `branches.view` en `BranchPolicy::view`: un usuario con permiso podía leer metadatos de cualquier sucursal por ID aunque no tuviera la asignada. No se modificó en F02.0.1 porque el alcance auditó únicamente los listados `GET /branches` y `GET /users`; **resuelto en F02.0.2** (ver changelog 08).
- Rate limiting solo aplica al login; no hay protección en endpoints de búsqueda de clientes ni en la emisión de tokens por otros medios.
