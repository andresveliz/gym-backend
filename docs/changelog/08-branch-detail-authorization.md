# Changelog

## 08 — Autorización del detalle de sucursal (2026-11-13) [F02.0.2]

### Problema detectado

`GET /api/v1/branches/{id}` solo exigía `branches.view` (`BranchPolicy::view`): cualquier usuario con el permiso podía leer el detalle de **cualquier** sucursal por ID, sin verificar acceso multisucursal — inconsistente con `update`/`delete`/`viewUsers`/`manageUsers`, que sí combinan permiso + acceso.

### Cambio

- `app/Domains/AccessControl/Policies/BranchPolicy::view`: ahora exige `branches.view` **y** `User::canAccessBranch($branch->id)` — la misma composición que `update`/`delete` y el mismo método al que delega `BranchAccessService::canAccessBranch()` (fuente única de la regla, sin duplicar lógica).
- Reglas resultantes: `super-admin`/`admin-general` → cualquier sucursal (acceso global vía `Gate::before` + `canAccessBranch`); resto de roles → solo sucursales asignadas en `branch_user`; sin `branches.view` → 403.
- `BranchController::show` no cambió: sigue llamando `Gate::authorize('view', $branch)`; el 403 se renderiza igual que en el resto del API (mismo `AuthorizationException` que update/delete).

### Alcance del cambio

- La ability `view` de `BranchPolicy` solo se invoca desde `BranchController::show` (verificado por grep en `app/`): **ningún otro endpoint** cambia de comportamiento.
- Listados `GET /branches` y `GET /users` (corregidos en F02.0.1) intactos; sin cambios en reglas de negocio, roles ni permisos.

### Archivos modificados

- `app/Domains/AccessControl/Policies/BranchPolicy.php`
- `tests/Feature/Branches/BranchCrudTest.php`
- `docs/api.md`, `docs/autenticacion.md`, `docs/changelog/07-auth-vue-integration.md` (pendiente marcado como resuelto)

### Pruebas

- `BranchCrudTest::test_show_returns_branch` **reemplazada** (asumía visibilidad global para `recepcionista`) por 11 pruebas de detalle:
  - `test_global_role_can_view_any_branch` (super-admin)
  - `test_admin_general_can_view_any_branch_without_assignment`
  - `test_admin_sucursal_can_view_assigned_branch`
  - `test_admin_sucursal_cannot_view_foreign_branch` → 403
  - `test_recepcionista_can_view_assigned_branch` / `test_recepcionista_cannot_view_foreign_branch`
  - `test_entrenador_can_view_assigned_branch` / `test_entrenador_cannot_view_foreign_branch`
  - `test_auditor_can_view_assigned_branch` / `test_auditor_cannot_view_foreign_branch`
  - `test_show_requires_branch_view_permission` → 403 sin `branches.view`
  - `test_show_returns_404_for_missing_branch` (sin cambios)
- Regresión de CRUD: suite completa sin fallos.

### Resultado

- `composer test`: **400/400 (1123 aserciones)** — +10 pruebas sobre la base de 390.
- `vendor/bin/pint --test`: passed.
- `composer dump-autoload --strict-psr`: OK.
