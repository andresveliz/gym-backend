# Changelog

## 09 — Módulo de pagos (2026-11-14) [F05.0]

### Objetivo

Toda membresía debe pagarse al 100% al momento de contratar: sin pagos parciales, pendientes, sin pago, importes inválidos, segundas contrataciones de pago para la misma membresía ni excepciones silenciosas.

### Decisiones (consultadas y aprobadas)

- **Importe cero rechazado**: planes con `precio ≤ 0` → 422 al crear/editar (`min:0.01`); promoción que deja `precio_final = 0` → 422 en `discountFor`; contratación con `precio_final ≤ 0` → 422 (defensa para planes legacy en cero).
- **Catálogo de métodos**: solo `efectivo` y `transferencia` (etiquetas validadas en backend, sin integraciones ni datos de tarjeta). `referencia` y `observaciones` opcionales.
- **Sin `payments.view-all`**: los roles globales ya ven todas las sucursales (`hasGlobalBranchAccess`) y el resto queda scopeado — misma regla que el resto de módulos.
- **Sin idempotency_key en la contratación**: no existía mecanismo previo en membresías; la protección financiera real es `UNIQUE(membership_id)` + transacción única (la membresía y su pago nacen y mueren juntos; un reintento crea una membresía nueva con su propio pago, que es una contratación legítima distinta).

### Cambio

- **Nuevo dominio `app/Domains/Payments`**: `Models/Payment` (sin soft deletes), `Services/PaymentService`, `Controllers/PaymentController`, `Requests/IndexPaymentRequest`, `Resources/PaymentResource`, `Policies/PaymentPolicy`, `Exceptions/PaymentException`.
- **Migración `payments`**: `membership_id` **unique** (un pago por membresía garantizado por la BD), `importe decimal(10,2)`, `metodo_pago`, `referencia`, `observaciones`, `fecha_pago`, `recibido_por` (FK restrict), índices en `branch_id`/`fecha_pago`/`metodo_pago`/`recibido_por`. Sin edición/borrado: registro financiero inmutable.
- **Integración en la contratación**: `StoreMembershipRequest` exige `payment: {metodo ∈ catálogo, referencia?, observaciones?}` con `payment.importe` **prohibited** (monto solo backend) y autoriza `memberships.create` **+** `payments.create`; `MembershipService::contract()` calcula `precio_final`, rechaza ≤ 0 con 422, y llama `app(PaymentService::class)->registerForMembership()` **dentro de la misma `DB::transaction`** (rollback total ante fallo de pago, incluido el crédito de sesiones).
- **Consulta**: `GET /payments` (filtros `customer_id`, `membership_id`, `branch_id`, `metodo_pago`, rango de fechas, paginación), `GET /payments/{id}`, `GET /memberships/{id}/payments`, `GET /customers/{customerId}/payments` — todos scopeados por sucursales accesibles con anti-IDOR vía policies.
- **Permisos (37 → 39)**: `payments.view` (super, admin-general, admin-sucursal, recepcionista, auditor) y `payments.create` (super, admin-general, admin-sucursal, recepcionista — mismos que `memberships.create`).
- **Reglas de precio cero**: `StoreMembershipPlanRequest`/`UpdateMembershipPlanRequest` `min:0.01`; `PromotionService::discountFor` rechaza descuento ≥ precio.
- `Gate::policy(Payment::class, PaymentPolicy::class)` en `AppServiceProvider`; `Membership::payment()` HasOne; `MembershipController::error` también mapea `PaymentException`.

### Archivos nuevos

- `database/migrations/2026_11_14_000001_create_payments_table.php`
- `app/Domains/Payments/{Models/Payment, Services/PaymentService, Controllers/PaymentController, Requests/IndexPaymentRequest, Resources/PaymentResource, Policies/PaymentPolicy, Exceptions/PaymentException}.php`
- `database/factories/Domains/Payments/Models/PaymentFactory.php`
- `tests/Feature/Payments/{PaymentContractTest, PaymentQueryTest, PaymentPermissionTest, PaymentImmutabilityTest}.php`
- `docs/changelog/09-payments.md`

### Archivos modificados

- `app/Domains/Memberships/Requests/StoreMembershipRequest.php` (objeto `payment` + `payments.create`)
- `app/Domains/Memberships/Requests/{Store,Update}MembershipPlanRequest.php` (`precio min:0.01`)
- `app/Domains/Memberships/Services/MembershipService.php` (precio_final ≤ 0 → 422; registro de pago en transacción)
- `app/Domains/Memberships/Services/PromotionService.php` (descuento que deja precio en 0 → 422)
- `app/Domains/Memberships/Models/Membership.php` (relación `payment`)
- `app/Domains/Memberships/Controllers/MembershipController.php` (`PaymentException` en `error()`)
- `app/Providers/AppServiceProvider.php`, `routes/v1.php`
- `database/seeders/{PermissionSeeder,RolePermissionSeeder}.php`
- Tests actualizados (justificado): `MembershipContractTest::payload` (+`payment` por defecto), `RolePermissionTest` (37→39), `AuthMeTest` (37→39 + `payments.*`), `MembershipPlanCrudTest` (+2 pruebas de precio cero)
- Docs: `docs/api.md` (fila `POST /memberships` + sección Payments + 39), `docs/database.md` (tabla `payments`, matriz 39, `precio min:0.01`), `docs/autenticacion.md`, `docs/architecture.md`

### Pruebas

- **38 pruebas nuevas** en `tests/Feature/Payments/`:
  - `PaymentContractTest` (11): pago exacto = `precio_final`, pago con promoción, transferencia con referencia, pago/metodo/importe-cliente inválidos → 422 sin registros, plan en cero → 422, promoción 100% → 422, **rollback total con PaymentService mockeado** (0 membresías, 0 pagos, 0 movimientos), contrato sin `payments.create` → 403.
  - `PaymentQueryTest` (13): listado paginado, filtros (membresía, sucursal, método, fechas, cliente), detalle completo, 404s, pagos por membresía/cliente, auth.
  - `PaymentPermissionTest` (7): auditor/recepcionista ven; entrenador 403; sucursal ajena → 403 en detalle y en los endpoints por membresía/cliente (anti-IDOR).
  - `PaymentImmutabilityTest` (7): segundo pago vía servicio → 409, violación de unique en BD, `PUT`/`PATCH`/`DELETE`/`POST` → 405, importe inmutable ante cambios de precio de plan y de promoción.
- +2 en `MembershipPlanCrudTest`: `precio = 0` al crear y al editar → 422.

### Resultado

- `composer test`: **440/440 (1267 aserciones)** — +40 pruebas sobre la base de 400.
- `vendor/bin/pint --test`: passed.
- `composer dump-autoload --strict-psr`: OK.

### Pendiente

- Frontend del módulo de pagos (no incluido en esta tarea).
