<?php

namespace App\Domains\Memberships\Controllers;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Domains\Customers\Models\Customer;
use App\Domains\Memberships\Exceptions\MembershipException;
use App\Domains\Memberships\Requests\ChangeMembershipStatusRequest;
use App\Domains\Memberships\Requests\GetMembershipSessionsRequest;
use App\Domains\Memberships\Requests\IndexMembershipHistoryRequest;
use App\Domains\Memberships\Requests\IndexMembershipRequest;
use App\Domains\Memberships\Requests\StoreMembershipAdjustmentRequest;
use App\Domains\Memberships\Requests\StoreMembershipRequest;
use App\Domains\Memberships\Resources\MembershipResource;
use App\Domains\Memberships\Resources\MembershipSessionMovementResource;
use App\Domains\Memberships\Services\MembershipService;
use App\Domains\Memberships\Services\MembershipSessionService;
use App\Domains\Payments\Exceptions\PaymentException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class MembershipController
{
    public function index(IndexMembershipRequest $request, MembershipService $membershipService): JsonResponse
    {
        Log::info('API: Listar membresías', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $paginator = $membershipService->list($request->validated(), $request->user());

            $paginated = MembershipResource::collection($paginator)
                ->toResponse($request)
                ->getData(true);

            return response()->json([
                'res' => true,
                'data' => $paginated,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Listar membresías', $e);
        }
    }

    public function show(int $id, MembershipService $membershipService): JsonResponse
    {
        Log::info('API: Detalle de membresía', [
            'usuario' => Auth::user()?->email,
            'membership_id' => $id,
        ]);

        $membership = $membershipService->find($id);

        if (! $membership) {
            return $this->notFound();
        }

        Gate::authorize('view', $membership);

        return response()->json([
            'res' => true,
            'data' => new MembershipResource($membership),
        ], 200);
    }

    public function store(StoreMembershipRequest $request, MembershipService $membershipService): JsonResponse
    {
        Log::info('API: Contratar membresía', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        $customer = Customer::find($request->validated('customer_id'));

        if (! $customer) {
            return response()->json([
                'res' => false,
                'message' => 'Cliente no encontrado.',
            ], 404);
        }

        Gate::authorize('view', $customer);

        try {
            $membership = $membershipService->contract($request->validated(), $request->user());

            return response()->json([
                'res' => true,
                'message' => 'Membresía contratada.',
                'data' => new MembershipResource($membership),
            ], 201);
        } catch (\Exception $e) {
            return $this->error('Contratar membresía', $e);
        }
    }

    public function history(int $customerId, IndexMembershipHistoryRequest $request, MembershipService $membershipService): JsonResponse
    {
        Log::info('API: Historial de membresías del cliente', [
            'usuario' => Auth::user()?->email,
            'customer_id' => $customerId,
        ]);

        $customer = Customer::find($customerId);

        if (! $customer) {
            return response()->json([
                'res' => false,
                'message' => 'Cliente no encontrado.',
            ], 404);
        }

        Gate::authorize('view', $customer);

        try {
            $paginator = $membershipService->historyFor($customer, $request->user(), $request->validated());

            $paginated = MembershipResource::collection($paginator)
                ->toResponse($request)
                ->getData(true);

            return response()->json([
                'res' => true,
                'data' => $paginated,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Historial de membresías del cliente', $e);
        }
    }

    public function updateStatus(int $id, ChangeMembershipStatusRequest $request, MembershipService $membershipService): JsonResponse
    {
        Log::info('API: Cambiar estado de membresía', [
            'usuario' => Auth::user()?->email,
            'membership_id' => $id,
            'params' => $request->all(),
        ]);

        $membership = $membershipService->find($id);

        if (! $membership) {
            return $this->notFound();
        }

        try {
            $membership = $membershipService->changeStatus($membership, $request->validated('estado'));

            return response()->json([
                'res' => true,
                'message' => 'Estado de la membresía actualizado.',
                'data' => new MembershipResource($membership),
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Cambiar estado de membresía', $e);
        }
    }

    public function sessions(int $id, GetMembershipSessionsRequest $request, MembershipService $membershipService, MembershipSessionService $sessionService): JsonResponse
    {
        Log::info('API: Consultar sesiones de membresía', [
            'usuario' => Auth::user()?->email,
            'membership_id' => $id,
        ]);

        $membership = $membershipService->find($id);

        if (! $membership) {
            return $this->notFound();
        }

        Gate::authorize('sessionsView', $membership);

        try {
            $saldo = $sessionService->balance($membership);
            $movements = $sessionService->movements($membership, (int) ($request->validated('per_page') ?? 15));

            $paginated = MembershipSessionMovementResource::collection($movements)
                ->toResponse($request)
                ->getData(true);

            return response()->json([
                'res' => true,
                'data' => [
                    'saldo' => $saldo,
                    'movimientos' => $paginated,
                ],
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Consultar sesiones de membresía', $e);
        }
    }

    public function adjustSessions(int $id, StoreMembershipAdjustmentRequest $request, MembershipService $membershipService, MembershipSessionService $sessionService): JsonResponse
    {
        Log::info('API: Ajustar sesiones de membresía', [
            'usuario' => Auth::user()?->email,
            'membership_id' => $id,
            'params' => $request->all(),
        ]);

        $membership = $membershipService->find($id);

        if (! $membership) {
            return $this->notFound();
        }

        Gate::authorize('sessionsAdjust', $membership);

        try {
            $movement = $sessionService->adjust(
                $membership,
                (int) $request->validated('cantidad'),
                $request->validated('direccion'),
                $request->validated('motivo'),
                $request->user(),
            );

            return response()->json([
                'res' => true,
                'message' => 'Sesiones ajustadas.',
                'data' => [
                    'movimiento' => new MembershipSessionMovementResource($movement),
                    'saldo' => $sessionService->balance($membership->id),
                ],
            ], 201);
        } catch (\Exception $e) {
            return $this->error('Ajustar sesiones de membresía', $e);
        }
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'res' => false,
            'message' => 'Membresía no encontrada.',
        ], 404);
    }

    private function error(string $action, \Exception $e): JsonResponse
    {
        Log::error("API: Error en {$action}", [
            'mensaje' => $e->getMessage(),
            'usuario' => Auth::user()?->email,
        ]);

        $status = $e instanceof MembershipException || $e instanceof AccessControlException || $e instanceof PaymentException
            ? $e->status()
            : 400;

        return response()->json([
            'res' => false,
            'message' => $e->getMessage(),
        ], $status);
    }
}
