<?php

namespace App\Domains\Memberships\Services;

use App\Domains\Memberships\Exceptions\MembershipException;
use App\Domains\Memberships\Models\MembershipPlan;
use App\Domains\Memberships\Models\Promotion;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PromotionService
{
    /**
     * Paginated promotion list. Defaults to active promotions.
     *
     * @param  array{search?: string, estado?: string, en_vigencia?: bool, per_page?: int}  $filters
     */
    public function list(array $filters): LengthAwarePaginator
    {
        $estado = $filters['estado'] ?? Promotion::ESTADO_ACTIVO;
        $perPage = (int) ($filters['per_page'] ?? 15);

        $query = Promotion::query()
            ->where('estado', $estado)
            ->orderByDesc('fecha_inicio');

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $query->search($search);
        }

        if (! empty($filters['en_vigencia'])) {
            $query->inEffect(now('America/La_Paz')->toDateString());
        }

        return $query->paginate($perPage)->withQueryString();
    }

    public function find(int $id): ?Promotion
    {
        return Promotion::query()
            ->with('plans:id,nombre,tipo_membresia,precio')
            ->find($id);
    }

    /**
     * @param  array{nombre: string, descripcion?: ?string, tipo_descuento: string, valor_descuento: int|float|string, fecha_inicio: string, fecha_fin: string, estado?: string, plan_ids: list<int>}  $data
     */
    public function create(array $data): Promotion
    {
        Log::info('API: Crear promoción', ['nombre' => $data['nombre'] ?? null]);

        $planIds = $data['plan_ids'];
        unset($data['plan_ids']);

        return DB::transaction(function () use ($data, $planIds): Promotion {
            $promotion = Promotion::create($data);
            $promotion->plans()->sync($planIds);

            return $promotion->fresh('plans:id,nombre,tipo_membresia,precio');
        });
    }

    /**
     * @param  array{nombre?: string, descripcion?: ?string, tipo_descuento?: string, valor_descuento?: int|float|string, fecha_inicio?: string, fecha_fin?: string, plan_ids?: list<int>}  $data
     */
    public function update(Promotion $promotion, array $data): Promotion
    {
        Log::info('API: Actualizar promoción', ['promotion_id' => $promotion->id]);

        $planIds = $data['plan_ids'] ?? null;
        unset($data['plan_ids']);

        return DB::transaction(function () use ($promotion, $data, $planIds): Promotion {
            $promotion->fill($data)->save();

            if ($planIds !== null) {
                $promotion->plans()->sync($planIds);
            }

            return $promotion->fresh('plans:id,nombre,tipo_membresia,precio');
        });
    }

    /**
     * @throws MembershipException
     */
    public function changeStatus(Promotion $promotion, string $estado): Promotion
    {
        Log::info('API: Cambiar estado de promoción', [
            'promotion_id' => $promotion->id,
            'estado' => $estado,
        ]);

        $promotion->update(['estado' => $estado]);

        return $promotion->fresh();
    }

    /**
     * Discount for the given plan price. A discount that leaves the
     * final price at zero is rejected: every membership must bill an
     * amount greater than zero.
     *
     * @throws MembershipException
     */
    public function discountFor(Promotion $promotion, MembershipPlan $plan): float
    {
        if (! $promotion->plans()->whereKey($plan->id)->exists()) {
            throw new MembershipException('La promoción no aplica a este plan.', 422);
        }

        $precio = (float) $plan->precio;

        $descuento = $promotion->tipo_descuento === Promotion::TIPO_PORCENTAJE
            ? round($precio * ((float) $promotion->valor_descuento) / 100, 2)
            : (float) $promotion->valor_descuento;

        if ($descuento > $precio) {
            throw new MembershipException('El descuento supera el precio del plan.', 422);
        }

        if ($descuento >= $precio) {
            throw new MembershipException('La promoción deja el precio de la membresía en cero; debe existir un importe a cobrar.', 422);
        }

        return $descuento;
    }
}
