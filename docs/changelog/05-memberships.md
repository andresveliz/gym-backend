# Changelog

## 05 — Módulo Memberships (2026-11-10)

### Permisos nuevos (18 → 32)

- `PermissionSeeder`: `membership-plans.view|create|update|change-status`, `promotions.view|create|update|change-status`, `memberships.view|create|update|change-status`, `memberships.sessions.view`, `memberships.sessions.adjust`.
- `RolePermissionSeeder`:

| Rol | Permisos memberships |
|---|---|
| super-admin, admin-general | los 14 |
| admin-sucursal | los 14 menos `promotions.create/update/change-status` (11; aislamiento por policies) |
| recepcionista | `membership-plans.view`, `promotions.view`, `memberships.view/create/change-status`, `memberships.sessions.view` (6; sin update ni adjust) |
| entrenador | ninguno |
| auditor | `membership-plans.view`, `promotions.view`, `memberships.view` (3) |

### Autorización

- `MembershipPlanPolicy` (nuevo): `viewAny` → `membership-plans.view`; `view` → permiso + (plan global visible para cualquiera con el permiso, plan de sucursal solo para esa sucursal); `create` → permiso (el acceso a la sucursal destino se valida en el Service); `update`/`changeStatus` → permiso + acceso a la sucursal, y planes globales (`branch_id null`) solo editables por roles globales (`hasGlobalBranchAccess`).
- `PromotionPolicy` (nuevo): permiso puro `promotions.*` sin filtro de sucursal (las promociones son globales); la exclusión de roles de sucursal la impone la matriz de permisos.
- `MembershipPolicy` (nuevo): `viewAny` → `memberships.view`; `view`/`update`/`changeStatus`/`sessionsView`/`sessionsAdjust` → permiso + `canAccessBranch(branch_id)`; `create` → `memberships.create` (la sucursal de contratación se valida en el Service vía `BranchAccessService::assertCanAccessBranch`; además el controlador exige `CustomerPolicy::view` sobre el cliente).
- Las 3 policies se registran con `Gate::policy` en `AppServiceProvider`.
- Listados e historial se filtran por las sucursales accesibles del actor (`scopeForBranches`); `branch_id` nunca se confía del frontend.

### Dominio Memberships (nuevo)

- Migraciones:
  - `2026_11_10_000001_create_membership_plans_table` — `branch_id` FK nullable (`NULL` = global), `tipo_membresia`, `dias_duracion`, `total_sesiones`, `precio` decimal(10,2), `access_scope`, `domingo_acceso`, `estado`, soft deletes, índice `(branch_id, estado)`.
  - `2026_11_10_000002_create_promotions_table` — `tipo_descuento`, `valor_descuento`, rango de fechas, soft deletes.
  - `2026_11_10_000003_create_membership_plan_promotion_table` — pivot con timestamps y unique `(membership_plan_id, promotion_id)`.
  - `2026_11_10_000004_create_memberships_table` — FKs customer/plan/branch (restrict), `promotion_id` nullOnDelete, 5 snapshots de plan, precios decimal, `estado` default `pendiente`, `created_by` FK users, soft deletes.
  - `2026_11_10_000005_create_membership_session_movements_table` — ledger sin soft deletes ni `updated_at`, `cantidad` firmada, `creado_por` FK users.
