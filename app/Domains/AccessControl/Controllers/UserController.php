<?php

namespace App\Domains\AccessControl\Controllers;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Domains\AccessControl\Requests\ChangeUserStatusRequest;
use App\Domains\AccessControl\Requests\ResetUserPasswordRequest;
use App\Domains\AccessControl\Requests\StoreUserRequest;
use App\Domains\AccessControl\Requests\UpdateUserRequest;
use App\Domains\AccessControl\Requests\UpdateUserRolesRequest;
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

    public function updateRoles(UpdateUserRolesRequest $request, UserService $userService): JsonResponse
    {
        $target = User::find($request->route('id'));

        Log::info('API: Cambiar roles de usuario', [
            'usuario' => Auth::user()?->email,
            'user_id' => $request->route('id'),
            'params' => $request->validated(),
        ]);

        if (! $target) {
            return response()->json([
                'res' => false,
                'message' => 'Usuario no encontrado.',
            ], 404);
        }

        Gate::authorize('updateRoles', $target);

        try {
            $user = $userService->updateRoles($target, $request->validated()['roles'], Auth::user());

            return response()->json([
                'res' => true,
                'message' => 'Roles actualizados.',
                'data' => new UserResource($user),
            ], 200);
        } catch (\Exception $e) {
            Log::error('API: Error en Cambiar roles de usuario', [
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

    public function update(UpdateUserRequest $request, UserService $userService): JsonResponse
    {
        $target = User::find($request->route('id'));

        Log::info('API: Actualizar usuario', [
            'usuario' => Auth::user()?->email,
            'user_id' => $request->route('id'),
            'params' => $request->all(),
        ]);

        if (! $target) {
            return response()->json([
                'res' => false,
                'message' => 'Usuario no encontrado.',
            ], 404);
        }

        Gate::authorize('update', $target);

        try {
            $user = $userService->update($target, $request->validated(), Auth::user());

            return response()->json([
                'res' => true,
                'message' => 'Usuario actualizado.',
                'data' => new UserResource($user),
            ], 200);
        } catch (\Exception $e) {
            Log::error('API: Error en Actualizar usuario', [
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

    public function updateStatus(ChangeUserStatusRequest $request, UserService $userService): JsonResponse
    {
        $target = User::find($request->route('id'));

        Log::info('API: Cambiar estado de usuario', [
            'usuario' => Auth::user()?->email,
            'user_id' => $request->route('id'),
            'params' => $request->all(),
        ]);

        if (! $target) {
            return response()->json([
                'res' => false,
                'message' => 'Usuario no encontrado.',
            ], 404);
        }

        Gate::authorize('changeStatus', $target);

        try {
            $user = $userService->updateStatus($target, $request->validated()['status'], Auth::user());

            return response()->json([
                'res' => true,
                'message' => 'Estado actualizado.',
                'data' => new UserResource($user),
            ], 200);
        } catch (\Exception $e) {
            Log::error('API: Error en Cambiar estado de usuario', [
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

    public function resetPassword(ResetUserPasswordRequest $request, UserService $userService): JsonResponse
    {
        $target = User::find($request->route('id'));

        Log::info('API: Resetear password de usuario', [
            'usuario' => Auth::user()?->email,
            'user_id' => $request->route('id'),
        ]);

        if (! $target) {
            return response()->json([
                'res' => false,
                'message' => 'Usuario no encontrado.',
            ], 404);
        }

        Gate::authorize('resetPassword', $target);

        try {
            $user = $userService->resetPassword($target, Auth::user());

            return response()->json([
                'res' => true,
                'message' => 'Contraseña restablecida a "12345678". El usuario deberá cambiarla al iniciar sesión.',
                'data' => new UserResource($user),
            ], 200);
        } catch (\Exception $e) {
            Log::error('API: Error en Resetear password de usuario', [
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
