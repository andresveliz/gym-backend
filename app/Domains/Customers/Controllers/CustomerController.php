<?php

namespace App\Domains\Customers\Controllers;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Domains\Customers\Exceptions\CustomersException;
use App\Domains\Customers\Requests\ChangeCustomerStatusRequest;
use App\Domains\Customers\Requests\IndexCustomerRequest;
use App\Domains\Customers\Requests\LookupCustomerCodeRequest;
use App\Domains\Customers\Requests\SearchCustomerRequest;
use App\Domains\Customers\Requests\StoreCustomerPhotoRequest;
use App\Domains\Customers\Requests\StoreCustomerRequest;
use App\Domains\Customers\Requests\UpdateCustomerRequest;
use App\Domains\Customers\Resources\CustomerLookupResource;
use App\Domains\Customers\Resources\CustomerResource;
use App\Domains\Customers\Services\CustomerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class CustomerController
{
    public function index(IndexCustomerRequest $request, CustomerService $customerService): JsonResponse
    {
        Log::info('API: Listar clientes', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $paginator = $customerService->list($request->validated(), $request->user());

            $paginated = CustomerResource::collection($paginator)
                ->toResponse($request)
                ->getData(true);

            return response()->json([
                'res' => true,
                'data' => $paginated,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Listar clientes', $e);
        }
    }

    public function search(SearchCustomerRequest $request, CustomerService $customerService): JsonResponse
    {
        Log::info('API: Buscar clientes', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $paginator = $customerService->list($request->validated(), $request->user());

            $paginated = CustomerResource::collection($paginator)
                ->toResponse($request)
                ->getData(true);

            return response()->json([
                'res' => true,
                'data' => $paginated,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Buscar clientes', $e);
        }
    }

    public function lookupCode(LookupCustomerCodeRequest $request, CustomerService $customerService): JsonResponse
    {
        Log::info('API: Consultar cliente por código', [
            'usuario' => Auth::user()?->email,
            'code' => $request->route('code'),
        ]);

        try {
            $customer = $customerService->findByCode((string) $request->route('code'));

            if (! $customer) {
                return response()->json([
                    'res' => false,
                    'message' => 'Cliente no encontrado.',
                ], 404);
            }

            return response()->json([
                'res' => true,
                'data' => new CustomerLookupResource($customer),
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Consultar cliente por código', $e);
        }
    }

    public function show(int $id, CustomerService $customerService): JsonResponse
    {
        Log::info('API: Detalle de cliente', [
            'usuario' => Auth::user()?->email,
            'customer_id' => $id,
        ]);

        $customer = $customerService->find($id);

        if (! $customer) {
            return $this->notFound();
        }

        Gate::authorize('view', $customer);

        return response()->json([
            'res' => true,
            'data' => new CustomerResource($customer),
        ], 200);
    }

    public function store(StoreCustomerRequest $request, CustomerService $customerService): JsonResponse
    {
        Log::info('API: Crear cliente', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $customer = $customerService->create($request->validated(), $request->user());

            return response()->json([
                'res' => true,
                'message' => 'Cliente registrado.',
                'data' => new CustomerResource($customer),
            ], 201);
        } catch (\Exception $e) {
            return $this->error('Crear cliente', $e);
        }
    }

    public function update(int $id, UpdateCustomerRequest $request, CustomerService $customerService): JsonResponse
    {
        Log::info('API: Actualizar cliente', [
            'usuario' => Auth::user()?->email,
            'customer_id' => $id,
            'params' => $request->all(),
        ]);

        $customer = $customerService->find($id);

        if (! $customer) {
            return $this->notFound();
        }

        try {
            $customer = $customerService->update($customer, $request->validated(), $request->user());

            return response()->json([
                'res' => true,
                'message' => 'Cliente actualizado.',
                'data' => new CustomerResource($customer),
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Actualizar cliente', $e);
        }
    }

    public function updateStatus(int $id, ChangeCustomerStatusRequest $request, CustomerService $customerService): JsonResponse
    {
        Log::info('API: Cambiar estado de cliente', [
            'usuario' => Auth::user()?->email,
            'customer_id' => $id,
            'params' => $request->all(),
        ]);

        $customer = $customerService->find($id);

        if (! $customer) {
            return $this->notFound();
        }

        try {
            $customer = $customerService->changeStatus($customer, $request->validated('estado'));

            return response()->json([
                'res' => true,
                'message' => 'Estado del cliente actualizado.',
                'data' => new CustomerResource($customer),
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Cambiar estado de cliente', $e);
        }
    }

    public function uploadPhoto(int $id, StoreCustomerPhotoRequest $request, CustomerService $customerService): JsonResponse
    {
        Log::info('API: Subir fotografía de cliente', [
            'usuario' => Auth::user()?->email,
            'customer_id' => $id,
        ]);

        $customer = $customerService->find($id);

        if (! $customer) {
            return $this->notFound();
        }

        try {
            $customer = $customerService->uploadPhoto($customer, $request->file('fotografia'));

            return response()->json([
                'res' => true,
                'message' => 'Fotografía actualizada.',
                'data' => new CustomerResource($customer),
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Subir fotografía de cliente', $e);
        }
    }

    public function deletePhoto(int $id, CustomerService $customerService): JsonResponse
    {
        Log::info('API: Eliminar fotografía de cliente', [
            'usuario' => Auth::user()?->email,
            'customer_id' => $id,
        ]);

        $customer = $customerService->find($id);

        if (! $customer) {
            return $this->notFound();
        }

        Gate::authorize('deletePhoto', $customer);

        try {
            $customerService->deletePhoto($customer);

            return response()->json([
                'res' => true,
                'message' => 'Fotografía eliminada.',
                'data' => new CustomerResource($customer->fresh(['registrationBranch:id,name,code'])),
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Eliminar fotografía de cliente', $e);
        }
    }

    public function destroy(int $id, CustomerService $customerService): JsonResponse
    {
        Log::info('API: Eliminar cliente', [
            'usuario' => Auth::user()?->email,
            'customer_id' => $id,
        ]);

        $customer = $customerService->find($id);

        if (! $customer) {
            return $this->notFound();
        }

        Gate::authorize('delete', $customer);

        try {
            $customerService->delete($customer);

            return response()->json([
                'res' => true,
                'message' => 'Cliente eliminado.',
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Eliminar cliente', $e);
        }
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'res' => false,
            'message' => 'Cliente no encontrado.',
        ], 404);
    }

    private function error(string $action, \Exception $e): JsonResponse
    {
        Log::error("API: Error en {$action}", [
            'mensaje' => $e->getMessage(),
            'usuario' => Auth::user()?->email,
        ]);

        $status = $e instanceof CustomersException || $e instanceof AccessControlException
            ? $e->status()
            : 400;

        return response()->json([
            'res' => false,
            'message' => $e->getMessage(),
        ], $status);
    }
}
