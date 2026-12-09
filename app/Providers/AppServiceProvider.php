<?php

namespace App\Providers;

use App\Domains\AccessControl\Policies\BranchPolicy;
use App\Domains\AccessControl\Policies\RolePolicy;
use App\Domains\AccessControl\Policies\UserPolicy;
use App\Domains\Attendance\Models\Attendance;
use App\Domains\Attendance\Policies\AttendancePolicy;
use App\Domains\Branches\Models\Branch;
use App\Domains\Customers\Models\Customer;
use App\Domains\Customers\Policies\CustomerPolicy;
use App\Domains\Memberships\Models\Membership;
use App\Domains\Memberships\Models\MembershipPlan;
use App\Domains\Memberships\Models\Promotion;
use App\Domains\Memberships\Policies\MembershipPlanPolicy;
use App\Domains\Memberships\Policies\MembershipPolicy;
use App\Domains\Memberships\Policies\PromotionPolicy;
use App\Domains\Payments\Models\Payment;
use App\Domains\Payments\Policies\PaymentPolicy;
use App\Domains\Products\Models\Product;
use App\Domains\Products\Models\Sale;
use App\Domains\Products\Policies\ProductPolicy;
use App\Domains\Products\Policies\SalePolicy;
use App\Domains\Reports\Policies\ReportPolicy;
use App\Domains\Reports\Report;
use App\Domains\Settings\Models\Setting;
use App\Domains\Settings\Policies\SettingPolicy;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(Customer::class, CustomerPolicy::class);
        Gate::policy(MembershipPlan::class, MembershipPlanPolicy::class);
        Gate::policy(Promotion::class, PromotionPolicy::class);
        Gate::policy(Membership::class, MembershipPolicy::class);
        Gate::policy(Attendance::class, AttendancePolicy::class);
        Gate::policy(Payment::class, PaymentPolicy::class);
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(Sale::class, SalePolicy::class);
        Gate::policy(Report::class, ReportPolicy::class);
        Gate::policy(Setting::class, SettingPolicy::class);

        // Super-admin has global access to every ability.
        Gate::before(function (User $user, string $ability) {
            return $user->isSuperAdmin() ? true : null;
        });
    }
}
