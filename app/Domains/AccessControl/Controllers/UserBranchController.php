<?php

namespace App\Domains\AccessControl\Controllers;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Domains\AccessControl\Requests\AssignUserBranchRequest;
use App\Domains\AccessControl\Resources\BranchResource;
use App\Domains\AccessControl\Resources\UserResource;
use App\Domains\AccessControl\Services\UserBranchService;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class UserBranchController
{
    public function index(int $id, UserBranchService $userBranchService): JsonResponse
    {
        Log::info('API: Listar sucursales del usuario', [
            'usuario' => Auth::user()?->email,
            'user_id' => $id,
        ]);

        Gate::authorize('viewAny', User::class);

        $target = User::find($id);

        if (! $target) {
            return response()->json([
                'res' => false,
                'message' => 'Usuario no encontrado.',
            ], 404);
        }

        try {
            $branches = $userBranchService->listFor($id);

            return response()->json([
                'res' => true,
                'data' => BranchResource::collection($branches),
            ], 200);
        } catch (\Exception $e) {
            Log::error('API: Error en Listar sucursales del usuario', [
                'mensaje' => $e->getMessage(),
                'usuario' => Auth::user()?->email,
            ]);

            return response()->json([
                'res' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    public function store(AssignUserBranchRequest $request, UserBranchService $userBranchService): JsonResponse
    {
        Log::info('API: Asignar sucursal a usuario', [
            'usuario' => Auth::user()?->email,
            'user_id' => $request->route('id'),
            'params' => $request->all(),
        ]);

        try {
            $user = $userBranchService->assign(
                (int) $request->route('id'),
                $request->validated(),
                Auth::user(),
            );

            return response()->json([
                'res' => true,
                'message' => 'Sucursal asignada.',
                'data' => new UserResource($user),
            ], 200);
        } catch (\Exception $e) {
            Log::error('API: Error en Asignar sucursal a usuario', [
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
