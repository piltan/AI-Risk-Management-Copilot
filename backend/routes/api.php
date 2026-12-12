
<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\V1\TenantContextController;
use App\Http\Controllers\Api\V1\RolePermissionController;
use App\Http\Controllers\Api\V1\TenantRoleController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| API Version: v1
| Authentication: Laravel Sanctum
| Multi-tenancy: Tenant Context Middleware
| Authorization: Tenant Permission Middleware
|
*/

/*
|--------------------------------------------------------------------------
| Public Routes
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {

    Route::get('/health', function () {

        return response()->json([
            'status' => 'ok',
            'service' => 'AI-Powered Risk Management System',
            'version' => '1.0.0',
        ]);

    })->name('api.v1.health');

});


/*
|--------------------------------------------------------------------------
| Authenticated Tenant Routes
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

        Route::get('/context', [
            TenantContextController::class,
            'show',
        ])->name('tenants.context.show');


        /*
        |--------------------------------------------------------------------------
        | Role Permissions - Read
        |--------------------------------------------------------------------------
        */

        Route::middleware([
            'tenant.permission:role.view',
        ])->group(function () {

            Route::get('/roles/{role_id}/permissions', [
                RolePermissionController::class,
                'index',
            ])->name('tenants.roles.permissions.index');

        });


        /*
        |--------------------------------------------------------------------------
        | Role Permissions - Manage
        |--------------------------------------------------------------------------
        */

        Route::middleware([
            'tenant.permission:role.assign_permissions',
        ])->group(function () {

            /*
             * Grant permissions
             */
            Route::post('/roles/{role_id}/permissions', [
                RolePermissionController::class,
                'store',
            ])->name('tenants.roles.permissions.store');


            /*
             * Revoke permissions
             */
            Route::delete('/roles/{role_id}/permissions', [
                RolePermissionController::class,
                'destroy',
            ])->name('tenants.roles.permissions.destroy');

        });


        /*
        |--------------------------------------------------------------------------
        | Tenant Member Role Management
        |--------------------------------------------------------------------------
        */

        Route::middleware([
            'tenant.permission:user.manage',
        ])->group(function () {

            Route::put(
                '/members/{membership_id}/role',
                [TenantRoleController::class, 'store']
            )->name('tenants.members.role.update');

        });

    });
