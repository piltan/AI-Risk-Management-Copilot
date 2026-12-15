
<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\V1\TenantContextController;
use App\Http\Controllers\Api\V1\RolePermissionController;
use App\Http\Controllers\Api\V1\TenantRoleController;
use App\Http\Controllers\Api\V1\TenantMembershipController;

use App\Http\Controllers\Api\Ai\RiskAssessmentController;


/*
|--------------------------------------------------------------------------
| API Health Check
|--------------------------------------------------------------------------
|
| Public endpoint.
| Does not require authentication or tenant context.
|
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
| AI Risk Assessment
|--------------------------------------------------------------------------
|
| Security execution order:
|
| 1. auth:sanctum
| 2. tenant.context
| 3. tenant.permission
| 4. RiskAssessmentController
|
| Laravel acts as the secure gateway between the frontend
| and the independent FastAPI AI service.
|
*/

Route::middleware([
    'auth:sanctum',
    'tenant.context',
    'tenant.permission:ai.risk.assess',
])->post(
    '/ai/risk-assessment',
    RiskAssessmentController::class
)->name('ai.risk.assessment');


/*
|--------------------------------------------------------------------------
| Version 1 - Tenant Protected API
|--------------------------------------------------------------------------
|
| Security execution order:
|
| 1. auth:sanctum
| 2. tenant.context
| 3. tenant.permission (where required)
| 4. Controller
|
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
        | Role Permission Management
        |--------------------------------------------------------------------------
        */

        Route::prefix('roles/{role_id}')
            ->group(function () {

                Route::get(
                    '/permissions',
                    [RolePermissionController::class, 'index']
                )
                    ->middleware('tenant.permission:role.view')
                    ->name('tenants.roles.permissions.index');

                Route::post(
                    '/permissions',
                    [RolePermissionController::class, 'store']
                )
                    ->middleware(
                        'tenant.permission:role.assign_permissions'
                    )
                    ->name('tenants.roles.permissions.store');

                Route::delete(
                    '/permissions',
                    [RolePermissionController::class, 'destroy']
                )
                    ->middleware(
                        'tenant.permission:role.assign_permissions'
                    )
                    ->name('tenants.roles.permissions.destroy');

            });


        /*
        |--------------------------------------------------------------------------
        | Tenant Membership Management
        |--------------------------------------------------------------------------
        */

        Route::prefix('members')
            ->middleware([
                'tenant.permission:user.manage',
            ])
            ->group(function () {

                /*
                 * Invite a user.
                 */

                Route::post(
                    '/invitations',
                    [TenantMembershipController::class, 'invite']
                )->name('tenants.members.invite');


                /*
                 * Activate an invited membership.
                 */

                Route::post(
                    '/{membership_id}/activate',
                    [TenantMembershipController::class, 'activate']
                )->name('tenants.members.activate');


                /*
                 * Reinvite a revoked or expired membership.
                 */

                Route::post(
                    '/{membership_id}/reinvite',
                    [TenantMembershipController::class, 'reinvite']
                )->name('tenants.members.reinvite');


                /*
                 * Reactivate a suspended membership.
                 */

                Route::post(
                    '/{membership_id}/reactivate',
                    [TenantMembershipController::class, 'reactivate']
                )->name('tenants.members.reactivate');


                /*
                 * Suspend an active membership.
                 */

                Route::post(
                    '/{membership_id}/suspend',
                    [TenantMembershipController::class, 'suspend']
                )->name('tenants.members.suspend');


                /*
                 * Assign or change a member's role.
                 */

                Route::put(
                    '/{membership_id}/role',
                    [TenantRoleController::class, 'store']
                )->name('tenants.members.role.update');


                /*
                 * Revoke a member's membership.
                 */

                Route::delete(
                    '/{membership_id}',
                    [TenantMembershipController::class, 'destroy']
                )->name('tenants.members.destroy');

            });

    });
