<?php

namespace App\Domains\Memberships\Controllers;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Domains\Memberships\Exceptions\MembershipException;
use App\Domains\Memberships\Requests\ChangeMembershipPlanStatusRequest;
use App\Domains\Memberships\Requests\IndexMembershipPlanRequest;
use App\Domains\Memberships\Requests\StoreMembershipPlanRequest;
use App\Domains\Memberships\Requests\UpdateMembershipPlanRequest;
use App\Domains\Memberships\Resources\MembershipPlanResource;
use App\Domains\Memberships\Services\MembershipPlanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class MembershipPlanController
{
    public function index(IndexMembershipPlanRequest $request, MembershipPlanService $planService): JsonResponse
    {
        Log::info('API: Listar planes de membresía', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $paginator = $planService->list($request->validated(), $request->user());

            $paginated = MembershipPlanResource::collection($paginator)
                ->toResponse($request)
                ->getData(true);

            return response()->json([
                'res' => true,
                'data' => $paginated,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Listar planes de membresía', $e);
        }
    }

    public function show(int $id, MembershipPlanService $planService): JsonResponse
    {
        Log::info('API: Detalle de plan de membresía', [
            'usuario' => Auth::user()?->email,
            'membership_plan_id' => $id,
        ]);

        $plan = $planService->find($id);

        if (! $plan) {
            return $this->notFound();
        }

        Gate::authorize('view', $plan);

        return response()->json([
            'res' => true,
            'data' => new MembershipPlanResource($plan),
        ], 200);
    }

    public function store(StoreMembershipPlanRequest $request, MembershipPlanService $planService): JsonResponse
    {
        Log::info('API: Crear plan de membresía', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $plan = $planService->create($request->validated(), $request->user());

            return response()->json([
                'res' => true,
                'message' => 'Plan de membresía creado.',
                'data' => new MembershipPlanResource($plan),
            ], 201);
        } catch (\Exception $e) {
            return $this->error('Crear plan de membresía', $e);
        }
    }

    public function update(int $id, UpdateMembershipPlanRequest $request, MembershipPlanService $planService): JsonResponse
    {
        Log::info('API: Actualizar plan de membresía', [
            'usuario' => Auth::user()?->email,
            'membership_plan_id' => $id,
            'params' => $request->all(),
        ]);

        $plan = $planService->find($id);

        if (! $plan) {
            return $this->notFound();
        }

        try {
            $plan = $planService->update($plan, $request->validated(), $request->user());

            return response()->json([
                'res' => true,
                'message' => 'Plan de membresía actualizado.',
                'data' => new MembershipPlanResource($plan),
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Actualizar plan de membresía', $e);
        }
    }

    public function updateStatus(int $id, ChangeMembershipPlanStatusRequest $request, MembershipPlanService $planService): JsonResponse
    {
        Log::info('API: Cambiar estado de plan de membresía', [
            'usuario' => Auth::user()?->email,
            'membership_plan_id' => $id,
            'params' => $request->all(),
        ]);

        $plan = $planService->find($id);

        if (! $plan) {
            return $this->notFound();
        }

        try {
            $plan = $planService->changeStatus($plan, $request->validated('estado'));

            return response()->json([
                'res' => true,
                'message' => 'Estado del plan actualizado.',
                'data' => new MembershipPlanResource($plan),
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Cambiar estado de plan de membresía', $e);
        }
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'res' => false,
            'message' => 'Plan de membresía no encontrado.',
        ], 404);
    }

    private function error(string $action, \Exception $e): JsonResponse
    {
        Log::error("API: Error en {$action}", [
            'mensaje' => $e->getMessage(),
            'usuario' => Auth::user()?->email,
        ]);

        $status = $e instanceof MembershipException || $e instanceof AccessControlException
            ? $e->status()
            : 400;

        return response()->json([
            'res' => false,
            'message' => $e->getMessage(),
        ], $status);
    }
}
