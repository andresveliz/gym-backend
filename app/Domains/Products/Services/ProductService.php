<?php

namespace App\Domains\Products\Services;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Domains\AccessControl\Services\BranchAccessService;
use App\Domains\Products\Exceptions\ProductsException;
use App\Domains\Products\Models\Product;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

class ProductService
{
    /**
     * Paginated product list scoped to the branches the user can
     * access. Defaults to active products.
     *
     * @param  array{search?: string, estado?: string, branch_id?: int, vencimiento?: string, per_page?: int}  $filters
     */
    public function list(array $filters, User $user): LengthAwarePaginator
    {
        $estado = $filters['estado'] ?? Product::ESTADO_ACTIVO;
        $perPage = (int) ($filters['per_page'] ?? 15);

        $query = Product::query()
            ->with('branch:id,name,code')
            ->forBranches($this->accessibleBranchIds($user))
            ->where('estado', $estado)
            ->orderBy('nombre');

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $query->search($search);
        }

        if (! empty($filters['branch_id'])) {
            $query->where('branch_id', (int) $filters['branch_id']);
        }

        // Informational expiration filter; never blocks anything.
        if (($filters['vencimiento'] ?? null) === 'por_vencer') {
            $query->porVencer();
        } elseif (($filters['vencimiento'] ?? null) === 'vencido') {
            $query->vencidos();
        }

        return $query->paginate($perPage)->withQueryString();
    }

    public function find(int $id): ?Product
    {
        return Product::query()
            ->with('branch:id,name,code')
            ->find($id);
    }

    /**
     * @param  array{branch_id: int|string, nombre: string, descripcion?: ?string, codigo?: ?string, precio: int|float|string, stock?: int, fecha_vencimiento?: ?string}  $data
     *
     * @throws AccessControlException
     * @throws ProductsException
     */
    public function create(array $data, User $user): Product
    {
        Log::info('API: Crear producto', [
            'usuario' => $user->email,
            'nombre' => $data['nombre'] ?? null,
            'branch_id' => $data['branch_id'] ?? null,
        ]);

        $branchId = (int) $data['branch_id'];

        // Never trust branch_id from the frontend.
        app(BranchAccessService::class)->assertCanAccessBranch($user, $branchId);

        $this->assertCodigoAvailable($branchId, (string) ($data['codigo'] ?? ''), null);

        try {
            return Product::create([
                'branch_id' => $branchId,
                'nombre' => $data['nombre'],
                'descripcion' => $data['descripcion'] ?? null,
                'codigo' => $this->normalizeCodigo($data),
                'precio' => $data['precio'],
                'stock' => (int) ($data['stock'] ?? 0),
                'fecha_vencimiento' => $data['fecha_vencimiento'] ?? null,
                'estado' => Product::ESTADO_ACTIVO,
            ])->fresh();
        } catch (QueryException $e) {
            if ($this->isCodigoUniqueViolation($e)) {
                throw new ProductsException('Ya existe un producto con ese código en esta sucursal.', 422);
            }

            throw $e;
        }
    }

    /**
     * Product edits are free for price and stock (stock works as a
     * manual inventory correction); the branch never changes.
     *
     * @param  array{nombre?: string, descripcion?: ?string, codigo?: ?string, precio?: int|float|string, stock?: int, fecha_vencimiento?: ?string}  $data
     *
     * @throws ProductsException
     */
    public function update(Product $product, array $data, User $user): Product
    {
        Log::info('API: Actualizar producto', [
            'usuario' => $user->email,
            'product_id' => $product->id,
        ]);

        if (array_key_exists('codigo', $data)) {
            $this->assertCodigoAvailable(
                (int) $product->branch_id,
                (string) ($data['codigo'] ?? ''),
                $product->id,
            );
        }

        $payload = array_intersect_key($data, array_flip([
            'nombre', 'descripcion', 'codigo', 'precio', 'stock', 'fecha_vencimiento',
        ]));

        if (array_key_exists('codigo', $payload)) {
            $payload['codigo'] = $this->normalizeCodigo($payload);
        }

        try {
            $product->fill($payload)->save();
        } catch (QueryException $e) {
            if ($this->isCodigoUniqueViolation($e)) {
                throw new ProductsException('Ya existe un producto con ese código en esta sucursal.', 422);
            }

            throw $e;
        }

        return $product->fresh();
    }

    /**
     * @throws ProductsException
     */
    public function changeStatus(Product $product, string $estado): Product
    {
        Log::info('API: Cambiar estado de producto', [
            'product_id' => $product->id,
            'estado' => $estado,
        ]);

        $product->update(['estado' => $estado]);

        return $product->fresh();
    }

    private function normalizeCodigo(array $data): ?string
    {
        $codigo = trim((string) ($data['codigo'] ?? ''));

        return $codigo === '' ? null : $codigo;
    }

    /**
     * @throws ProductsException
     */
    private function assertCodigoAvailable(int $branchId, string $codigo, ?int $exceptId): void
    {
        $codigo = trim($codigo);

        if ($codigo === '') {
            return;
        }

        $query = Product::query()
            ->where('branch_id', $branchId)
            ->where('codigo', $codigo);

        if ($exceptId !== null) {
            $query->where('id', '!=', $exceptId);
        }

        if ($query->exists()) {
            throw new ProductsException('Ya existe un producto con ese código en esta sucursal.', 422);
        }
    }

    private function isCodigoUniqueViolation(QueryException $e): bool
    {
        return ($e->errorInfo[0] ?? null) === '23000'
            || str_contains($e->getMessage(), 'UNIQUE constraint failed')
            || str_contains($e->getMessage(), 'Duplicate entry');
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
