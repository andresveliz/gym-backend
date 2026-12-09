<?php

namespace App\Domains\AccessControl\Controllers;

use App\Domains\AccessControl\Resources\PermissionResource;
use App\Domains\AccessControl\Services\PermissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class PermissionController
{
    public function index(PermissionService $permissionService): JsonResponse
    {
        Log::info('API: Listar permisos', ['usuario' => Auth::user()?->email]);

        Gate::authorize('permissions.view');

        try {
            $permissions = $permissionService->list();

            return response()->json([
                'res' => true,
                'data' => PermissionResource::collection($permissions),
            ], 200);
        } catch (\Exception $e) {
            Log::error('API: Error en Listar permisos', [
                'mensaje' => $e->getMessage(),
                'usuario' => Auth::user()?->email,
            ]);

            return response()->json([
                'res' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }
}