- `Models/MembershipPlan` (scopes `active`/`forBranches`/`search`, constantes de tipo/ámbito/estado), `Models/Promotion` (scopes `active`/`inEffect`/`search`, `isAvailableOn`), `Models/Membership` (constantes de estado, scopes `active`/`estado`/`forBranches`/`search` por datos del cliente), `Models/MembershipSessionMovement` (constantes `credit`/`debit`/`adjustment`).
- `Exceptions/MembershipException` (status HTTP configurable, espejo de `BranchException`).
- `Services/MembershipPlanService`: listado (planes globales + sucursales accesibles, default `activo`), detalle, create (plan global solo para roles globales → 403; acceso a sucursal vía `BranchAccessService`; normalización `por_tiempo`→`total_sesiones=null`, `por_sesion`→`dias_duracion=null`), update (edición libre protegida por snapshots), changeStatus.
- `Services/PromotionService`: listado (con filtro `en_vigencia` en `America/La_Paz`), detalle, create/update en transacción con `sync` de `plan_ids`, changeStatus, `discountFor` (valida que la promoción aplique al plan y que el descuento no supere el precio → 422).
- `Services/MembershipService` (`TIMEZONE = America/La_Paz`): listado e historial scopeados por sucursal; `contract` en `DB::transaction` → `assertCanAccessBranch` → plan (no eliminado, `activo`, disponible en la sucursal → 409) → promoción opcional (existe, activa y vigente → 409; vinculada al plan y descuento válido → 422) → snapshots → `fecha_fin = fecha_inicio + días` exactos (o `NULL` sin duración) → estado inicial derivado (`<= hoy` → `activo`, futuro → `pendiente`) → `created_by` → crédito inicial en el ledger si `total_sesiones_snapshot` no es `NULL`; `changeStatus` con máquina de estados (`expirado` → 422, transición inválida → 409, reactivar vencida → 409, `cancelado` terminal).
- `Services/MembershipAccessService` (`canUse`/`assertCanUse`): estado utilizable (`activo` o `pendiente` ya iniciado — sin cron en hosting compartido), `fecha_inicio <= hoy`, `fecha_fin >= hoy`, sucursal destino `active`, snapshot `access_scope` (`all_branches` → true; `single_branch` → misma sucursal o (`domingo_acceso_snapshot` y el día es domingo en `America/La_Paz`)). **No** descuenta ni valida saldo de sesiones (Attendance compondrá `canUse` + saldo + `debit`).
- `Services/MembershipSessionService`: `balance` calculado (`Σcredit + Σadjustment − Σdebit`), `credit` (apertura del ledger), `adjust` (transacción + `lockForUpdate` sobre la membresía, `cantidad > 0`, dirección `increase|decrease` con motivo obligatorio, movimiento firmado, saldo resultante < 0 → 409), `debit` (reservado para Attendance, rechaza saldo insuficiente → 409), `movements` paginado. Sin operaciones sobre membresías suspendidas/canceladas/vencidas/no vigentes → 409.
- `Requests/` (14): `IndexMembershipPlanRequest`, `StoreMembershipPlanRequest`, `UpdateMembershipPlanRequest`, `ChangeMembershipPlanStatusRequest`, `IndexPromotionRequest`, `StorePromotionRequest`, `UpdatePromotionRequest`, `ChangePromotionStatusRequest`, `IndexMembershipRequest`, `StoreMembershipRequest`, `ChangeMembershipStatusRequest`, `IndexMembershipHistoryRequest`, `GetMembershipSessionsRequest`, `StoreMembershipAdjustmentRequest`.
- `Resources/` (4): `MembershipPlanResource`, `PromotionResource` (con `plans`), `MembershipResource` (snapshots + precios + relaciones), `MembershipSessionMovementResource`.
- `Controllers/` (3): `MembershipPlanController`, `PromotionController`, `MembershipController` (delgados, `Log::info` inicial, `try/catch` con `MembershipException::status()`).
- Factories: `MembershipPlanFactory` (states `time`/`hybrid`/`allBranches`/`inactive`), `PromotionFactory` (`fixed`/`inactive`/`upcoming`/`expired`), `MembershipFactory` (`pending`/`suspended`/`cancelled`/`allBranches`/`withSundayAccess`).

### Decisiones de negocio confirmadas

