
<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\V1\TenantContextController;
use App\Http\Controllers\Api\V1\RolePermissionController;
use App\Http\Controllers\Api\V1\TenantRoleController;
use App\Http\Controllers\Api\V1\TenantMembershipController;

/*
|--------------------------------------------------------------------------
| API Health Check
|--------------------------------------------------------------------------
*/

Route::get('/v1/health', function () {
    return response()->json([
        'status' => 'ok',
        'service' => 'AI-Powered Risk Management System',
        'version' => '1.0.0',
    ]);
})->name('api.health');


/*
|--------------------------------------------------------------------------
| Version 1 API
|--------------------------------------------------------------------------
*/

Route::middleware([
    'auth:sanctum',
    'tenant.context',
])
    ->prefix('v1/tenants/{tenant_id}')
    ->group(function () {

        /*
        |--------------------------------------------------------------------------
        | Tenant Context
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/context',
            [TenantContextController::class, 'show']
        )->name('tenants.context.show');


        /*
        |--------------------------------------------------------------------------
        | Role Permissions
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/roles/{role_id}/permissions',
            [RolePermissionController::class, 'index']
        )
            ->middleware('tenant.permission:role.view')
            ->name('tenants.roles.permissions.index');


        Route::post(
            '/roles/{role_id}/permissions',
            [RolePermissionController::class, 'store']
        )
            ->middleware('tenant.permission:role.assign_permissions')
            ->name('tenants.roles.permissions.store');


        Route::delete(
            '/roles/{role_id}/permissions',
            [RolePermissionController::class, 'destroy']
        )
            ->middleware('tenant.permission:role.assign_permissions')
            ->name('tenants.roles.permissions.destroy');


        /*
        |--------------------------------------------------------------------------
        | Tenant Membership Management
        |--------------------------------------------------------------------------
        */

        Route::middleware([
            'tenant.permission:user.manage',
        ])->group(function () {

            /*
             * Assign or change a member's role
             */

            Route::put(
                '/members/{membership_id}/role',
                [TenantRoleController::class, 'store']
            )->name('tenants.members.role.update');


            /*
             * Revoke a member's membership
             */

            Route::delete(
                '/members/{membership_id}',
                [TenantMembershipController::class, 'destroy']
            )->name('tenants.members.destroy');

        });

    });
