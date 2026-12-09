<?php

namespace App\Domains\Memberships\Services;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Domains\AccessControl\Services\BranchAccessService;
use App\Domains\Memberships\Exceptions\MembershipException;
use App\Domains\Memberships\Models\MembershipPlan;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;

class MembershipPlanService
{
    /**
     * Paginated plan list: global plans plus plans of the branches the
     * user can access. Defaults to active plans.
     *
     * @param  array{search?: string, tipo?: string, estado?: string, branch_id?: int, per_page?: int}  $filters
     */
    public function list(array $filters, User $user): LengthAwarePaginator
    {
        $estado = $filters['estado'] ?? MembershipPlan::ESTADO_ACTIVO;
        $perPage = (int) ($filters['per_page'] ?? 15);

        $query = MembershipPlan::query()
            ->with('branch:id,name,code')
            ->forBranches($this->accessibleBranchIds($user))
            ->where('estado', $estado)
            ->orderBy('nombre');

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $query->search($search);
        }

        if (! empty($filters['tipo'])) {
            $query->where('tipo_membresia', $filters['tipo']);
        }

        if (! empty($filters['branch_id'])) {
            $query->where('branch_id', (int) $filters['branch_id']);
        }

        return $query->paginate($perPage)->withQueryString();
    }

    public function find(int $id): ?MembershipPlan
    {
        return MembershipPlan::query()
            ->with(['branch:id,name,code', 'promotions:id,nombre,tipo_descuento,valor_descuento,fecha_inicio,fecha_fin,estado'])
            ->find($id);
    }

    /**
     * @param  array{branch_id?: ?int, nombre: string, descripcion?: ?string, tipo_membresia: string, dias_duracion?: ?int, total_sesiones?: ?int, precio: int|float|string, access_scope?: string, domingo_acceso?: bool, estado?: string}  $data
     *
     * @throws AccessControlException
     */
    public function create(array $data, User $user): MembershipPlan
    {
        Log::info('API: Crear plan de membresía', [
            'usuario' => $user->email,
            'nombre' => $data['nombre'] ?? null,
        ]);

        $branchId = $data['branch_id'] ?? null;

        if ($branchId === null) {
            // Global plans are only manageable by global-access roles.
            if (! $user->hasGlobalBranchAccess()) {
                throw new AccessControlException('Solo administradores globales pueden crear planes globales.', 403);
            }
        } else {
            app(BranchAccessService::class)->assertCanAccessBranch($user, (int) $branchId);
        }

        $data = $this->normalize($data);

        return MembershipPlan::create($data)->fresh();
    }

    /**
     * Plan edits are free: contracted memberships keep their own
     * snapshots, so later changes never affect existing contracts.
     *
     * @param  array{branch_id?: ?int, nombre?: string, descripcion?: ?string, tipo_membresia?: string, dias_duracion?: ?int, total_sesiones?: ?int, precio?: int|float|string, access_scope?: string, domingo_acceso?: bool}  $data
     *
     * @throws AccessControlException
     */
    public function update(MembershipPlan $plan, array $data, User $user): MembershipPlan
    {
        Log::info('API: Actualizar plan de membresía', [
            'usuario' => $user->email,
            'membership_plan_id' => $plan->id,
        ]);

        if (array_key_exists('branch_id', $data)) {
            $newBranchId = $data['branch_id'];

            if ($newBranchId === null) {
                if (! $user->hasGlobalBranchAccess()) {
                    throw new AccessControlException('Solo administradores globales pueden volver global un plan.', 403);
                }
            } else {
                app(BranchAccessService::class)->assertCanAccessBranch($user, (int) $newBranchId);
            }
        }

        $data = $this->normalize($data);

        $plan->fill($data)->save();

        return $plan->fresh();
    }

    /**
     * @throws MembershipException
     */
    public function changeStatus(MembershipPlan $plan, string $estado): MembershipPlan
    {
        Log::info('API: Cambiar estado de plan de membresía', [
            'membership_plan_id' => $plan->id,
            'estado' => $estado,
        ]);

        $plan->update(['estado' => $estado]);

        return $plan->fresh();
    }

    /**
     * Null out fields that do not belong to the membership type.
     * por_tiempo has no sessions; por_sesion and hibrido keep both
     * duration and sessions (the window is mandatory for por_sesion).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        $tipo = $data['tipo_membresia'] ?? null;

        if ($tipo === MembershipPlan::TIPO_POR_TIEMPO) {
            $data['total_sesiones'] = null;
        }

        if (array_key_exists('access_scope', $data) && $data['access_scope'] === null) {
            $data['access_scope'] = MembershipPlan::SCOPE_SINGLE_BRANCH;
        }

        return $data;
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
