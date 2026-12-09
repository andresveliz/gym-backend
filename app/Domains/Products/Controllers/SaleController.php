<?php

namespace App\Domains\Products\Controllers;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Domains\Payments\Exceptions\PaymentException;
use App\Domains\Products\Exceptions\ProductsException;
use App\Domains\Products\Requests\IndexSaleRequest;
use App\Domains\Products\Requests\StoreSaleRequest;
use App\Domains\Products\Requests\VoidSaleRequest;
use App\Domains\Products\Resources\SaleResource;
use App\Domains\Products\Services\SaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class SaleController
{
    public function index(IndexSaleRequest $request, SaleService $saleService): JsonResponse
    {
        Log::info('API: Listar ventas', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $paginator = $saleService->list($request->validated(), $request->user());

            $paginated = SaleResource::collection($paginator)
                ->toResponse($request)
                ->getData(true);

            return response()->json([
                'res' => true,
                'data' => $paginated,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Listar ventas', $e);
        }
    }

    public function show(int $id, SaleService $saleService): JsonResponse
    {
        Log::info('API: Detalle de venta', [
            'usuario' => Auth::user()?->email,
            'sale_id' => $id,
        ]);

        $sale = $saleService->find($id);

        if (! $sale) {
            return $this->notFound();
        }

        Gate::authorize('view', $sale);

        return response()->json([
            'res' => true,
            'data' => new SaleResource($sale),
        ], 200);
    }

    public function store(StoreSaleRequest $request, SaleService $saleService): JsonResponse
    {
        Log::info('API: Registrar venta', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $result = $saleService->sell($request->validated(), $request->user());

            return response()->json([
                'res' => true,
                'message' => $result['replay'] ? 'Venta ya registrada.' : 'Venta registrada.',
                'data' => new SaleResource($result['sale']),
            ], $result['replay'] ? 200 : 201);
        } catch (\Exception $e) {
            return $this->error('Registrar venta', $e);
        }
    }

    public function void(int $id, VoidSaleRequest $request, SaleService $saleService): JsonResponse
    {
        Log::info('API: Anular venta', [
            'usuario' => Auth::user()?->email,
            'sale_id' => $id,
            'params' => $request->all(),
        ]);

        $sale = $saleService->find($id);

        if (! $sale) {
            return $this->notFound();
        }

        try {
            $sale = $saleService->void($sale, $request->validated('motivo'), $request->user());

            return response()->json([
                'res' => true,
                'message' => 'Venta anulada. Stock devuelto.',
                'data' => new SaleResource($sale),
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Anular venta', $e);
        }
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'res' => false,
            'message' => 'Venta no encontrada.',
        ], 404);
    }

    private function error(string $action, \Exception $e): JsonResponse
    {
        Log::error("API: Error en {$action}", [
            'mensaje' => $e->getMessage(),
            'usuario' => Auth::user()?->email,
        ]);

        $status = $e instanceof ProductsException
            || $e instanceof AccessControlException
            || $e instanceof PaymentException
            ? $e->status()
            : 400;

        return response()->json([
            'res' => false,
            'message' => $e->getMessage(),
        ], $status);
    }
}
