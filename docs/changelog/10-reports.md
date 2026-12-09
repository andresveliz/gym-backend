# Changelog

## 10 — Módulo de reportes (2026-12-02)

### Objetivo

Cinco reportes de solo lectura para el frontend: KPIs de dashboard, ingresos por rango, asistencias por rango, membresías por vencer/expiradas y nuevos clientes — con scope de sucursales y un único permiso `reports.view`.

### Decisiones

- **Backend únicamente**: sin frontend, sin exportaciones (CSV/PDF) ni gráficas; los endpoints devuelven series listas para el frontend.
- **Un solo permiso `reports.view`** (39 → 40): `super-admin`, `admin-general`, `admin-sucursal`, `auditor`; `recepcionista` y `entrenador` no lo reciben. No hay `reports.create/update/delete` ni `reports.view-all`: el scope de sucursal se resuelve con las reglas existentes (`hasGlobalBranchAccess()` → todas; resto → sus asignadas), sin excepción nueva.
- **`branch_id` nunca se confía**: el filtro opcional se valida con `BranchAccessService::assertCanAccessBranch` (403 si no es accesible), igual que el resto de módulos.
- **Timezones (verificado empíricamente)**: `asistencia`/`fecha_pago` almacenan hora wall de `America/La_Paz` → límites como strings `"Y-m-d 00:00:00"` y agrupación con `toDateString()` sin conversión; `created_at` se almacena en UTC → límites como instantes UTC del borde del día y agrupación con `->setTimezone('America/La_Paz')->toDateString()`.
- **Rangos por defecto**: dashboard e incomes/new-customers = mes actual; attendances = últimos 7 días; `dias` de vencimiento = 30 (rango 1–365). `fecha_inicio`/`fecha_fin` se exigen mutuamente (`required_with`, no `sometimes`) y `fecha_fin >= fecha_inicio`.
- **Expiradas**: `estado=expirado` OR (`estado=activo` AND `fecha_fin < hoy`) — una membresía activa con fecha pasada también cuenta; canceladas no entran.
- **Series diarias completas**: todos los desgloses por día incluyen los días sin datos en 0 (array llenado antes de agregado) para gráficas directas.
- **Sin paginación**: respuestas `{res, data}` planas (reportes acotados por rango; los desgloses por sucursal se hidratan con `name`/`code`).

### Cambio

- **Nuevo dominio `app/Domains/Reports`**: `Report.php` (clase marcador para la policy), `Policies/ReportPolicy.php` (`viewAny` → `reports.view`), `Exceptions/ReportsException.php` (status configurable, default 400), `Services/ReportService.php` (los 5 reportes + helpers de timezone/scope), `Controllers/ReportController.php` (delgados; `error()` mapea `ReportsException`/`AccessControlException` por `status()`, resto 400), 5 FormRequests (`Dashboard`, `Income`, `AttendanceRange`, `ExpiringMemberships`, `NewCustomers`).
- **Rutas `routes/v1.php`** (grupo `auth:sanctum` + `active.user`): `GET /reports/dashboard`, `/reports/incomes`, `/reports/attendances`, `/reports/memberships-expiring`, `/reports/new-customers`.
- **`Gate::policy(Report::class, ReportPolicy::class)`** en `AppServiceProvider`.
- **Permisos (39 → 40)**: `reports.view` en `PermissionSeeder` y en `RolePermissionSeeder` (super-admin, admin-general, admin-sucursal, auditor).

### Archivos nuevos

- `app/Domains/Reports/{Report, Exceptions/ReportsException, Policies/ReportPolicy, Services/ReportService, Controllers/ReportController}.php`
- `app/Domains/Reports/Requests/{Dashboard,Income,AttendanceRange,ExpiringMemberships,NewCustomers}ReportRequest.php`
- `tests/Feature/Reports/{DashboardReport,IncomeReport,AttendanceRangeReport,ExpiringMembershipsReport,NewCustomersReport}Test.php`
- `docs/changelog/10-reports.md`

### Archivos modificados

- `app/Providers/AppServiceProvider.php` (registro de `ReportPolicy`)
- `routes/v1.php` (5 rutas + import)
- `database/seeders/{PermissionSeeder,RolePermissionSeeder}.php` (`reports.view`)
- Tests actualizados (justificado): `RolePermissionTest` (39→40), `AuthMeTest` (39→40 + `assertContains('reports.view')`)
- Docs: `docs/api.md` (sección Reports + 40), `docs/database.md` (matriz 40 + fila `reports.view`), `docs/autenticacion.md` (40), `docs/architecture.md` (dominio Payments/Reports, `reports.*`, `ReportPolicy`, 40, PSR-4 166)

### Pruebas

- **43 pruebas nuevas** en `tests/Feature/Reports/` (173 aserciones):
  - `IncomeReportTest` (11): totales y desgloses, exclusiones fuera de rango, default mes actual, filtro por método, scope de sucursal, branch ajeno → 403, rango invertido/incompleto → 422, método inválido → 422, entrenador 403, auditor 200.
  - `DashboardReportTest` (8): KPIs + serie + distribución, scope, branch ajeno → 403, entrenador/recepcionista 403, auditor 200, sin auth 401, fecha inválida → 422.
  - `AttendanceRangeReportTest` (8): totales y desgloses, filtro de rango, default 7 días, scope, branch ajeno → 403, rango invertido → 422, entrenador 403, auditor 200.
  - `ExpiringMembershipsReportTest` (8): por vencer en ventana, expiradas, ventana personalizada, `dias` fuera de 1–365 → 422, scope, branch ajeno → 403, entrenador 403, auditor 200.
  - `NewCustomersReportTest` (8): totales y desgloses, cliente creado al final del día anterior (timezone), default mes actual, scope, branch ajeno → 403, rango invertido → 422, entrenador 403, auditor 200.

### Resultado

- `php artisan test tests/Feature/Reports`: **43/43 (173 aserciones)**.
- `vendor/bin/pint --test`: passed.
- `composer dump-autoload --strict-psr`: OK (166/166 clases).
- Suite completa: 479 pasan, 1 falla **preexistente y no relacionada** (`AttendanceCheckInTest::test_sunday_exception_allows_cross_branch_only_on_sundays`: viaja a `2026-11-15` pero crea la membresía con `fecha_inicio = now()-10d` → la membresía aún no existe en esa fecha; falla desde 2026-11-22 por el paso del tiempo, sin relación con Reports).

### Pendiente

- Frontend de reportes (no incluido en esta tarea).
- Reparar la prueba preexistente de excepción domingo (viajar a una fecha relativa a la membresía) — pendiente de aprobación por tocar un módulo no relacionado.
