<?php

namespace App\Domains\Memberships\Services;

use App\Domains\Memberships\Exceptions\MembershipException;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Memberships\Models\MembershipSessionMovement;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Session ledger. The balance is always computed from movements —
 * there is no editable "remaining sessions" column. Designed to be
 * invoked later from Attendance (debit), which does not exist yet.
 */
class MembershipSessionService
{
    /**
     * Σ credit + Σ adjustment(signed) − Σ debit.
     */
    public function balance(Membership|int $membership): int
    {
        $membershipId = $membership instanceof Membership ? $membership->id : $membership;

        $total = MembershipSessionMovement::query()
            ->where('membership_id', $membershipId)
            ->selectRaw("COALESCE(SUM(CASE tipo_movimiento WHEN 'credit' THEN cantidad WHEN 'debit' THEN -cantidad ELSE cantidad END), 0) as saldo")
            ->value('saldo');

        return (int) $total;
    }

    /**
     * Opens the ledger for session plans. Only validates the amount:
     * it runs inside the contract transaction while the membership may
     * still be pendiente (future start date).
     *
     * @throws MembershipException
     */
    public function credit(Membership $membership, int $cantidad, string $descripcion, int $userId): MembershipSessionMovement
    {
        if ($cantidad <= 0) {
            throw new MembershipException('La cantidad de sesiones debe ser mayor a cero.', 422);
        }

        return DB::transaction(fn (): MembershipSessionMovement => MembershipSessionMovement::create([
            'membership_id' => $membership->id,
            'tipo_movimiento' => MembershipSessionMovement::TIPO_CREDIT,
            'cantidad' => $cantidad,
            'descripcion' => $descripcion,
            'creado_por' => $userId,
        ]));
    }

    /**
     * Manual balance adjustment: always recorded as an adjustment
     * movement with a mandatory reason and responsible user.
     * The stored amount is signed (+ increase / − decrease).
     *
     * @throws MembershipException
     */
    public function adjust(Membership $membership, int $cantidad, string $direccion, string $motivo, User $user): MembershipSessionMovement
    {
        if ($cantidad <= 0) {
            throw new MembershipException('La cantidad debe ser mayor a cero.', 422);
        }

        if (! in_array($direccion, ['increase', 'decrease'], true)) {
            throw new MembershipException('La dirección del ajuste no es válida.', 422);
        }

        if (trim($motivo) === '') {
            throw new MembershipException('El motivo del ajuste es obligatorio.', 422);
        }

        Log::info('API: Ajustar sesiones de membresía', [
            'membership_id' => $membership->id,
            'cantidad' => $cantidad,
            'direccion' => $direccion,
            'usuario' => $user->email,
        ]);

        return DB::transaction(function () use ($membership, $cantidad, $direccion, $motivo, $user): MembershipSessionMovement {
            $locked = $this->lock($membership->id);
            $this->assertSessionOperationsAllowed($locked);

            $signed = $direccion === 'increase' ? $cantidad : -$cantidad;
            $saldo = $this->balance($locked->id);

            if ($saldo + $signed < 0) {
                throw new MembershipException('El ajuste dejaría el saldo de sesiones en negativo.', 409);
            }

            return MembershipSessionMovement::create([
                'membership_id' => $locked->id,
                'tipo_movimiento' => MembershipSessionMovement::TIPO_ADJUSTMENT,
                'cantidad' => $signed,
                'descripcion' => $motivo,
                'creado_por' => $user->id,
            ]);
        });
    }

    /**
     * Discounts sessions (reserved for Attendance: not exposed via API
     * yet). Rejects suspended, cancelled, expired or not-yet-valid
     * memberships and never allows a negative balance.
     *
     * @throws MembershipException
     */
    public function debit(Membership|int $membership, int $cantidad, string $descripcion, int $userId): MembershipSessionMovement
    {
        $membershipId = $membership instanceof Membership ? $membership->id : $membership;

        if ($cantidad <= 0) {
            throw new MembershipException('La cantidad de sesiones debe ser mayor a cero.', 422);
        }

        return DB::transaction(function () use ($membershipId, $cantidad, $descripcion, $userId): MembershipSessionMovement {
            $locked = $this->lock($membershipId);
            $this->assertSessionOperationsAllowed($locked);

            $saldo = $this->balance($locked->id);

            if ($saldo < $cantidad) {
                throw new MembershipException('Saldo de sesiones insuficiente.', 409);
            }

            return MembershipSessionMovement::create([
                'membership_id' => $locked->id,
                'tipo_movimiento' => MembershipSessionMovement::TIPO_DEBIT,
                'cantidad' => $cantidad,
                'descripcion' => $descripcion,
                'creado_por' => $userId,
            ]);
        });
    }

    /**
     * Paginated ledger (oldest last reads as newest first).
     */
    public function movements(Membership $membership, int $perPage = 15): LengthAwarePaginator
    {
        return $membership->movements()
            ->with('creator:id,name,email')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    private function lock(int $membershipId): Membership
    {
        $membership = Membership::query()->lockForUpdate()->find($membershipId);

        if (! $membership) {
            throw new MembershipException('Membresía no encontrada.', 404);
        }

        return $membership;
    }

    /**
     * No session operations on suspended, cancelled, expired or
     * not-yet-valid memberships.
     *
     * @throws MembershipException
     */
    private function assertSessionOperationsAllowed(Membership $membership): void
    {
        $today = now(MembershipService::TIMEZONE)->toDateString();

        if (! in_array($membership->estado, [Membership::ESTADO_ACTIVO, Membership::ESTADO_PENDIENTE], true)) {
            throw new MembershipException('La membresía está suspendida o cancelada; no se pueden modificar sus sesiones.', 409);
        }

        if ($membership->fecha_inicio && $membership->fecha_inicio->toDateString() > $today) {
            throw new MembershipException('La membresía aún no está vigente.', 409);
        }

        if ($membership->fecha_fin && $membership->fecha_fin->toDateString() < $today) {
            throw new MembershipException('La membresía está vencida.', 409);
        }
    }
}
