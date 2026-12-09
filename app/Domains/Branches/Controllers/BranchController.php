<?php

namespace App\Domains\Branches\Controllers;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Domains\AccessControl\Resources\BranchResource;
use App\Domains\Branches\Exceptions\BranchException;
use App\Domains\Branches\Models\Branch;
use App\Domains\Branches\Requests\ChangeBranchStatusRequest;
use App\Domains\Branches\Requests\IndexBranchRequest;
use App\Domains\Branches\Requests\StoreBranchRequest;
use App\Domains\Branches\Requests\UpdateBranchRequest;
use App\Domains\Branches\Services\BranchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class BranchController
{
    public function index(IndexBranchRequest $request, BranchService $branchService): JsonResponse
    {
        Log::info('API: Listar sucursales', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $paginator = $branchService->list($request->validated(), $request->user());

            // Standard Laravel pagination payload ({data, links, meta})
            // nested inside the API envelope.
            $paginated = BranchResource::collection($paginator)
                ->toResponse($request)
                ->getData(true);

            return response()->json([
                'res' => true,
                'data' => $paginated,
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Listar sucursales', $e);
        }
    }

    public function show(int $id): JsonResponse
    {
        Log::info('API: Detalle de sucursal', [
            'usuario' => Auth::user()?->email,
            'branch_id' => $id,
        ]);

        $branch = Branch::find($id);

        if (! $branch) {
            return $this->notFound();
        }

        Gate::authorize('view', $branch);

        return response()->json([
            'res' => true,
            'data' => new BranchResource($branch),
        ], 200);
    }

    public function store(StoreBranchRequest $request, BranchService $branchService): JsonResponse
    {
        Log::info('API: Crear sucursal', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $branch = $branchService->create($request->validated());

            return response()->json([
                'res' => true,
                'message' => 'Sucursal creada.',
                'data' => new BranchResource($branch),
            ], 201);
        } catch (\Exception $e) {
            return $this->error('Crear sucursal', $e);
        }
    }

    public function update(int $id, UpdateBranchRequest $request, BranchService $branchService): JsonResponse
    {
        Log::info('API: Actualizar sucursal', [
            'usuario' => Auth::user()?->email,
            'branch_id' => $id,
            'params' => $request->all(),
        ]);

        $branch = Branch::find($id);

        if (! $branch) {
            return $this->notFound();
        }

        try {
            $branch = $branchService->update($branch, $request->validated());

            return response()->json([
                'res' => true,
                'message' => 'Sucursal actualizada.',
                'data' => new BranchResource($branch),
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Actualizar sucursal', $e);
        }
    }

    public function updateStatus(int $id, ChangeBranchStatusRequest $request, BranchService $branchService): JsonResponse
    {
        Log::info('API: Cambiar estado de sucursal', [
            'usuario' => Auth::user()?->email,
            'branch_id' => $id,
            'params' => $request->all(),
        ]);

        $branch = Branch::find($id);

        if (! $branch) {
            return $this->notFound();
        }

        try {
            $branch = $branchService->changeStatus($branch, $request->validated('status'));

            return response()->json([
                'res' => true,
                'message' => 'Estado de la sucursal actualizado.',
                'data' => new BranchResource($branch),
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Cambiar estado de sucursal', $e);
        }
    }

    public function destroy(int $id, BranchService $branchService): JsonResponse
    {
        Log::info('API: Eliminar sucursal', [
            'usuario' => Auth::user()?->email,
            'branch_id' => $id,
        ]);

        $branch = Branch::find($id);

        if (! $branch) {
            return $this->notFound();
        }

        Gate::authorize('delete', $branch);

        try {
            $branchService->delete($branch);

            return response()->json([
                'res' => true,
                'message' => 'Sucursal eliminada.',
            ], 200);
        } catch (\Exception $e) {
            return $this->error('Eliminar sucursal', $e);
        }
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'res' => false,
            'message' => 'Sucursal no encontrada.',
        ], 404);
    }

    private function error(string $action, \Exception $e): JsonResponse
    {
        Log::error("API: Error en {$action}", [
            'mensaje' => $e->getMessage(),
            'usuario' => Auth::user()?->email,
        ]);

        $status = $e instanceof BranchException || $e instanceof AccessControlException
            ? $e->status()
            : 400;

        return response()->json([
            'res' => false,
            'message' => $e->getMessage(),
        ], $status);
    }
}