1. Estado inicial de membresía derivado por fecha (`America/La_Paz`); `expirado` nunca seteable vía API (422); `pendiente` pasa a usable por fecha.
2. Ajustes de sesiones: campo `cantidad` (> 0) + campo `direccion` (`increase|decrease`); el movimiento `adjustment` almacena valor firmado.
3. Planes: edición libre en PUT (los snapshots protegen membresías existentes).
4. Disponibilidad: plan global listable/contratable en cualquier sucursal accesible y solo editable por roles globales; plan de sucursal solo en esa sucursal.
5. Promoción al contratar: `promotion_id` opcional explícito y validado.
6. `fecha_fin = fecha_inicio + días` exactos (no inclusivo).

### API (17 endpoints)

`GET|POST /membership-plans`, `GET|PUT /membership-plans/{id}`, `PATCH /membership-plans/{id}/status`, `GET|POST /promotions`, `GET|PUT /promotions/{id}`, `PATCH /promotions/{id}/status`, `GET|POST /memberships`, `GET /memberships/{id}`, `GET /customers/{customerId}/memberships`, `PATCH /memberships/{id}/status`, `GET /memberships/{id}/sessions`, `POST /memberships/{id}/sessions/adjustments`.

### Modificaciones en módulos anteriores

- `PermissionSeeder` / `RolePermissionSeeder`: +14 permisos y matriz de roles (idempotente).
- `AppServiceProvider`: registro de `MembershipPlanPolicy`, `PromotionPolicy`, `MembershipPolicy`.
- `routes/v1.php`: 17 rutas nuevas dentro del grupo autenticado (rutas fijas `/memberships/{id}/sessions*` declaradas antes de `/memberships/{id}`).
- `RolePermissionTest`: aserción de conteo de permisos actualizada de 18 a 32 (actualización justificada).
- `docs/architecture.md`: árbol de dominios sin `Promotions/` (vive en Memberships), policies documentadas, auditoría PSR-4 122/122.
- `docs/database.md`: matriz de 32 permisos y esquema Memberships (5 tablas).
- `docs/api.md`: sección Memberships con los 17 endpoints.

### Pruebas

- Nuevos: `tests/Feature/Memberships/MembershipPlanCrudTest` (25), `PromotionCrudTest` (15), `MembershipContractTest` (17), `MembershipStatusTest` (16), `MembershipSessionsTest` (21), `MembershipAccessRuleTest` (14), `MembershipListingTest` (15). Total nuevas: **123**.
- Cobertura: CRUD de planes con normalización y snapshots intactos; promociones con validación de fechas/porcentaje/fijo y vinculación; contratación (snapshots, `fecha_fin`, estados derivados, promociones, plan inactivo/de otra sucursal, sucursal y cliente no autorizados); máquina de estados (`expirado` 422, terminalidad, vencidas); saldo del ledger (crédito inicial, ajustes ±, 409 por saldo negativo o estado inválido, `debit` vía service para Attendance); reglas `canUse` (alcance, domingo, vigencia, timezone); listado/historial scopeados por sucursal y permisos por rol.
- Auditoría PSR-4: 122/122 clases coinciden namespace↔ruta.
- Resultado: **`composer test`: 313/313 pruebas (822 aserciones)**; `vendor/bin/pint --test`: passed.

### Pendiente (manejado por el usuario)

- `php artisan db:seed --class=AccessControlSeeder` en la BD local `gym_system` para crear los 14 permisos nuevos (idempotente).
- `php artisan migrate` en local para crear las 5 tablas nuevas (nunca contra producción sin proceso aprobado).

### No realizado (reglas de la tarea)

- Attendance no desarrollada (Tarea 06): `MembershipSessionService::debit` y `MembershipAccessService::canUse` quedan listos para componer allí, junto con la deduplicación de asistencia y el consumo atómico de sesiones.
- No existe `PUT /memberships` (el permiso `memberships.update` queda sin endpoint, documentado como pendiente).
- No hay endpoints `DELETE` en el módulo (consistente con el resto del sistema).
- No se implementó concurrencia real en pruebas (SQLite ignora `FOR UPDATE`): la guarda de saldo se probó con operaciones encadenadas; el lock queda documentado para MariaDB.
