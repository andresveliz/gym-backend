<?php

use App\Domains\AccessControl\Controllers\AuthController;
use App\Domains\AccessControl\Controllers\PermissionController;
use App\Domains\AccessControl\Controllers\RoleController;
use App\Domains\AccessControl\Controllers\UserBranchController;
use App\Domains\AccessControl\Controllers\UserController;
use App\Domains\Attendance\Controllers\AttendanceController;
use App\Domains\Branches\Controllers\BranchController;
use App\Domains\Branches\Controllers\BranchUserController;
use App\Domains\Customers\Controllers\CustomerController;
use App\Domains\Memberships\Controllers\MembershipController;
use App\Domains\Memberships\Controllers\MembershipPlanController;
use App\Domains\Memberships\Controllers\PromotionController;
use App\Domains\Payments\Controllers\PaymentController;
use App\Domains\Products\Controllers\ProductController;
use App\Domains\Products\Controllers\SaleController;
use App\Domains\Reports\Controllers\ReportController;
use App\Domains\Settings\Controllers\SettingController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 Routes
|--------------------------------------------------------------------------
| Mounted under /api/v1. Business routes follow AGENTS.md conventions:
| FormRequest validation, thin controllers, Services for logic,
| API Resources for responses, Policies for authorization.
*/

// Public
Route::post('/auth/login', [AuthController::class, 'login']);

