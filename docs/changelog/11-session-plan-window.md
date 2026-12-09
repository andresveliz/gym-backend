# Changelog

## 11 — Ventana de fechas obligatoria en planes por sesión (2026-12-06)

### Objetivo

Los planes `por_sesion` no tenían rango de fechas: sus sesiones duraban para siempre hasta agotarse. Ahora es posible —y obligatorio— contratar "15 sesiones en 30 días": al vencer la ventana, las sesiones restantes se pierden.

### Decisiones (consultadas y aprobadas)

- **Obligatorio**: todo plan `por_sesion` debe indicar `dias_duracion` al crear/editar (422 si falta). Sin planes de sesiones "sin vencimiento" nuevos.
- **Reutilizar `dias_duracion`**: la columna ya existía y todo el resto de la cadena (`contract`, `canUse`, selección en check-in, reportes) trata `fecha_fin` de forma genérica — es el mismo mecanismo que usa `hibrido`. Sin migración.
- **Sesiones se pierden al vencer**: comportamiento ya existente (`MembershipAccessService::canUse` bloquea el uso cuando `fecha_fin < hoy`; sin cron, el estado `expirado` sigue siendo derivado).
- **Consecuencia conocida**: `por_sesion` queda funcionalmente idéntico a `hibrido` (duración + sesiones, ambos consumen). Se mantienen los dos tipos como sinónimos etiquetados distinto; deprecar `hibrido` queda para otra tarea.
- **Datos legacy**: la columna sigue siendo `nullable` y `contract()` conserva la rama `dias_duracion = null` para datos creados fuera de la API. La BD de desarrollo no tiene planes `por_sesion` → sin migración de datos.
- **Alcance**: solo backend (el frontend `gym-frontend` oculta el campo de duración para `por_sesion` en `PlanFormDialog`/`usesDuration` — pendiente aparte).

### Cambio

- **`StoreMembershipPlanRequest` / `UpdateMembershipPlanRequest`**: `dias_duracion` ahora incluye `required_if:tipo_membresia,por_sesion` (junto a los ya existentes para `por_tiempo`/`hibrido`).
- **`MembershipPlanService::normalize()`**: eliminada la rama que anulaba `dias_duracion` para `por_sesion`; ahora solo `por_tiempo` anula `total_sesiones`. `por_sesion` e `hibrido` conservan ambos campos.
- **`MembershipService::contract()`**: solo actualización de comentario (el cálculo `fecha_fin = fecha_inicio + días` cuando `dias_duracion !== null` no cambia).

### Archivos modificados

- `app/Domains/Memberships/Requests/{Store,Update}MembershipPlanRequest.php`
- `app/Domains/Memberships/Services/MembershipPlanService.php`
- `app/Domains/Memberships/Services/MembershipService.php` (comentario)
- `tests/Feature/Memberships/MembershipPlanCrudTest.php` (2 tests)
- `tests/Feature/Memberships/MembershipContractTest.php` (+1 test)
- Docs: `docs/api.md` (fila `POST /membership-plans`), `docs/database.md` (`dias_duracion` + normalización), `docs/architecture.md` (`membership_plans`)

### Pruebas

- **Actualizadas** (fijaban la regla vieja):
  - `test_por_sesion_plan_requires_session_count`: envía `dias_duracion=30` y afirma que **se conserva** (antes afirmaba `null`).
  - `test_por_sesion_normalizes_duration_to_null` → `test_por_sesion_keeps_duration`: envía 30, espera 30 en BD (antes esperaba null).
- **Nuevas** (2):
  - `test_por_sesion_plan_requires_duration`: crear sin `dias_duracion` → 422 con error en `dias_duracion`.
  - `test_session_plan_with_duration_computes_end_date_and_credit`: plan `por_sesion` con `dias_duracion=30`, `total_sesiones=15` → `fecha_fin = inicio+30`, crédito 15 en el ledger, snapshots de ambos campos.
- **Conservados sin cambios**: `test_contract_without_duration_leaves_end_date_null` (factory bypassa validación; documenta datos legacy) y los tests de Attendance/Reports con `fecha_fin` null (usan `MembershipFactory`).

### Resultado

- `php artisan test tests/Feature/Memberships`: **127/127** (308 aserciones).
- Suite completa, Pint y `--strict-psr`: verificados en la ejecución.

### Pendiente

- Frontend `gym-frontend`: mostrar el campo `dias_duracion` para `por_sesion` (`plan-utils.ts:usesDuration` y `PlanFormDialog.vue:showDuration/buildPayload`) — sin esto el formulario no permite enviar la duración.
- Posible deprecación de `hibrido` (ahora sinónimo de `por_sesion`).
