<?php

namespace App\Domains\AccessControl\Controllers;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Domains\AccessControl\Requests\ChangePasswordRequest;
use App\Domains\AccessControl\Requests\LoginRequest;
use App\Domains\AccessControl\Resources\TokenResource;
use App\Domains\AccessControl\Resources\UserResource;
use App\Domains\AccessControl\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class AuthController
{
    public function login(LoginRequest $request, AuthService $authService): JsonResponse
    {
        Log::info('API: Login', ['params' => ['email' => $request->input('email')]]);

        try {
            $result = $authService->login($request->validated(), (string) $request->ip());

            return response()->json([
                'res' => true,
                'message' => 'Autenticación exitosa.',
                'data' => new TokenResource($result),
            ], 200);
        } catch (\Exception $e) {
            Log::error('API: Error en Login', ['mensaje' => $e->getMessage(), 'usuario' => null]);

            $status = $e instanceof AccessControlException
                ? $e->status()
                : 400;

            $response = response()->json([
                'res' => false,
                'message' => $e->getMessage(),
            ], $status);

            if ($e instanceof AccessControlException && $e->retryAfter() !== null) {
                $response->header('Retry-After', (string) $e->retryAfter());
            }

            return $response;
        }
    }

    public function me(AuthService $authService): JsonResponse
    {
        Log::info('API: Usuario actual', ['usuario' => Auth::user()?->email]);

        try {
            $user = $authService->me(Auth::user());

            return response()->json([
                'res' => true,
                'data' => new UserResource($user),
            ], 200);
        } catch (\Exception $e) {
            Log::error('API: Error en Usuario actual', [
                'mensaje' => $e->getMessage(),
                'usuario' => Auth::user()?->email,
            ]);

            return response()->json([
                'res' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    public function logout(AuthService $authService): JsonResponse
    {
        Log::info('API: Logout', ['usuario' => Auth::user()?->email]);

        try {
            $authService->logout(Auth::user());

            return response()->json([
                'res' => true,
                'message' => 'Sesión cerrada.',
            ], 200);
        } catch (\Exception $e) {
            Log::error('API: Error en Logout', [
                'mensaje' => $e->getMessage(),
                'usuario' => Auth::user()?->email,
            ]);

            return response()->json([
                'res' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    public function changePassword(ChangePasswordRequest $request, AuthService $authService): JsonResponse
    {
        Log::info('API: Cambio de password propio', [
            'usuario' => Auth::user()?->email,
        ]);

        try {
            $user = $authService->changePassword($request->user(), $request->validated());

            return response()->json([
                'res' => true,
                'message' => 'Contraseña actualizada.',
                'data' => new UserResource($user),
            ], 200);
        } catch (\Exception $e) {
            Log::error('API: Error en Cambio de password propio', [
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
