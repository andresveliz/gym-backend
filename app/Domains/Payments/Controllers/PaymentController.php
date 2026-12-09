<?php

namespace App\Domains\Payments\Controllers;

use App\Domains\Customers\Models\Customer;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Payments\Exceptions\PaymentException;
use App\Domains\Payments\Requests\IndexPaymentRequest;
use App\Domains\Payments\Resources\PaymentResource;
use App\Domains\Payments\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class PaymentController
{
    public function index(IndexPaymentRequest $request, PaymentService $paymentService): JsonResponse
    {
        Log::info('API: Listar pagos', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $paginator = $paymentService->list($request->validated(), $request->user());

            $paginated = PaymentResource::collection($paginator)
                ->toResponse($request)
                ->getData(true);

            return response()->json([
                'res' => true,
                'data' => $paginated,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Listar pagos', $e);
        }
    }

    public function show(int $id, PaymentService $paymentService): JsonResponse
    {
        Log::info('API: Detalle de pago', [
            'usuario' => Auth::user()?->email,
            'payment_id' => $id,
        ]);

        $payment = $paymentService->find($id);

        if (! $payment) {
            return $this->notFound();
        }

        Gate::authorize('view', $payment);

        return response()->json([
            'res' => true,
            'data' => new PaymentResource($payment),
        ], 200);
    }

    public function byMembership(int $id, IndexPaymentRequest $request, PaymentService $paymentService): JsonResponse
    {
        Log::info('API: Pagos de una membresía', [
            'usuario' => Auth::user()?->email,
            'membership_id' => $id,
        ]);

        $membership = Membership::query()->find($id);

        if (! $membership) {
            return response()->json([
                'res' => false,
                'message' => 'Membresía no encontrada.',
            ], 404);
        }

        Gate::authorize('view', $membership);

        try {
            $paginator = $paymentService->forMembership($membership, $request->validated(), $request->user());

            $paginated = PaymentResource::collection($paginator)
                ->toResponse($request)
                ->getData(true);

            return response()->json([
                'res' => true,
                'data' => $paginated,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Pagos de una membresía', $e);
        }
    }

    public function byCustomer(int $customerId, IndexPaymentRequest $request, PaymentService $paymentService): JsonResponse
    {
        Log::info('API: Pagos de un cliente', [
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
            $paginator = $paymentService->forCustomer($customer, $request->validated(), $request->user());

            $paginated = PaymentResource::collection($paginator)
                ->toResponse($request)
                ->getData(true);

            return response()->json([
                'res' => true,
                'data' => $paginated,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Pagos de un cliente', $e);
        }
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'res' => false,
            'message' => 'Pago no encontrado.',
        ], 404);
    }

    private function error(string $action, \Exception $e): JsonResponse
    {
        Log::error("API: Error en {$action}", [
            'mensaje' => $e->getMessage(),
            'usuario' => Auth::user()?->email,
        ]);

        $status = $e instanceof PaymentException
            ? $e->status()
            : 400;

        return response()->json([
            'res' => false,
            'message' => $e->getMessage(),
        ], $status);
    }
}
