# Changelog

## 15 — Reporte de cierre de caja por personal (2026-12-08)

### Objetivo

Reporte tipo cierre de caja que desglosa, **por cada personal registrado con movimientos en el período**, los cobros recibidos (total, por método y por origen) y las ventas realizadas (activas y anuladas por separado).

### Decisiones (consultadas y aprobadas)

- **Alcance monetario**: el backend **no tiene módulo de turnos/reloj checador**, por lo que el cierre es solo con datos existentes: `payments.recibido_por` (quién cobró) y `sales.vendido_por` (quién vendió).
- **Cobros + ventas**: ambas secciones en la respuesta; se reportan **por separado** (no se suman entre sí para evitar doble conteo: un mismo movimiento genera una fila de pago y una de venta).
- **Solo personal con movimientos**: la unión de quienes cobraron o vendieron en el rango; sin movimientos → lista vacía.
- **Rango default hoy/hoy** (cierre del turno del día) con `fecha_inicio`+`fecha_fin` opcionales, más filtros `branch_id` y `user_id` (cerrar a una sola persona).
- **Sin permisos nuevos**: usa `reports.view` → **48 permisos intactos**; sin migraciones.
- **Consistencia con `incomes`**: los pagos de ventas anuladas se **excluyen** de los cobros; la venta anulada sí aparece en `ventas.cantidad_anuladas` de quien la vendió.
- **Orden**: `por_personal` ordenado por nombre asc (determinista); usuarios hidratados con `userIndex()` (mismo patrón que `branchIndex()`).
- **Alcance**: solo backend (el frontend `gym-frontend` queda como pendiente).

### Cambio

- **`ReportService::staffCashClose()`**: `resolveRange` (default hoy/hoy), `assertBranchAccess`, scope de sucursales accesibles; una lectura de `payments` (excluye ventas anuladas con `whereDoesntHave`) y una de `sales`, agrupación en PHP (patrón `incomes`, DB-agnóstico); origen de cada pago: `sale_id` → `venta`, `attendance_id` → `invitado`, si no → `membresia`; helpers nuevos `emptyStaffBucket()`, `paymentOrigin()` y `userIndex()`.
- **`StaffCashCloseReportRequest`** (nueva): `fecha_inicio`/`fecha_fin` (`nullable|date` + `required_with` mutuo + `after_or_equal`), `branch_id` (`exists`), `user_id` (`exists:users,id`); `authorize` = `viewAny Report`.
- **`ReportController::staffCashClose()`**: Log `API: Reporte de cierre de caja por personal` + try-catch + `error()` (patrón idéntico a los demás reportes).
- **Ruta** `GET /reports/staff-cash-close` junto a los demás reportes.

### Forma de respuesta

```json
{
  "fecha_inicio": "2026-12-08",
  "fecha_fin": "2026-12-08",
  "resumen": {
    "total_pagos": 3, "total_cobros": 400,
    "cantidad_ventas_activas": 1, "total_ventas_activas": 250,
    "cantidad_ventas_anuladas": 1, "total_ventas_anuladas": 80
  },
  "por_personal": [
    {
      "user_id": 1, "name": "…", "email": "…",
      "cobros": {
        "cantidad": 2, "total": 350,
        "por_metodo": [{"metodo": "efectivo", "cantidad": 1, "total": 100}],
        "por_origen": [{"origen": "membresia", "cantidad": 1, "total": 100}]
      },
      "ventas": {"cantidad": 1, "total": 250, "cantidad_anuladas": 1, "total_anuladas": 80}
    }
  ]
}
```

### Archivos modificados

- `app/Domains/Reports/{Requests/StaffCashCloseReportRequest.php (nueva), Services/ReportService.php, Controllers/ReportController.php}`
- `routes/v1.php`
- Tests: `tests/Feature/Reports/StaffCashCloseReportTest.php` (nuevo, 13)
- Docs: `docs/api.md`, `docs/architecture.md`

### Pruebas

- `tests/Feature/Reports/StaffCashCloseReportTest`: 13 — agrupación por personal (cobros con `por_metodo`/`por_origen`, ventas activas y anuladas, orden por nombre), exclusión de pagos de ventas anuladas, default hoy (excluye ayer), rango personalizado, filtro `user_id`, lista vacía sin movimientos, scope por sucursal, 403 branch ajena, 422 rango invertido/incompleto/`user_id` inexistente, 403 entrenador, 200 auditor.
- Suite completa: **577 tests** (1 falla preexistente no relacionada: `AttendanceCheckInTest::test_sunday_exception_allows_cross_branch_only_on_sundays`, fecha fija `2026-11-15`).
- `vendor/bin/pint --test` → passed; `composer dump-autoload --strict-psr` → exit 0 (204/204).

### Comportamiento y riesgos conocidos

- Cobros y ventas son secciones separadas: sumarlas **duplicaría** el mismo movimiento (una venta genera un pago y una fila de venta); consumir `resumen.total_cobros` para efectivo esperado y `resumen.total_ventas_activas` para ventas.
- El pago de una venta anulada no cuenta como cobro, pero la venta sí cuenta como anulada: útil para cuadrar el efectivo (el pago se reversó).
- Los usuarios sin movimientos en el rango no aparecen (decisión aprobada); `user_id` de alguien sin movimientos devuelve lista vacía con resumen en cero.
- No hay desglose por día ni por sucursal dentro de cada persona (rango multiday agrega todo junto); el scope de sucursal sí aplica al conjunto.

### Pendiente

- Frontend `gym-frontend`: pantalla del reporte `staff-cash-close` (filtros de fecha, sucursal y persona).
