<?php

namespace App\Domains\Products\Controllers;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Domains\Products\Exceptions\ProductsException;
use App\Domains\Products\Requests\ChangeProductStatusRequest;
use App\Domains\Products\Requests\IndexProductRequest;
use App\Domains\Products\Requests\StoreProductRequest;
use App\Domains\Products\Requests\UpdateProductRequest;
use App\Domains\Products\Resources\ProductResource;
use App\Domains\Products\Services\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class ProductController
{
    public function index(IndexProductRequest $request, ProductService $productService): JsonResponse
    {
        Log::info('API: Listar productos', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $paginator = $productService->list($request->validated(), $request->user());

            $paginated = ProductResource::collection($paginator)
                ->toResponse($request)
                ->getData(true);

            return response()->json([
                'res' => true,
                'data' => $paginated,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Listar productos', $e);
        }
    }

    public function show(int $id, ProductService $productService): JsonResponse
    {
        Log::info('API: Detalle de producto', [
            'usuario' => Auth::user()?->email,
            'product_id' => $id,
        ]);

        $product = $productService->find($id);

        if (! $product) {
            return $this->notFound();
        }

        Gate::authorize('view', $product);

        return response()->json([
            'res' => true,
            'data' => new ProductResource($product),
        ], 200);
    }

    public function store(StoreProductRequest $request, ProductService $productService): JsonResponse
    {
        Log::info('API: Crear producto', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $product = $productService->create($request->validated(), $request->user());

            return response()->json([
                'res' => true,
                'message' => 'Producto creado.',
                'data' => new ProductResource($product),
            ], 201);
        } catch (\Exception $e) {
            return $this->error('Crear producto', $e);
        }
    }

    public function update(int $id, UpdateProductRequest $request, ProductService $productService): JsonResponse
    {
        Log::info('API: Actualizar producto', [
            'usuario' => Auth::user()?->email,
            'product_id' => $id,
            'params' => $request->all(),
        ]);

        $product = $productService->find($id);

        if (! $product) {
            return $this->notFound();
        }

        try {
            $product = $productService->update($product, $request->validated(), $request->user());

            return response()->json([
                'res' => true,
                'message' => 'Producto actualizado.',
                'data' => new ProductResource($product),
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Actualizar producto', $e);
        }
    }

    public function updateStatus(int $id, ChangeProductStatusRequest $request, ProductService $productService): JsonResponse
    {
        Log::info('API: Cambiar estado de producto', [
            'usuario' => Auth::user()?->email,
            'product_id' => $id,
            'params' => $request->all(),
        ]);

        $product = $productService->find($id);

        if (! $product) {
            return $this->notFound();
        }

        try {
            $product = $productService->changeStatus($product, $request->validated('estado'));

            return response()->json([
                'res' => true,
                'message' => 'Estado del producto actualizado.',
                'data' => new ProductResource($product),
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Cambiar estado de producto', $e);
        }
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'res' => false,
            'message' => 'Producto no encontrado.',
        ], 404);
    }

    private function error(string $action, \Exception $e): JsonResponse
    {
        Log::error("API: Error en {$action}", [
            'mensaje' => $e->getMessage(),
            'usuario' => Auth::user()?->email,
        ]);

        $status = $e instanceof ProductsException || $e instanceof AccessControlException
            ? $e->status()
            : 400;

        return response()->json([
            'res' => false,
            'message' => $e->getMessage(),
        ], $status);
    }
}
