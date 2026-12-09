# Changelog

## 06 — Módulo Attendance (2026-11-11)

### Permisos nuevos (32 → 37)

- `PermissionSeeder`: `attendances.view`, `attendances.create`, `attendances.create-manual`, `attendances.view-all`, `attendances.summary`.
- `RolePermissionSeeder`:

| Rol | Permisos attendances |
|---|---|
| super-admin | los 5 |
| admin-general | los 5 |
| admin-sucursal | `view`, `create`, `create-manual`, `summary` (sin `view-all`) |
| recepcionista | `view`, `create`, `create-manual`, `summary` (sin `view-all`) |
| entrenador | ninguno |
| auditor | `view`, `summary` (solo lectura) |

### Autorización

- `AttendancePolicy` (nuevo): `viewAny` → `attendances.view`; `view` → `attendances.view` + `canAccessBranch(branch_id)`; `create` → `attendances.create` (check-in); `createManual` → `attendances.create-manual`; `summary` → `attendances.summary`.
- Registrada con `Gate::policy` en `AppServiceProvider`.
- **Alcance multisucursal**: los listados, el detalle, el historial y el resumen se restringen a las sucursales accesibles del actor, salvo que tenga `attendances.view-all` (solo super-admin y admin-general). `branch_id` nunca se confía del frontend: check-in y manual lo validan con `BranchAccessService::assertCanAccessBranch` (403 si el actor no tiene acceso) y luego exigen sucursal `active` (409).

### Dominio Attendance (nuevo)

- Migración `2026_11_11_000001_create_attendances_table` — `customer_id`/`membership_id`/`branch_id` FK restrict, `asistencia` datetime, `tipo_asistencia` (`teclado`|`manual`), `session_consumida` boolean default false, `session_movement_id` FK → membership_session_movements nullOnDelete, `registrado_por` FK users nullOnDelete, `notas`, `idempotency_key` **unique** (admite múltiples `NULL` en MariaDB y SQLite), índices `(customer_id, asistencia)`, `(membership_id, asistencia)`, `(branch_id, asistencia)`, `asistencia`, `registrado_por`. **Sin soft deletes** (registro histórico inmutable; no hay endpoints de edición/borrado).
- `Models/Attendance` — constantes `TIPO_TECLADO`/`TIPO_MANUAL`, casts (`asistencia` datetime, `session_consumida` boolean), relaciones `customer`/`membership`/`branch`/`registeredBy`/`sessionMovement`, `scopeForBranches` con columna calificada (`attendances.branch_id`, necesaria porque el resumen hace join con `memberships`).
- `Exceptions/AttendanceException` (status HTTP configurable, espejo de `BranchException`/`MembershipException`).
- `Services/AttendanceService` (`TIMEZONE = America/La_Paz`):
  - `checkIn`/`manual` → flujo único `register`: `CustomerService::findByCode` → 404 si no existe, 409 si cliente `inactive` → `assertCanAccessBranch` (403) → sucursal inexistente/inactiva → 409 → **fast-path idempotencia**: si la clave ya existe, replay solo cuando coincide `customer_id + branch_id + tipo_asistencia` (200 «Ingreso ya registrado.»); claves reutilizadas para otra operación → 409.
  - **Selección determinista de membresía**: candidatas del cliente ordenadas `fecha_fin IS NULL` ASC, `fecha_fin` ASC, `id` ASC; se filtran con `MembershipAccessService::canUse` (estado, vigencia, alcance snapshot, excepción de domingo) y, si la membresía consume sesiones, con saldo ≥ 1. Con `membership_id` explícito (manual) se restringe a esa membresía **sin fallback**; ninguna válida → 409.
  - **Transacción única** (`DB::transaction`): crear Attendance → si consume (`tipo_membresia_snapshot` ∈ `por_sesion`|`hibrido`) `app(MembershipSessionService::class)->debit(m, 1, motivo, userId)` → persistir `session_movement_id` + `session_consumida`. Cualquier fallo revierte la asistencia: `MembershipException` se re-mapea a `AttendanceException` con su status (409 típico); `QueryException` por violación del unique de `idempotency_key` hace rollback y reintenta el replay (o 409).
  - `consumesSessions`: `por_tiempo` nunca consume; `por_sesion`/`hibrido` consumen 1 por ingreso (múltiples ingresos diarios permitidos: **no** hay unique cliente+fecha).
  - `list`/`find`/`historyFor`/`today`/`summary`: listados paginados con `with()` (cliente, membresía+plan, sucursal, usuario, movimiento); `summary` devuelve `fecha` (default hoy en `America/La_Paz`), `total_ingresos`, `clientes_unicos` (**`COUNT(DISTINCT customer_id)`**, no filas), `por_sucursal`, `ingresos_manuales` y `por_tipo_membresia`.
