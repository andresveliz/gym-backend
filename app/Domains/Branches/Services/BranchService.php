<?php

namespace App\Domains\Branches\Services;

use App\Domains\Branches\Exceptions\BranchException;
use App\Domains\Branches\Models\Branch;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;

class BranchService
{
    /**
     * Paginated branch list scoped to the actor's access. Defaults to active
     * branches; users without global access only receive their own ones.
     *
     * @param  array{search?: string, status?: string, per_page?: int}  $filters
     */
    public function list(array $filters, User $actor): LengthAwarePaginator
    {
        $status = $filters['status'] ?? 'active';
        $perPage = (int) ($filters['per_page'] ?? 15);

        $query = Branch::query()
            ->where('status', $status)
            ->orderBy('name');

        if (! $actor->hasGlobalBranchAccess()) {
            $query->whereIn('branches.id', $actor->branches()->pluck('branches.id'));
        }

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * @param  array{name: string, code: string, address?: ?string, phone?: ?string, status?: string}  $data
     */
    public function create(array $data): Branch
    {
        Log::info('API: Crear sucursal', ['code' => $data['code'], 'name' => $data['name']]);

        return Branch::create($data)->fresh();
    }

    /**
     * @param  array{name: string, code: string, address?: ?string, phone?: ?string, status?: string}  $data
     */
    public function update(Branch $branch, array $data): Branch
    {
        Log::info('API: Actualizar sucursal', ['branch_id' => $branch->id, 'code' => $data['code']]);

        $branch->fill($data)->save();

        return $branch->fresh();
    }

    /**
     * @throws BranchException
     */
    public function changeStatus(Branch $branch, string $status): Branch
    {
        Log::info('API: Cambiar estado de sucursal', [
            'branch_id' => $branch->id,
            'status' => $status,
        ]);

        $branch->update(['status' => $status]);

        return $branch->fresh();
    }

    /**
     * A branch with assigned users cannot be deleted: branch_user cascades
     * on delete and would silently detach every user.
     *
     * @throws BranchException
     */
    public function delete(Branch $branch): void
    {
        if ($branch->users()->exists()) {
            throw new BranchException(
                'No se puede eliminar la sucursal: tiene usuarios asignados.',
                409,
            );
        }

        Log::info('API: Eliminar sucursal', ['branch_id' => $branch->id]);

        $branch->delete();
    }
}
