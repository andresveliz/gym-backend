<?php

namespace App\Domains\AccessControl\Controllers;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Domains\AccessControl\Requests\StoreRoleRequest;
use App\Domains\AccessControl\Requests\UpdateRoleRequest;
use App\Domains\AccessControl\Resources\RoleResource;
use App\Domains\AccessControl\Services\RoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;

class RoleController
{
    public function index(RoleService $roleService): JsonResponse
    {
        Log::info('API: Listar roles', ['usuario' => Auth::user()?->email]);

        Gate::authorize('viewAny', Role::class);

        try {
            $roles = $roleService->list();

            return response()->json([
                'res' => true,
                'data' => RoleResource::collection($roles),
            ], 200);
        } catch (\Exception $e) {
            Log::error('API: Error en Listar roles', [
                'mensaje' => $e->getMessage(),
                'usuario' => Auth::user()?->email,
            ]);

            return response()->json([
                'res' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    public function store(StoreRoleRequest $request, RoleService $roleService): JsonResponse
    {
        Log::info('API: Crear rol', [
            'usuario' => Auth::user()?->email,
            'params' => $request->all(),
        ]);

        try {
            $role = $roleService->create($request->validated());

            return response()->json([
                'res' => true,
                'message' => 'Rol creado.',
                'data' => new RoleResource($role),
            ], 201);
        } catch (\Exception $e) {
            Log::error('API: Error en Crear rol', [
                'mensaje' => $e->getMessage(),
                'usuario' => Auth::user()?->email,
            ]);

            return response()->json([
                'res' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    public function update(UpdateRoleRequest $request, RoleService $roleService): JsonResponse
    {
        $role = Role::find($request->route('id'));

        Log::info('API: Actualizar rol', [
            'usuario' => Auth::user()?->email,
            'role_id' => $request->route('id'),
            'params' => $request->all(),
        ]);

        if (! $role) {
            return response()->json([
                'res' => false,
                'message' => 'Rol no encontrado.',
            ], 404);
        }

        Gate::authorize('update', $role);

        try {
            $role = $roleService->update($role, $request->validated(), Auth::user());

            return response()->json([
                'res' => true,
                'message' => 'Rol actualizado.',
                'data' => new RoleResource($role),
            ], 200);
        } catch (\Exception $e) {
            Log::error('API: Error en Actualizar rol', [
                'mensaje' => $e->getMessage(),
                'usuario' => Auth::user()?->email,
            ]);

            $status = $e instanceof AccessControlException
                ? $e->status()
                : 400;

            return response()->json([
                'res' => false,
                'message' => $e->getMessage(),
            ], $status);
        }
    }
}
