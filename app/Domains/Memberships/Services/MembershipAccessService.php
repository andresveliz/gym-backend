<?php

namespace App\Domains\Memberships\Services;

use App\Domains\Branches\Models\Branch;
use App\Domains\Memberships\Exceptions\MembershipException;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Memberships\Models\MembershipPlan;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;

/**
 * Membership usage rules. Designed to be invoked later from
 * Attendance: it never records attendance nor discounts sessions.
 */
class MembershipAccessService
{
    public const TIMEZONE = 'America/La_Paz';

    /**
     * Whether the membership may be used at the given branch on the
     * given date. All date checks are evaluated in America/La_Paz.
     *
     * @param  CarbonInterface|null  $date  Instant to evaluate; defaults to now.
     */
    public function canUse(Membership $membership, int $branchId, ?CarbonInterface $date = null): bool
    {
        $date = ($date ?? now(self::TIMEZONE))
            ->copy()
            ->setTimezone(self::TIMEZONE)
            ->startOfDay();

        $today = $date->toDateString();

        // Usable states: active, or pending once its start date arrived
        // (shared hosting has no cron: pendiente becomes usable by date).
        if (! in_array($membership->estado, [Membership::ESTADO_ACTIVO, Membership::ESTADO_PENDIENTE], true)) {
            return false;
        }

        // Not usable before its start date.
        if ($membership->fecha_inicio && $membership->fecha_inicio->toDateString() > $today) {
            return false;
        }

        // Expired memberships are invalid even when estado still says activo.
        if ($membership->fecha_fin && $membership->fecha_fin->toDateString() < $today) {
            return false;
        }

        // Destination branch must exist and be active.
        $branch = Branch::query()->find($branchId);

        if (! $branch || $branch->status !== 'active') {
            return false;
        }

        // Snapshot taken at contract time: later plan edits do not apply.
        if ($membership->access_scope_snapshot === MembershipPlan::SCOPE_ALL_BRANCHES) {
            return true;
        }

        // single_branch: only the contracting branch...
        if ((int) $membership->branch_id === $branchId) {
            return true;
        }

        // ...unless the plan enabled the Sunday exception.
        if ($membership->domingo_acceso_snapshot && $date->isSunday()) {
            return true;
        }

        return false;
    }

    /**
     * @throws MembershipException
     */
    public function assertCanUse(Membership $membership, int $branchId, ?CarbonInterface $date = null): void
    {
        if (! $this->canUse($membership, $branchId, $date)) {
            Log::info('API: Denegado uso de membresía', [
                'membership_id' => $membership->id,
                'branch_id' => $branchId,
            ]);

            throw new MembershipException('La membresía no puede utilizarse en esta sucursal o fecha.', 409);
        }
    }
}
