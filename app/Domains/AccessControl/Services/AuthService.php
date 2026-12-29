<?php

namespace App\Domains\AccessControl\Services;

use App\Domains\AccessControl\Exceptions\AccessControlException;
use App\Domains\Branches\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class AuthService
{
    /**
     * Failed login attempts allowed per IP+email key within the decay window.
     */
    public const MAX_LOGIN_ATTEMPTS = 5;

    /**
     * Seconds before a locked key allows new attempts again.
     */
    public const LOGIN_ATTEMPT_DECAY_SECONDS = 60;

    /**
     * @param  array{email: string, password: string}  $data
     * @return array{token: string, user: User}
     *
     * @throws AccessControlException
     */
    public function login(array $data, string $ip): array
    {
        Log::info('API: Login', ['email' => $data['email'], 'ip' => $ip]);

        $key = $this->rateLimitKey($data['email'], $ip);

        if (RateLimiter::tooManyAttempts($key, self::MAX_LOGIN_ATTEMPTS)) {
            Log::warning('API: Login bloqueado por rate limit', ['email' => $data['email'], 'ip' => $ip]);

            throw new AccessControlException(
                'Demasiados intentos de autenticación. Intenta de nuevo más tarde.',
                429,
                RateLimiter::availableIn($key),
            );
        }

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, self::LOGIN_ATTEMPT_DECAY_SECONDS);

            throw new AccessControlException('Credenciales inválidas.', 401);
        }

        if (! $user->isActive()) {
            RateLimiter::hit($key, self::LOGIN_ATTEMPT_DECAY_SECONDS);

            throw new AccessControlException('Usuario inactivo.', 403);
        }

        RateLimiter::clear($key);

        $token = $user->createToken('api')->plainTextToken;

        Log::info('API: Login exitoso', ['usuario' => $user->email]);

        return [
            'token' => $token,
            'user' => $user->load(['roles', 'branches']),
        ];
    }

    public function me(User $user): User
    {
        $user->load(['roles', 'permissions']);

        // Global roles see every branch (including ones created later);
        // branch-scoped users only see their own assignments.
        if ($user->hasGlobalBranchAccess()) {
            $user->setRelation('branches', Branch::query()->orderBy('name')->get());
        } else {
            $user->load('branches');
        }

        return $user;
    }

    /**
     * Revokes only the token used for the current request; other sessions
     * of the same user remain valid.
     */
    public function logout(User $user): void
    {
        $token = $user->currentAccessToken();

        // Sanctum::actingAs provides a TransientToken without a persisted
        // record: nothing to revoke in that case.
        if ($token instanceof PersonalAccessToken) {
            $token->delete();

            Log::info('API: Logout', ['usuario' => $user->email, 'token_id' => $token->id]);

            return;
        }

        Log::info('API: Logout sin token persistido', ['usuario' => $user->email]);
    }

    /**
     * Changes the authenticated user's own password after verifying the
     * current one; clears the forced-change flag.
     *
     * @param  array{current_password: string, new_password: string}  $data
     *
     * @throws AccessControlException
     */
    public function changePassword(User $user, array $data): User
    {
        if (! Hash::check($data['current_password'], $user->password)) {
            Log::warning('API: Cambio de password con contraseña actual incorrecta', [
                'usuario' => $user->email,
            ]);

            throw new AccessControlException('La contraseña actual es incorrecta.', 422);
        }

        Log::info('API: Cambio de password propio', ['usuario' => $user->email]);

        return DB::transaction(function () use ($user, $data) {
            $user->password = $data['new_password'];
            $user->must_change_password = false;
            $user->save();

            return $user->fresh();
        });
    }

    private function rateLimitKey(string $email, string $ip): string
    {
        return 'login:'.Str::lower(trim($ip)).'|'.Str::lower(trim($email));
    }
}
