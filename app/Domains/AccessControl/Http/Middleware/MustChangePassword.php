<?php

namespace App\Domains\AccessControl\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks every authenticated request (except the exempted auth routes)
 * while the user still has a pending forced password change.
 */
class MustChangePassword
{
    /**
     * Routes reachable while must_change_password is true.
     *
     * @var list<string>
     */
    private const EXEMPT = [
        'api/v1/auth/change-password',
        'api/v1/auth/logout',
        'api/v1/auth/me',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->must_change_password && ! $request->is(...self::EXEMPT)) {
            Log::info('API: Usuario bloqueado por cambio de password pendiente', [
                'usuario' => $user->email,
                'ruta' => $request->path(),
            ]);

            return response()->json([
                'res' => false,
                'message' => 'Debe cambiar su contraseña antes de continuar.',
            ], 403);
        }

        return $next($request);
    }
}
