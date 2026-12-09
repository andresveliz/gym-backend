<?php

namespace App\Domains\Customers\Services;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Domains\AccessControl\Services\BranchAccessService;
use App\Domains\Customers\Exceptions\CustomersException;
use App\Domains\Customers\Models\Customer;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class CustomerService
{
    /** Reserved non-numeric CI of the shared guest placeholder. */
    public const GUEST_CI = 'invitado';

    /**
     * Paginated customer list scoped to the branches the user can access.
     * Defaults to active customers.
     *
     * @param  array{search?: string, status?: string, per_page?: int}  $filters
     */
    public function list(array $filters, User $user): LengthAwarePaginator
    {
        $status = $filters['status'] ?? Customer::STATUS_ACTIVE;
        $perPage = (int) ($filters['per_page'] ?? 15);

        $query = Customer::query()
            ->with('registrationBranch:id,name,code')
            ->forBranches($this->accessibleBranchIds($user))
            ->where('estado', $status)
            ->orderByDesc('id');

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $query->search($search);
        }

        return $query->paginate($perPage)->withQueryString();
    }

    public function find(int $id): ?Customer
    {
        return Customer::query()
            ->with('registrationBranch:id,name,code')
            ->find($id);
    }

    /**
     * @param  array{registro_branch_id: int, nombres: string, apellidos: string, ci: string, celular: string, fecha_nacimiento?: ?string, genero?: ?string, notas?: ?string, estado?: string}  $data
     *
     * @throws CustomersException
     * @throws AccessControlException
     */
    public function create(array $data, User $user): Customer
    {
        Log::info('API: Crear cliente', [
            'usuario' => $user->email,
            'registro_branch_id' => $data['registro_branch_id'] ?? null,
        ]);

        return DB::transaction(function () use ($data, $user): Customer {
            // Never trust registro_branch_id from the frontend.
            app(BranchAccessService::class)->assertCanAccessBranch(
                $user,
                (int) $data['registro_branch_id'],
            );

            // The CI is the customer identifier: codigo is a copy of it.
            $data['codigo'] = (string) $data['ci'];
            $data['estado'] = $data['estado'] ?? Customer::STATUS_ACTIVE;

            try {
                return Customer::create($data)->fresh(['registrationBranch:id,name,code']);
            } catch (QueryException $e) {
                if ($this->isCiUniqueViolation($e)) {
                    throw new CustomersException('El CI ya está registrado.', 422);
                }

                throw $e;
            }
        });
    }

    /**
     * @param  array{nombres?: string, apellidos?: string, ci?: string, celular?: string, fecha_nacimiento?: ?string, genero?: ?string, notas?: ?string, registro_branch_id?: int}  $data
     *
     * @throws CustomersException
     * @throws AccessControlException
     */
    public function update(Customer $customer, array $data, User $user): Customer
    {
        Log::info('API: Actualizar cliente', [
            'usuario' => $user->email,
            'customer_id' => $customer->id,
        ]);

        return DB::transaction(function () use ($customer, $data, $user): Customer {
            if (array_key_exists('registro_branch_id', $data) && $data['registro_branch_id'] !== null) {
                app(BranchAccessService::class)->assertCanAccessBranch(
                    $user,
                    (int) $data['registro_branch_id'],
                );
            }

            // codigo and estado are immutable through this endpoint,
            // but codigo follows ci when the CI is updated.
            unset($data['codigo'], $data['estado']);

            if (array_key_exists('ci', $data)) {
                $data['codigo'] = (string) $data['ci'];
            }

            try {
                $customer->fill($data)->save();
            } catch (QueryException $e) {
                if ($this->isCiUniqueViolation($e)) {
                    throw new CustomersException('El CI ya está registrado.', 422);
                }

                throw $e;
            }

            return $customer->fresh(['registrationBranch:id,name,code']);
        });
    }

    /**
     * @throws CustomersException
     */
    public function changeStatus(Customer $customer, string $status): Customer
    {
        Log::info('API: Cambiar estado de cliente', [
            'customer_id' => $customer->id,
            'estado' => $status,
        ]);

        $customer->update(['estado' => $status]);

        return $customer->fresh(['registrationBranch:id,name,code']);
    }

    public function delete(Customer $customer): void
    {
        Log::info('API: Eliminar cliente', ['customer_id' => $customer->id]);

        $customer->delete();
    }

    /**
     * Stores the photo on the public disk (customers/) and keeps only the
     * relative path in the database. The previous file is removed after
     * the database update succeeds; if the update fails the new file is
     * discarded to avoid orphans.
     *
     * @throws CustomersException
     */
    public function uploadPhoto(Customer $customer, UploadedFile $file): Customer
    {
        Log::info('API: Subir fotografía de cliente', [
            'customer_id' => $customer->id,
            'nombre' => $file->getClientOriginalName(),
        ]);

        $path = $file->store('customers', 'public');
        $previous = $customer->fotografia;

        try {
            $customer->update(['fotografia' => $path]);
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($path);

            throw $e;
        }

        if ($previous) {
            Storage::disk('public')->delete($previous);
        }

        return $customer->fresh(['registrationBranch:id,name,code']);
    }

    /**
     * @throws CustomersException
     */
    public function deletePhoto(Customer $customer): void
    {
        $path = $customer->fotografia;

        if (! $path) {
            throw new CustomersException('El cliente no tiene fotografía.', 404);
        }

        Log::info('API: Eliminar fotografía de cliente', [
            'customer_id' => $customer->id,
        ]);

        $customer->update(['fotografia' => null]);

        Storage::disk('public')->delete($path);
    }

    /**
     * Exact lookup by code (kept for the customer lookup endpoint).
     */
    public function findByCode(string $code): ?Customer
    {
        return Customer::query()
            ->where('codigo', $code)
            ->first();
    }

    /**
     * Exact lookup by CI (used to register attendance).
     */
    public function findByCi(string $ci): ?Customer
    {
        return Customer::query()
            ->where('ci', $ci)
            ->first();
    }

    /**
     * Shared placeholder customer that absorbs every casual guest
     * session ("Cliente Sesión"). Created once on first use at the
     * branch that needed it; restored if it was later soft-deleted.
     */
    public function findOrCreateGuest(int $branchId): Customer
    {
        $customer = Customer::withTrashed()
            ->where('ci', self::GUEST_CI)
            ->first();

        if ($customer) {
            if ($customer->trashed()) {
                $customer->restore();
            }

            return $customer;
        }

        Log::info('API: Crear cliente placeholder de sesión', [
            'branch_id' => $branchId,
        ]);

        return Customer::create([
            'registro_branch_id' => $branchId,
            'codigo' => self::GUEST_CI,
            'nombres' => 'Cliente',
            'apellidos' => 'Sesión',
            'ci' => self::GUEST_CI,
            'celular' => '00000000',
            'estado' => Customer::STATUS_ACTIVE,
        ]);
    }

    /**
     * Registration branch ids the user may operate on. Null means no
     * restriction (super-admin / admin-general global access).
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

    private function isCiUniqueViolation(QueryException $e): bool
    {
        $message = $e->getMessage();

        // MariaDB: duplicate key customers_ci_unique (errno 1062).
        // SQLite: UNIQUE constraint failed: customers.ci.
        return ($e->errorInfo[1] ?? null) === 1062
            || str_contains($message, 'customers_ci_unique')
            || str_contains($message, 'customers.ci');
    }
}
