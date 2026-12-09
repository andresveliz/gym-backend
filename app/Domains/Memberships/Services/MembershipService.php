<?php

namespace App\Domains\Memberships\Services;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Domains\AccessControl\Services\BranchAccessService;
use App\Domains\Customers\Models\Customer;
use App\Domains\Memberships\Exceptions\MembershipException;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Memberships\Models\MembershipPlan;
use App\Domains\Memberships\Models\Promotion;
use App\Domains\Payments\Exceptions\PaymentException;
use App\Domains\Payments\Services\PaymentService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MembershipService
{
    public const TIMEZONE = 'America/La_Paz';

    /**
     * Paginated membership list scoped to the branches the user can
     * access. No default estado filter: the list shows the full history.
     *
     * @param  array{search?: string, estado?: string, customer_id?: int, plan_id?: int, branch_id?: int, per_page?: int}  $filters
     */
    public function list(array $filters, User $user): LengthAwarePaginator
    {
        $perPage = (int) ($filters['per_page'] ?? 15);

        $query = Membership::query()
            ->with([
                'customer:id,codigo,nombres,apellidos,ci',
                'plan:id,nombre,tipo_membresia',
                'branch:id,name,code',
                'promotion:id,nombre,tipo_descuento,valor_descuento',
                'createdBy:id,name,email',
            ])
            ->forBranches($this->accessibleBranchIds($user))
            ->orderByDesc('id');

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $query->search($search);
        }

        if (! empty($filters['estado'])) {
            $query->estado($filters['estado']);
        }

        if (! empty($filters['customer_id'])) {
            $query->where('customer_id', (int) $filters['customer_id']);
        }

        if (! empty($filters['plan_id'])) {
            $query->where('membership_plan_id', (int) $filters['plan_id']);
        }

        if (! empty($filters['branch_id'])) {
            $query->where('branch_id', (int) $filters['branch_id']);
        }

        return $query->paginate($perPage)->withQueryString();
    }

    public function find(int $id): ?Membership
    {
        return Membership::query()
            ->with([
                'customer:id,codigo,nombres,apellidos,ci,celular',
                'plan:id,nombre,tipo_membresia,precio',
                'branch:id,name,code',
                'promotion:id,nombre,tipo_descuento,valor_descuento',
                'createdBy:id,name,email',
            ])
            ->find($id);
    }

    /**
     * Membership history of a customer (already authorized by the
     * controller through CustomerPolicy + memberships.view).
     *
     * @param  array{per_page?: int}  $filters
     */
    public function historyFor(Customer $customer, User $user, array $filters = []): LengthAwarePaginator
    {
        $perPage = (int) ($filters['per_page'] ?? 15);

        return Membership::query()
            ->with([
                'plan:id,nombre,tipo_membresia',
                'branch:id,name,code',
                'promotion:id,nombre,tipo_descuento,valor_descuento',
            ])
            ->where('customer_id', $customer->id)
            ->forBranches($this->accessibleBranchIds($user))
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Contracts a membership, freezing the plan conditions as snapshots
     * and recording its full payment in the same database transaction:
     * no membership can exist without a payment covering it 100%.
     *
     * @param  array{customer_id: int, membership_plan_id: int, branch_id: int, promotion_id?: ?int, fecha_inicio?: ?string, notas?: ?string, payment: array{metodo: string, referencia?: ?string, observaciones?: ?string}}  $data
     *
     * @throws MembershipException
     * @throws AccessControlException
     * @throws PaymentException
     */
    public function contract(array $data, User $user): Membership
    {
        Log::info('API: Contratar membresía', [
            'usuario' => $user->email,
            'customer_id' => $data['customer_id'] ?? null,
            'membership_plan_id' => $data['membership_plan_id'] ?? null,
        ]);

        return DB::transaction(function () use ($data, $user): Membership {
            $branchId = (int) $data['branch_id'];

            // Never trust branch_id from the frontend.
            app(BranchAccessService::class)->assertCanAccessBranch($user, $branchId);

            $plan = MembershipPlan::query()->find($data['membership_plan_id']);

            if (! $plan) {
                throw new MembershipException('Plan de membresía no encontrado.', 404);
            }

            if ($plan->estado !== MembershipPlan::ESTADO_ACTIVO) {
                throw new MembershipException('El plan está inactivo y no puede utilizarse en nuevas contrataciones.', 409);
            }

            if ($plan->branch_id !== null && (int) $plan->branch_id !== $branchId) {
                throw new MembershipException('El plan no está disponible en esta sucursal.', 409);
            }

            $today = $this->today();
            $promotion = null;
            $descuento = 0.0;
            $precioOriginal = (float) $plan->precio;

            if (! empty($data['promotion_id'])) {
                $promotion = Promotion::query()->find($data['promotion_id']);

                if (! $promotion) {
                    throw new MembershipException('Promoción no encontrada.', 404);
                }

                if (! $promotion->isAvailableOn($today)) {
                    throw new MembershipException('La promoción no está activa o está fuera de vigencia.', 409);
                }

                $descuento = app(PromotionService::class)->discountFor($promotion, $plan);
            }

            $precioFinal = round($precioOriginal - $descuento, 2);

            // Financial integrity: every membership must have an amount
            // to collect; zero-price contracts are rejected explicitly.
            if ($precioFinal <= 0) {
                throw new MembershipException('La membresía no puede contratar con importe cero; debe existir un importe a cobrar.', 422);
            }

            $fechaInicio = isset($data['fecha_inicio']) && $data['fecha_inicio'] !== ''
                ? CarbonImmutable::parse($data['fecha_inicio'])->startOfDay()
                : CarbonImmutable::parse($today);

            // fecha_fin = fecha_inicio + días cuando el plan tiene duración
            // (obligatoria vía API para por_tiempo/por_sesion/hibrido; null solo
            // en datos legacy creados fuera de la API).
            $fechaFin = $plan->dias_duracion !== null
                ? $fechaInicio->addDays((int) $plan->dias_duracion)
                : null;

            $estado = $fechaInicio->toDateString() <= $today
                ? Membership::ESTADO_ACTIVO
                : Membership::ESTADO_PENDIENTE;

            $membership = Membership::create([
                'customer_id' => (int) $data['customer_id'],
                'membership_plan_id' => $plan->id,
                'branch_id' => $branchId,
                'promotion_id' => $promotion?->id,
                'fecha_inicio' => $fechaInicio->toDateString(),
                'fecha_fin' => $fechaFin?->toDateString(),
                'tipo_membresia_snapshot' => $plan->tipo_membresia,
                'dias_duracion_snapshot' => $plan->dias_duracion,
                'total_sesiones_snapshot' => $plan->total_sesiones,
                'access_scope_snapshot' => $plan->access_scope,
                'domingo_acceso_snapshot' => $plan->domingo_acceso,
                'precio_original' => $precioOriginal,
                'cantidad_descuento' => $descuento,
                'precio_final' => $precioFinal,
                'estado' => $estado,
                'notas' => $data['notas'] ?? null,
                'created_by' => $user->id,
            ]);

            // Session plans open the ledger with the initial credit.
            if ($plan->total_sesiones !== null) {
                app(MembershipSessionService::class)->credit(
                    $membership,
                    (int) $plan->total_sesiones,
                    'Contratación inicial de sesiones',
                    $user->id,
                );
            }

            // Same transaction: a failed payment rolls back the whole contract.
            app(PaymentService::class)->registerForMembership($membership, $data['payment'], $user);

            return $membership->fresh($this->relations());
        });
    }

    /**
     * State machine: pendiente → activo|suspendido|cancelado;
     * activo → suspendido|cancelado; suspendido → activo|cancelado;
     * cancelado is terminal and expirado is derived (never settable).
     *
     * @throws MembershipException
     */
    public function changeStatus(Membership $membership, string $estado): Membership
    {
        Log::info('API: Cambiar estado de membresía', [
            'membership_id' => $membership->id,
            'estado' => $estado,
        ]);

        if ($estado === Membership::ESTADO_EXPIRADO) {
            throw new MembershipException("El estado 'expirado' es derivado de la fecha de vigencia y no puede asignarse manualmente.", 422);
        }

        $allowed = match ($membership->estado) {
            Membership::ESTADO_PENDIENTE => [
                Membership::ESTADO_ACTIVO,
                Membership::ESTADO_SUSPENDIDO,
                Membership::ESTADO_CANCELADO,
            ],
            Membership::ESTADO_ACTIVO => [
                Membership::ESTADO_SUSPENDIDO,
                Membership::ESTADO_CANCELADO,
            ],
            Membership::ESTADO_SUSPENDIDO => [
                Membership::ESTADO_ACTIVO,
                Membership::ESTADO_CANCELADO,
            ],
            default => [],
        };

        if (! in_array($estado, $allowed, true)) {
            throw new MembershipException(
                "Transición no permitida de '{$membership->estado}' a '{$estado}'.",
                409,
            );
        }

        $today = $this->today();

        if ($estado === Membership::ESTADO_ACTIVO
            && $membership->fecha_fin
            && $membership->fecha_fin->toDateString() < $today
        ) {
            throw new MembershipException('La membresía está vencida y no puede reactivarse.', 409);
        }

        $membership->update(['estado' => $estado]);

        return $membership->fresh($this->relations());
    }

    /**
     * @return list<string>
     */
    private function relations(): array
    {
        return [
            'customer:id,codigo,nombres,apellidos,ci,celular',
            'plan:id,nombre,tipo_membresia,precio',
            'branch:id,name,code',
            'promotion:id,nombre,tipo_descuento,valor_descuento',
            'createdBy:id,name,email',
        ];
    }

    public function today(): string
    {
        return now(self::TIMEZONE)->toDateString();
    }

    /**
     * Null means no restriction (global access roles).
     *
     * @return list<int>|null
     */
    private function accessibleBranchIds(User $user): ?array
    {
        if ($user->hasGlobalBranchAccess()) {
            return null;
        }

        return $user->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->all();
    }
}
