# Changelog

## 12 — Sesión casual de invitado con cobro obligatorio (2026-12-07)

### Objetivo

Permitir registrar la entrada de un invitado **sin membresía** cobrando un precio configurable en el momento: `POST /attendances/guest` crea la asistencia y el pago en una sola transacción.

### Decisiones (consultadas y aprobadas)

- **Modelo**: asistencia de invitado sin membresía; **siempre se cobra** (nunca gratis).
- **Precio**: clave `guest_session_price` de la nueva tabla `settings` (default **15 Bs**, sembrada por la migración). El backend nunca acepta un `importe` del cliente.
- **Cliente**: placeholder compartido **"Cliente Sesión"** (`firstOrCreate`, CI reservada no numérica `invitado`, nombres `Cliente` / apellidos `Sesión`, celular `00000000`). **No** se registra al asistente real ni se linkea un cliente existente.
- **Endpoint anónimo**: no recibe `ci`; `membership_id` de la asistencia queda `NULL`.
- **Autorización**: `attendances.create` + `payments.create` (el recepcionista ya tiene ambos; sin permiso nuevo para el registro). La lectura del precio es `GET /settings/{key}` autenticado; la escritura es `PUT /settings/{key}` con el permiso nuevo **`settings.update`** → **41 permisos** (super-admin, admin-general, admin-sucursal; no recepcionista ni auditor).
- **Alcance**: solo backend (el frontend `gym-frontend` queda como pendiente).

### Cambio

- **Migraciones**
  - `2026_12_07_000001_create_settings_table`: tabla `settings` (`key` unique, `value`) + fila `guest_session_price = 15`.
  - `2026_12_07_000002_make_attendance_membership_nullable`: `attendances.membership_id` → nullable.
  - `2026_12_07_000003_make_payment_membership_nullable_and_link_attendance`: `payments.membership_id` → nullable (la unique sigue admitiendo múltiples `NULL`) + columna `attendance_id` nullable **unique** FK → `attendances` (un pago por asistencia).
- **Dominio Settings (nuevo)**: `Setting` (allowlist `ALLOWED_KEYS`), `SettingService` (`get`/`set`/`guestSessionPrice`), `SettingController` (`show`/`update`), `ShowSettingRequest` (autenticado) y `UpdateSettingRequest` (`settings.update`, `value` numérico 0.01–9999999.99), `SettingPolicy::update` registrada en `AppServiceProvider`.
- **Attendance**: constante `Attendance::TIPO_INVITADO = 'invitado'`, relación `payment()` (hasOne), `GuestAttendanceRequest`, `AttendanceService::guest()` (valida acceso/sucursal, replay por `idempotency_key` con `matchesIdempotency`, transacción asistencia+cobro, catch de `QueryException` concurrente) y `AttendanceController::guest()` (201/200 con `{attendance, payment}`).
- **`AttendanceService::summary()`**: `por_tipo_membresia` ahora usa `LEFT JOIN` + `COALESCE(tipo_membresia_snapshot, 'sin_membresia')` para que los invitados no desaparezcan del conteo.
- **`CustomerService::findOrCreateGuest()`**: `firstOrCreate` por CI `invitado` con `withTrashed` + `restore()` si fue borrado.
- **Payments**: `PaymentService::registerForGuest()` (importe desde `SettingService`, `membership_id = null`, `attendance_id` enlazado, `fecha_pago` en `America/La_Paz`), `attendance_id` en `fillable` y relación `attendance()`.
- **Requests/permisos**: `IndexAttendanceRequest` acepta `tipo_asistencia = invitado`; `AttendanceController::error()` también mapea `PaymentException` (precio no configurado → 500).
- **Rutas**: `POST /attendances/guest`, `GET|PUT /settings/{key}`.
- **Seeders**: `settings.update` en `PermissionSeeder` y en `RolePermissionSeeder` (super-admin, admin-general, admin-sucursal).

### Archivos modificados

- `database/migrations/2026_12_07_00000{1,2,3}_*.php` (nuevas)
- `app/Domains/Settings/**` (nuevo dominio: Model, Service, Controller, Requests, Policy)
- `app/Domains/Attendance/{Models,Requests,Controllers,Services}/*`
- `app/Domains/Customers/Services/CustomerService.php`
- `app/Domains/Payments/{Models,Services}/*`
- `app/Providers/AppServiceProvider.php`, `routes/v1.php`
- `database/seeders/{PermissionSeeder,RolePermissionSeeder}.php`
- Tests: `tests/Feature/Attendance/GuestAttendanceTest.php` (nuevo, 13), `tests/Feature/Settings/SettingTest.php` (nuevo, 8); actualizados `AuthMeTest` y `RolePermissionTest` (40 → 41 permisos)
- Docs: `docs/api.md`, `docs/database.md`, `docs/architecture.md`, `docs/autenticacion.md`

### Pruebas

- `tests/Feature/Attendance/GuestAttendanceTest`: 13 — 201 con placeholder y cobro 15; replay sin doble cobro; placeholder compartido; precio actualizado por `PUT /settings`; 403 sin acceso/entrenador; 409 sucursal inactiva; 422 `metodo` inválido; 409 clave usada por otra operación; 500 sin precio o con precio 0 **sin asistencia parcial**; invitados visibles en listado + resumen (`sin_membresia`); pago visible en `GET /payments`.
- `tests/Feature/Settings/SettingTest`: 8 — lectura default 15, 401 sin auth, 422 clave desconocida, escritura, 403 recepcionista, 422 valor ≤ 0/no numérico, acceso admin-sucursal.
- Suite completa: **502 tests** (1 falla preexistente no relacionada: `AttendanceCheckInTest::test_sunday_exception_allows_cross_branch_only_on_sundays`, fecha fija `2026-11-15` vs membresía `now()-10d`).

### Comportamiento y riesgos conocidos

- El placeholder aparece en el listado de clientes y suma en sus conteos (decidido).
- `GET /customers/{id}/payments` del placeholder **no** muestra sus cobros (el filtro usa `whereHas membership`); sí aparecen en `GET /payments` y en los reportes de ingresos/`dashboard` (leen `payments` directo por `branch_id`).
- `GET /reports/attendances` agrupa por `tipo_asistencia`, por lo que incluye `invitado` automáticamente.
- Los reportes de ingresos incluyen los cobros de invitados sin cambios (mismo origen de datos `payments`).

### Pendiente

- Frontend `gym-frontend`: formulario de sesión de invitado (selector de método de pago + confirmación de precio) y pantalla para editar `guest_session_price`.
