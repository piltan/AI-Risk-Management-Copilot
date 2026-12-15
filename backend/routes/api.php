
<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\V1\TenantContextController;
use App\Http\Controllers\Api\V1\RolePermissionController;
use App\Http\Controllers\Api\V1\TenantRoleController;
use App\Http\Controllers\Api\V1\TenantMembershipController;

use App\Http\Controllers\Api\Ai\RiskAssessmentController;
use App\Http\Controllers\Api\Ai\RiskAssessmentStatusController;

/*
|--------------------------------------------------------------------------
| API Health
|--------------------------------------------------------------------------
*/

Route::get('/v1/health', function () {
    return response()->json([
        'success' => true,
        'service' => 'api',
        'status' => 'healthy',
    ]);
})->name('api.health');


/*
|--------------------------------------------------------------------------
| Tenant Scoped API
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
        | AI Risk Assessment
        |--------------------------------------------------------------------------
        */

        Route::middleware('tenant.permission:ai.risk.assess')
            ->group(function () {

                // Submit a new risk assessment request.
                Route::post(
                    '/ai/risk-assessment',
                    RiskAssessmentController::class
                )->name('tenants.ai.risk.assessment');

                // Retrieve assessment status and completed result.
                Route::get(
                    '/ai/risk-assessment/{analysis_id}',
                    RiskAssessmentStatusController::class
                )->name('tenants.ai.risk.assessment.status');

            });


        /*
        |--------------------------------------------------------------------------
        | Role Permissions
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/permissions',
            [RolePermissionController::class, 'index']
        )->name('tenants.permissions.index');


        /*
        |--------------------------------------------------------------------------
        | Tenant Roles
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/roles',
            [TenantRoleController::class, 'index']
        )->name('tenants.roles.index');


        /*
        |--------------------------------------------------------------------------
        | Tenant Memberships
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/memberships',
            [TenantMembershipController::class, 'index']
        )->name('tenants.memberships.index');

    });