- `Requests/` (4): `CheckInAttendanceRequest` (`code`, `branch_id`, `idempotency_key` **obligatoria**, min 8 / max 100), `ManualAttendanceRequest` (`code`, `branch_id`, `motivo` obligatorio, `notas`, `membership_id`, `idempotency_key` opcional), `IndexAttendanceRequest` (filtros `fecha_inicio`, `fecha_fin`, `customer_id`, `codigo`, `branch_id`, `membership_id`, `tipo_asistencia`, `registrado_por`, `per_page`), `SummaryAttendanceRequest` (`fecha`).
- `Resources/` (2): `AttendanceResource` (detalle/listados, foto del cliente vía `Storage::disk('public')->url`), `CheckInResource` (respuesta de check-in/manual: cliente con foto, sucursal, membresía con plan y vigencia, `saldo_sesiones` **post-descuento** solo cuando se consumió sesión, `session_consumida`, `session_movement_id`, `registrado_por`).
- `Controllers/AttendanceController` — 7 acciones delgadas: `Log::info` inicial, `try/catch` + `error()` con status de `AttendanceException`/`AccessControlException`.
- `Factories/AttendanceFactory` (states `manual`/`consumed`).

### Decisiones de negocio confirmadas

1. `branch_id` **requerido en body** de `check-in` y `manual`, validado con `BranchAccessService`.
2. Matriz de permisos completa (32 → 37) tal como se aprobó (ver arriba).
3. `idempotency_key` **obligatoria en check-in**, opcional en manual.
4. Concurrencia: sin suite paralela en MariaDB (`phpunit.mariadb.xml`); las pruebas simulan fallos con listeners de modelos y la limitación queda documentada aquí.

### API (7 endpoints)

`POST /attendances/check-in`, `POST /attendances/manual`, `GET /attendances`, `GET /attendances/{id}`, `GET /attendances/customer/{customerId}`, `GET /attendances/today`, `GET /attendances/summary`.

- Check-in/manual responden `201` (registro nuevo) o `200` (replay idempotente) con envelope `{res, message, data}` y `CheckInResource`.
- Rutas fijas (`/check-in`, `/manual`, `/today`, `/summary`, `/customer/{customerId}`) declaradas antes de `/attendances/{id}`.

### Modificaciones en módulos anteriores

- `PermissionSeeder` / `RolePermissionSeeder`: +5 permisos y matriz de roles (idempotente).
- `AppServiceProvider`: registro de `AttendancePolicy`.
- `routes/v1.php`: 7 rutas nuevas dentro del grupo autenticado.
- `RolePermissionTest`: aserción de conteo de permisos actualizada de 32 a 37 + nuevo `test_attendance_permissions_matrix` (actualización justificada).
- `MembershipSessionService::debit` y `MembershipAccessService::canUse` pasan a estar **en uso** por Attendance (sin refactor: el `DB::transaction` anidado de `debit` es un savepoint y su `lockForUpdate` se mantiene hasta el commit de la transacción externa).
- `docs/architecture.md`, `docs/database.md` (matriz 37 permisos + esquema `attendances`), `docs/api.md` (sección Attendance).

### Pruebas

- Nuevos: `tests/Feature/Attendance/AttendanceCheckInTest` (20), `AttendanceManualTest` (10), `AttendanceListingTest` (15), `AttendanceTodaySummaryTest` (10) + `test_attendance_permissions_matrix` en `RolePermissionTest`. Total nuevas: **56**.
- Cobertura: flujo feliz (descuento de sesiones, saldo post-descuento, `por_tiempo` sin consumo), idempotencia (replay 200 sin doble descuento, clave reusada → 409, validación), reglas de negocio (código inexistente 404, cliente inactivo, sin membresía válida, membresía de otra sucursal, sin saldo, vencida, selección determinista con fallback, excepción de domingo), autorización (403 por sucursal no accesible, sucursal inactiva 409, entrenador/auditor sin create), manual (motivo obligatorio, membresía explícita sin fallback, idempotencia opcional), listados y filtros (scope vs `view-all`, filtros por tipo/código/fecha), detalle (404/403), historial por cliente (scope), `today` (día en `America/La_Paz`), `summary` (totales, clientes únicos con `COUNT DISTINCT`, por sucursal/tipo, manuales, fecha, scope, validación, permisos) y **atomicidad**: listener que provoca un fallo en el ledger dentro de la transacción → la asistencia queda revocada (0 filas) y el saldo intacto.
- Limitación documentada: el replay del unique de `idempotency_key` ante escritura concurrente real no se puede ejercitar en SQLite mon conexión (`:memory:`); se cubren los caminos de replay secuencial, clave reusada y rollback, y la rama `QueryException` queda verificada por revisión de código.
- Auditoría PSR-4: 138/138 clases coinciden namespace↔ruta (app + factories + seeders + tests).
- Resultado: **`composer test`: 369/369 pruebas (1017 aserciones)**; `vendor/bin/pint --test`: passed.

### Pendiente (manejado por el usuario)

- `php artisan migrate` en local para crear `attendances` (ejecutado; nunca contra producción sin proceso aprobado).
- `php artisan db:seed --class=AccessControlSeeder` en la BD local para crear los 5 permisos nuevos (ejecutado; 37 permisos).

### No realizado (reglas de la tarea)

- No existen endpoints `PUT`/`DELETE` de asistencias: el registro histórico es inmutable vía API.
- No se deduplica por cliente+fecha: múltiples ingresos diarios son válidos.
- No se creó suite `phpunit.mariadb.xml` ni workers/Redis: la app sigue en hosting compartido.
