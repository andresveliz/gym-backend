<?php

namespace App\Domains\Memberships\Controllers;

use App\Domains\Memberships\Exceptions\MembershipException;
use App\Domains\Memberships\Requests\ChangePromotionStatusRequest;
use App\Domains\Memberships\Requests\IndexPromotionRequest;
use App\Domains\Memberships\Requests\StorePromotionRequest;
use App\Domains\Memberships\Requests\UpdatePromotionRequest;
use App\Domains\Memberships\Resources\PromotionResource;
use App\Domains\Memberships\Services\PromotionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class PromotionController
{
    public function index(IndexPromotionRequest $request, PromotionService $promotionService): JsonResponse
    {
        Log::info('API: Listar promociones', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $paginator = $promotionService->list($request->validated());

            $paginated = PromotionResource::collection($paginator)
                ->toResponse($request)
                ->getData(true);

            return response()->json([
                'res' => true,
                'data' => $paginated,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Listar promociones', $e);
        }
    }

    public function show(int $id, PromotionService $promotionService): JsonResponse
    {
        Log::info('API: Detalle de promoción', [
            'usuario' => Auth::user()?->email,
            'promotion_id' => $id,
        ]);

        $promotion = $promotionService->find($id);

        if (! $promotion) {
            return $this->notFound();
        }

        Gate::authorize('view', $promotion);

        return response()->json([
            'res' => true,
            'data' => new PromotionResource($promotion),
        ], 200);
    }

    public function store(StorePromotionRequest $request, PromotionService $promotionService): JsonResponse
    {
        Log::info('API: Crear promoción', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $promotion = $promotionService->create($request->validated());

            return response()->json([
                'res' => true,
                'message' => 'Promoción creada.',
                'data' => new PromotionResource($promotion),
            ], 201);
        } catch (\Exception $e) {
            return $this->error('Crear promoción', $e);
        }
    }

    public function update(int $id, UpdatePromotionRequest $request, PromotionService $promotionService): JsonResponse
    {
        Log::info('API: Actualizar promoción', [
            'usuario' => Auth::user()?->email,
            'promotion_id' => $id,
            'params' => $request->all(),
        ]);

        $promotion = $promotionService->find($id);

        if (! $promotion) {
            return $this->notFound();
        }

        try {
            $promotion = $promotionService->update($promotion, $request->validated());

            return response()->json([
                'res' => true,
                'message' => 'Promoción actualizada.',
                'data' => new PromotionResource($promotion),
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Actualizar promoción', $e);
        }
    }

    public function updateStatus(int $id, ChangePromotionStatusRequest $request, PromotionService $promotionService): JsonResponse
    {
        Log::info('API: Cambiar estado de promoción', [
            'usuario' => Auth::user()?->email,
            'promotion_id' => $id,
            'params' => $request->all(),
        ]);

        $promotion = $promotionService->find($id);

        if (! $promotion) {
            return $this->notFound();
        }

        try {
            $promotion = $promotionService->changeStatus($promotion, $request->validated('estado'));

            return response()->json([
                'res' => true,
                'message' => 'Estado de la promoción actualizado.',
                'data' => new PromotionResource($promotion),
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Cambiar estado de promoción', $e);
        }
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'res' => false,
            'message' => 'Promoción no encontrada.',
        ], 404);
    }

    private function error(string $action, \Exception $e): JsonResponse
    {
        Log::error("API: Error en {$action}", [
            'mensaje' => $e->getMessage(),
            'usuario' => Auth::user()?->email,
        ]);

        $status = $e instanceof MembershipException
            ? $e->status()
            : 400;

        return response()->json([
            'res' => false,
            'message' => $e->getMessage(),
        ], $status);
    }
}
