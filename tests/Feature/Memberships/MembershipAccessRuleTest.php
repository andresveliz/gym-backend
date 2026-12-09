<?php

namespace Tests\Feature\Memberships;

use App\Domains\Branches\Models\Branch;
use App\Domains\Memberships\Exceptions\MembershipException;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Memberships\Services\MembershipAccessService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MembershipAccessRuleTest extends TestCase
{
    use RefreshDatabase;

    private function service(): MembershipAccessService
    {
        return app(MembershipAccessService::class);
    }

    private function nextSunday(): CarbonImmutable
    {
        return CarbonImmutable::now('America/La_Paz')->next(CarbonImmutable::SUNDAY);
    }

    public function test_active_membership_can_be_used_at_its_own_branch(): void
    {
        $membership = Membership::factory()->create();

        $this->assertTrue($this->service()->canUse($membership, (int) $membership->branch_id));
    }

    public function test_single_branch_membership_cannot_be_used_at_another_branch(): void
    {
        $membership = Membership::factory()->create();
        $other = Branch::factory()->create(['status' => 'active']);

        $this->assertFalse($this->service()->canUse($membership, $other->id));
    }

    public function test_all_branches_membership_can_be_used_at_any_active_branch(): void
    {
        $membership = Membership::factory()->allBranches()->create();
        $other = Branch::factory()->create(['status' => 'active']);

        $this->assertTrue($this->service()->canUse($membership, $other->id));
    }

    public function test_sunday_exception_allows_another_branch_on_sundays_only(): void
    {
        $membership = Membership::factory()->withSundayAccess()->create();
        $other = Branch::factory()->create(['status' => 'active']);

        $sunday = $this->nextSunday();
        $monday = $sunday->addDays(1);

        $this->assertTrue($this->service()->canUse($membership, $other->id, $sunday));
        $this->assertFalse($this->service()->canUse($membership, $other->id, $monday));
    }

    public function test_sunday_exception_uses_la_paz_timezone_for_the_date(): void
    {
        // 2026-11-16 01:00 UTC is still Sunday 2026-11-15 in America/La_Paz.
        // fecha_inicio is pinned before the fixed instant so the date range
        // does not depend on when the suite runs.
        $membership = Membership::factory()->withSundayAccess()->create([
            'fecha_inicio' => '2026-11-01',
        ]);
        $other = Branch::factory()->create(['status' => 'active']);

        $this->assertTrue(
            $this->service()->canUse(
                $membership,
                $other->id,
                CarbonImmutable::parse('2026-11-16 01:00:00', 'UTC'),
            ),
        );

        // The same instant evaluated on Monday (UTC) must not match.
        $this->assertFalse(
            $this->service()->canUse(
                $membership,
                $other->id,
                CarbonImmutable::parse('2026-11-16 12:00:00', 'UTC'),
            ),
        );
    }

    public function test_suspended_and_cancelled_memberships_cannot_be_used(): void
    {
        $branch = Branch::factory()->create();

        $suspendida = Membership::factory()->suspended()->create(['branch_id' => $branch->id]);
        $cancelada = Membership::factory()->cancelled()->create(['branch_id' => $branch->id]);

        $this->assertFalse($this->service()->canUse($suspendida, $branch->id));
        $this->assertFalse($this->service()->canUse($cancelada, $branch->id));
    }

    public function test_membership_cannot_be_used_before_its_start_date(): void
    {
        $membership = Membership::factory()->pending()->create();

        $this->assertFalse($this->service()->canUse($membership, (int) $membership->branch_id));
    }

    public function test_pending_membership_becomes_usable_on_its_start_date(): void
    {
        $hoy = now('America/La_Paz')->toDateString();
        $membership = Membership::factory()->pending()->create(['fecha_inicio' => $hoy]);

        $this->assertSame('pendiente', $membership->estado);
        $this->assertTrue($this->service()->canUse($membership, (int) $membership->branch_id));
    }

    public function test_expired_membership_cannot_be_used_even_if_state_is_active(): void
    {
        $membership = Membership::factory()->create([
            'fecha_inicio' => now('America/La_Paz')->subDays(60)->toDateString(),
            'fecha_fin' => now('America/La_Paz')->subDay()->toDateString(),
        ]);

        $this->assertSame('activo', $membership->estado);
        $this->assertFalse($this->service()->canUse($membership, (int) $membership->branch_id));
    }

    public function test_membership_can_be_used_on_its_end_date(): void
    {
        $hoy = now('America/La_Paz')->toDateString();
        $membership = Membership::factory()->create([
            'fecha_inicio' => now('America/La_Paz')->subDays(10)->toDateString(),
            'fecha_fin' => $hoy,
        ]);

        $this->assertTrue($this->service()->canUse($membership, (int) $membership->branch_id));
    }

    public function test_membership_without_end_date_never_expires_by_date(): void
    {
        $membership = Membership::factory()->create([
            'fecha_inicio' => now('America/La_Paz')->subDays(365)->toDateString(),
            'fecha_fin' => null,
        ]);

        $this->assertTrue($this->service()->canUse($membership, (int) $membership->branch_id));
    }

    public function test_inactive_branch_rejects_usage(): void
    {
        $membership = Membership::factory()->create();
        $inactive = Branch::factory()->inactive()->create();

        $this->assertFalse($this->service()->canUse($membership, $inactive->id));
    }

    public function test_unknown_branch_rejects_usage(): void
    {
        $membership = Membership::factory()->create();

        $this->assertFalse($this->service()->canUse($membership, 999999));
    }

    public function test_assert_can_use_throws_a_membership_exception(): void
    {
        $membership = Membership::factory()->cancelled()->create();

        $this->expectException(MembershipException::class);
        $this->expectExceptionMessage('La membresía no puede utilizarse en esta sucursal o fecha.');

        $this->service()->assertCanUse($membership, (int) $membership->branch_id);
    }
}
