<?php

namespace App\Domains\Products\Services;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Domains\AccessControl\Services\BranchAccessService;
use App\Domains\Branches\Models\Branch;
use App\Domains\Payments\Exceptions\PaymentException;
use App\Domains\Payments\Services\PaymentService;
use App\Domains\Products\Exceptions\ProductsException;
use App\Domains\Products\Models\Product;
use App\Domains\Products\Models\Sale;
use App\Domains\Products\Models\SaleItem;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SaleService
{
    public const TIMEZONE = 'America/La_Paz';

    /**
     * Paginated sale list scoped to the branches the user can access.
     *
     * @param  array{fecha_inicio?: string, fecha_fin?: string, branch_id?: int, vendido_por?: int, estado?: string, per_page?: int}  $filters
     */
    public function list(array $filters, User $user): LengthAwarePaginator
    {
        $query = Sale::query()
            ->with($this->relations())
            ->forBranches($this->accessibleBranchIds($user))
            ->orderByDesc('fecha_venta')
            ->orderByDesc('id');

        if (! empty($filters['fecha_inicio'])) {
            $query->whereDate('fecha_venta', '>=', $filters['fecha_inicio']);
        }

        if (! empty($filters['fecha_fin'])) {
            $query->whereDate('fecha_venta', '<=', $filters['fecha_fin']);
        }

        if (! empty($filters['branch_id'])) {
            $query->where('branch_id', (int) $filters['branch_id']);
        }

        if (! empty($filters['vendido_por'])) {
            $query->where('vendido_por', (int) $filters['vendido_por']);
        }

        if (! empty($filters['estado'])) {
            $query->where('estado', $filters['estado']);
        }

        return $query->paginate((int) ($filters['per_page'] ?? 15))->withQueryString();
    }

    public function find(int $id): ?Sale
    {
        return Sale::query()
            ->with($this->relations())
            ->find($id);
    }

    /**
     * Registers a multi-item sale: validates branch, products and
     * stock under row locks, creates the sale with price snapshots,
     * decrements stock and records the charge — all atomically. The
     * total is computed exclusively from product prices; clients
     * never send amounts. `user_id` selects who made the sale
     * (defaults to the authenticated user) and must have access to
     * the branch.
     *
     * @param  array{branch_id: int|string, idempotency_key: string, metodo: string, referencia?: ?string, user_id?: int|string, items: list<array{product_id: int|string, cantidad: int|string}>}  $data
     * @return array{sale: Sale, replay: bool}
     *
     * @throws ProductsException
     * @throws AccessControlException
     * @throws PaymentException
     */
    public function sell(array $data, User $user): array
    {
        $branchId = (int) $data['branch_id'];
        $idempotencyKey = (string) $data['idempotency_key'];
        $items = $data['items'];

        Log::info('API: Registrar venta de productos', [
            'usuario' => $user->email,
            'branch_id' => $branchId,
            'items' => count($items),
        ]);

        // Never trust branch_id from the frontend.
        app(BranchAccessService::class)
            ->assertCanAccessBranch($user, $branchId);

        $branch = Branch::query()->find($branchId);

        if (! $branch || $branch->status !== 'active') {
            throw new ProductsException('La sucursal no está activa para registrar ventas.', 409);
        }

        // Optional seller selected in the frontend: defaults to the
        // authenticated user and must share access to the branch.
        $sellerId = $user->id;

        if (! empty($data['user_id'])) {
            $seller = User::find((int) $data['user_id']);

            if (! $seller) {
                throw new AccessControlException('El usuario vendedor no existe.', 404);
            }

            app(BranchAccessService::class)
                ->assertCanAccessBranch($seller, $branchId);

            $sellerId = $seller->id;
        }

        // Idempotency fast path: same key → replay the original result.
        $existing = Sale::query()
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing) {
            return $this->replay($existing, $items, $branchId, $sellerId);
        }

        try {
            return DB::transaction(function () use ($items, $branchId, $idempotencyKey, $data, $user, $sellerId): array {
                $rows = $this->lockAndValidate($items, $branchId);

                $total = 0.0;
                foreach ($rows as $row) {
                    $total += $row['subtotal'];
                }

                $sale = Sale::create([
                    'branch_id' => $branchId,
                    'fecha_venta' => now(self::TIMEZONE),
                    'vendido_por' => $sellerId,
                    'total' => round($total, 2),
                    'estado' => Sale::ESTADO_ACTIVA,
                    'idempotency_key' => $idempotencyKey,
                ]);

                foreach ($rows as $row) {
                    SaleItem::create([
                        'sale_id' => $sale->id,
                        'product_id' => $row['product']->id,
                        'producto_nombre' => $row['product']->nombre,
                        'cantidad' => $row['cantidad'],
                        'precio_unitario' => $row['product']->precio,
                        'subtotal' => $row['subtotal'],
                    ]);

                    $row['product']->decrement('stock', $row['cantidad']);
                }

                // The charge is mandatory: a failure rolls the whole
                // sale and the stock decrements back.
                app(PaymentService::class)->registerForSale($sale, [
                    'metodo' => (string) $data['metodo'],
                    'referencia' => $data['referencia'] ?? null,
                ], $user);

                return [
                    'sale' => $sale->fresh($this->relations()),
                    'replay' => false,
                ];
            });
        } catch (QueryException $e) {
            // Concurrent request inserted the same idempotency_key:
            // this transaction was rolled back by the unique index.
            if ($this->isUniqueViolation($e)) {
                $existing = Sale::query()
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existing) {
                    return $this->replay($existing, $items, $branchId, $sellerId);
                }
            }

            throw $e;
        }
    }

    /**
     * Voiding a sale marks it anulada, restores the stock and keeps
     * every original row: sales and their payments are never deleted.
     *
     * @throws ProductsException
     */
    public function void(Sale $sale, string $motivo, User $user): Sale
    {
        Log::info('API: Anular venta', [
            'usuario' => $user->email,
            'sale_id' => $sale->id,
        ]);

        return DB::transaction(function () use ($sale, $motivo, $user): Sale {
            // Re-read under lock so a concurrent void loses the race.
            $locked = Sale::query()
                ->whereKey($sale->id)
                ->lockForUpdate()
                ->first();

            if (! $locked || $locked->estado !== Sale::ESTADO_ACTIVA) {
                throw new ProductsException('La venta ya fue anulada.', 409);
            }

            $items = SaleItem::query()->where('sale_id', $locked->id)->get();

            $products = Product::query()
                ->whereIn('id', $items->pluck('product_id')->sort()->values())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($items as $item) {
                $product = $products->get((int) $item->product_id);

                if ($product) {
                    $product->increment('stock', (int) $item->cantidad);
                }
            }

            $locked->update([
                'estado' => Sale::ESTADO_ANULADA,
                'motivo_anulacion' => $motivo,
                'anulada_por' => $user->id,
                'fecha_anulacion' => now(self::TIMEZONE),
            ]);

            return $locked->fresh($this->relations());
        });
    }

    /**
     * Locks the requested products in id order (consistent lock
     * ordering avoids deadlocks between concurrent sales) and
     * validates branch ownership, active state and stock.
     *
     * @param  list<array{product_id: int|string, cantidad: int|string}>  $items
     * @return list<array{product: Product, cantidad: int, subtotal: float}>
     *
     * @throws ProductsException
     */
    private function lockAndValidate(array $items, int $branchId): array
    {
        $productIds = array_map(fn (array $item) => (int) $item['product_id'], $items);
        sort($productIds);

        $products = Product::query()
            ->whereIn('id', $productIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $rows = [];

        foreach ($items as $item) {
            $productId = (int) $item['product_id'];
            $cantidad = (int) $item['cantidad'];
            $product = $products->get($productId);

            if (! $product || (int) $product->branch_id !== $branchId) {
                throw new ProductsException('Uno de los productos no está disponible en esta sucursal.', 409);
            }

            if ($product->estado !== Product::ESTADO_ACTIVO) {
                throw new ProductsException("El producto \"{$product->nombre}\" está inactivo y no puede venderse.", 409);
            }

            if ((int) $product->stock < $cantidad) {
                throw new ProductsException("Stock insuficiente para \"{$product->nombre}\".", 409);
            }

            $rows[] = [
                'product' => $product,
                'cantidad' => $cantidad,
                'subtotal' => round((float) $product->precio * $cantidad, 2),
            ];
        }

        return $rows;
    }

    /**
     * An idempotency key may only replay the operation it was issued
     * for: same branch, same seller and same cart, otherwise it is a
     * different operation and must not be silently reused.
     *
     * @param  list<array{product_id: int|string, cantidad: int|string}>  $items
     *
     * @throws ProductsException
     */
    private function replay(Sale $existing, array $items, int $branchId, int $sellerId): array
    {
        if (! $this->matchesIdempotency($existing, $items, $branchId, $sellerId)) {
            throw new ProductsException('La clave idempotente ya fue utilizada para otra operación.', 409);
        }

        Log::info('API: Replay idempotente de venta', [
            'sale_id' => $existing->id,
            'idempotency_key' => $existing->idempotency_key,
        ]);

        return [
            'sale' => $existing->fresh($this->relations()),
            'replay' => true,
        ];
    }

    /**
     * @param  list<array{product_id: int|string, cantidad: int|string}>  $items
     */
    private function matchesIdempotency(Sale $existing, array $items, int $branchId, int $sellerId): bool
    {
        if ((int) $existing->branch_id !== $branchId || (int) $existing->vendido_por !== $sellerId) {
            return false;
        }

        $requested = collect($items)
            ->mapWithKeys(fn (array $item) => [(int) $item['product_id'] => (int) $item['cantidad']])
            ->sortKeys();

        $recorded = $existing->items()
            ->get()
            ->mapWithKeys(fn (SaleItem $item) => [(int) $item->product_id => (int) $item->cantidad])
            ->sortKeys();

        return $requested->all() === $recorded->all();
    }

    /**
     * @return list<string>
     */
    private function relations(): array
    {
        return [
            'branch:id,name,code',
            'vendidoPor:id,name,email',
            'anuladaPor:id,name,email',
            'items:id,sale_id,product_id,producto_nombre,cantidad,precio_unitario,subtotal',
            'payment:id,sale_id,importe,metodo_pago,fecha_pago,recibido_por',
        ];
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

    private function isUniqueViolation(QueryException $e): bool
    {
        return ($e->errorInfo[0] ?? null) === '23000'
            || str_contains($e->getMessage(), 'UNIQUE constraint failed')
            || str_contains($e->getMessage(), 'Duplicate entry');
    }
}
