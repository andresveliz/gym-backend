<?php

namespace App\Domains\AccessControl\Controllers;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Domains\AccessControl\Requests\StoreUserRequest;
use App\Domains\AccessControl\Resources\UserResource;
use App\Domains\AccessControl\Services\UserService;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class UserController
{
    public function index(Request $request, UserService $userService): JsonResponse
    {
        Log::info('API: Listar usuarios', ['usuario' => Auth::user()?->email]);

        Gate::authorize('viewAny', User::class);

        try {
            $users = $userService->list($request->user());

            return response()->json([
                'res' => true,
                'data' => UserResource::collection($users),
            ], 200);
        } catch (\Exception $e) {
            Log::error('API: Error en Listar usuarios', [
                'mensaje' => $e->getMessage(),
                'usuario' => Auth::user()?->email,
            ]);

            return response()->json([
                'res' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    public function store(StoreUserRequest $request, UserService $userService): JsonResponse
    {
        Log::info('API: Crear usuario', [
            'usuario' => Auth::user()?->email,
            'params' => $request->except('password'),
        ]);

        try {
            $user = $userService->create($request->validated(), Auth::user());

            return response()->json([
                'res' => true,
                'message' => 'Usuario creado.',
                'data' => new UserResource($user),
            ], 201);
        } catch (\Exception $e) {
            Log::error('API: Error en Crear usuario', [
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