// Authenticated + active users only
Route::middleware(['auth:sanctum', 'active.user', 'must.change.password'])->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/change-password', [AuthController::class, 'changePassword']);

    Route::get('/users', [UserController::class, 'index']);
    Route::post('/users', [UserController::class, 'store']);
    Route::put('/users/{id}', [UserController::class, 'update'])->whereNumber('id');
    Route::patch('/users/{id}/status', [UserController::class, 'updateStatus'])->whereNumber('id');
    Route::post('/users/{id}/password/reset', [UserController::class, 'resetPassword'])->whereNumber('id');
    Route::put('/users/{id}/roles', [UserController::class, 'updateRoles'])->whereNumber('id');

    Route::get('/users/{id}/branches', [UserBranchController::class, 'index'])->whereNumber('id');
    Route::post('/users/{id}/branches', [UserBranchController::class, 'store'])->whereNumber('id');

    Route::get('/roles', [RoleController::class, 'index']);
    Route::post('/roles', [RoleController::class, 'store']);
    Route::put('/roles/{id}', [RoleController::class, 'update'])->whereNumber('id');

    Route::get('/permissions', [PermissionController::class, 'index']);

    Route::get('/branches', [BranchController::class, 'index']);
    Route::post('/branches', [BranchController::class, 'store']);
    Route::get('/branches/{id}', [BranchController::class, 'show'])->whereNumber('id');
    Route::put('/branches/{id}', [BranchController::class, 'update'])->whereNumber('id');
    Route::patch('/branches/{id}/status', [BranchController::class, 'updateStatus'])->whereNumber('id');
    Route::delete('/branches/{id}', [BranchController::class, 'destroy'])->whereNumber('id');

    Route::get('/branches/{id}/users', [BranchUserController::class, 'index'])->whereNumber('id');
    Route::post('/branches/{id}/users', [BranchUserController::class, 'store'])->whereNumber('id');
    Route::delete('/branches/{id}/users/{userId}', [BranchUserController::class, 'destroy'])
        ->whereNumber('id')
        ->whereNumber('userId');

    // Customers — fixed routes must be declared before /customers/{id}
    Route::get('/customers', [CustomerController::class, 'index']);
    Route::post('/customers', [CustomerController::class, 'store']);
    Route::get('/customers/search', [CustomerController::class, 'search']);
    Route::get('/customers/code/{code}', [CustomerController::class, 'lookupCode']);
    Route::get('/customers/{id}', [CustomerController::class, 'show'])->whereNumber('id');
    Route::put('/customers/{id}', [CustomerController::class, 'update'])->whereNumber('id');
    Route::patch('/customers/{id}/status', [CustomerController::class, 'updateStatus'])->whereNumber('id');
    Route::post('/customers/{id}/photo', [CustomerController::class, 'uploadPhoto'])->whereNumber('id');
    Route::delete('/customers/{id}/photo', [CustomerController::class, 'deletePhoto'])->whereNumber('id');
    Route::delete('/customers/{id}', [CustomerController::class, 'destroy'])->whereNumber('id');

    // Membership plans
    Route::get('/membership-plans', [MembershipPlanController::class, 'index']);
    Route::post('/membership-plans', [MembershipPlanController::class, 'store']);
    Route::get('/membership-plans/{id}', [MembershipPlanController::class, 'show'])->whereNumber('id');
    Route::put('/membership-plans/{id}', [MembershipPlanController::class, 'update'])->whereNumber('id');
    Route::patch('/membership-plans/{id}/status', [MembershipPlanController::class, 'updateStatus'])->whereNumber('id');

    // Promotions
    Route::get('/promotions', [PromotionController::class, 'index']);
    Route::post('/promotions', [PromotionController::class, 'store']);
    Route::get('/promotions/{id}', [PromotionController::class, 'show'])->whereNumber('id');
    Route::put('/promotions/{id}', [PromotionController::class, 'update'])->whereNumber('id');
    Route::patch('/promotions/{id}/status', [PromotionController::class, 'updateStatus'])->whereNumber('id');

    // Memberships — fixed routes must be declared before /memberships/{id}
    Route::get('/memberships', [MembershipController::class, 'index']);
    Route::post('/memberships', [MembershipController::class, 'store']);
    Route::get('/memberships/{id}/sessions', [MembershipController::class, 'sessions'])->whereNumber('id');
    Route::post('/memberships/{id}/sessions/adjustments', [MembershipController::class, 'adjustSessions'])->whereNumber('id');
    Route::get('/memberships/{id}', [MembershipController::class, 'show'])->whereNumber('id');
    Route::patch('/memberships/{id}/status', [MembershipController::class, 'updateStatus'])->whereNumber('id');

    // Membership history of a customer
    Route::get('/customers/{customerId}/memberships', [MembershipController::class, 'history'])
        ->whereNumber('customerId');

    // Payments — fixed routes must be declared before /payments/{id}
    Route::get('/payments', [PaymentController::class, 'index']);
    Route::get('/memberships/{id}/payments', [PaymentController::class, 'byMembership'])->whereNumber('id');
    Route::get('/customers/{customerId}/payments', [PaymentController::class, 'byCustomer'])
        ->whereNumber('customerId');
    Route::get('/payments/{id}', [PaymentController::class, 'show'])->whereNumber('id');

    // Products (per-branch catalog with stock)
    Route::get('/products', [ProductController::class, 'index']);
    Route::post('/products', [ProductController::class, 'store']);
    Route::get('/products/{id}', [ProductController::class, 'show'])->whereNumber('id');
    Route::put('/products/{id}', [ProductController::class, 'update'])->whereNumber('id');
    Route::patch('/products/{id}/status', [ProductController::class, 'updateStatus'])->whereNumber('id');

    // Sales — fixed routes must be declared before /sales/{id}
    Route::get('/sales', [SaleController::class, 'index']);
    Route::post('/sales', [SaleController::class, 'store']);
    Route::get('/sales/{id}', [SaleController::class, 'show'])->whereNumber('id');
    Route::post('/sales/{id}/void', [SaleController::class, 'void'])->whereNumber('id');

    // Attendances — fixed routes must be declared before /attendances/{id}
    Route::post('/attendances/check-in', [AttendanceController::class, 'checkIn']);
    Route::post('/attendances/manual', [AttendanceController::class, 'manual']);
    Route::post('/attendances/guest', [AttendanceController::class, 'guest']);
    Route::get('/attendances/today', [AttendanceController::class, 'today']);
    Route::get('/attendances/summary', [AttendanceController::class, 'summary']);
    Route::get('/attendances/customer/{customerId}', [AttendanceController::class, 'customerHistory'])
        ->whereNumber('customerId');
    Route::get('/attendances', [AttendanceController::class, 'index']);
    Route::get('/attendances/{id}', [AttendanceController::class, 'show'])->whereNumber('id');

    // Reports (read-only aggregations, no {id} routes)
    Route::get('/reports/dashboard', [ReportController::class, 'dashboard']);
    Route::get('/reports/incomes', [ReportController::class, 'incomes']);
    Route::get('/reports/attendances', [ReportController::class, 'attendances']);
    Route::get('/reports/memberships-expiring', [ReportController::class, 'expiringMemberships']);
    Route::get('/reports/products-expiring', [ReportController::class, 'expiringProducts']);
    Route::get('/reports/new-customers', [ReportController::class, 'newCustomers']);
    Route::get('/reports/staff-cash-close', [ReportController::class, 'staffCashClose']);

    // Settings (global configuration, e.g. guest session price)
    Route::get('/settings/{key}', [SettingController::class, 'show']);
    Route::put('/settings/{key}', [SettingController::class, 'update']);

    // Task 01 smoke test
    Route::get('/user', function (Request $request) {
        return $request->user();
    });
});
