<?php

namespace App\Domains\AccessControl\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks authenticated requests from inactive users.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->isActive()) {
            Log::info('API: Usuario inactivo bloqueado', [
                'usuario' => $user->email,
                'ruta' => $request->path(),
            ]);

            return response()->json([
                'res' => false,
                'message' => 'Usuario inactivo.',
            ], 403);
        }

        return $next($request);
    }
}
