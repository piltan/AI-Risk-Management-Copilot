
<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\V1\MyTenantController;
use App\Http\Controllers\Api\V1\TenantContextController;
use App\Http\Controllers\Api\V1\RolePermissionController;
use App\Http\Controllers\Api\V1\RolePermissionAssignmentController;
use App\Http\Controllers\Api\V1\RolePermissionBulkAssignmentController;
use App\Http\Controllers\Api\V1\RolePermissionAssignmentPreviewController;
use App\Http\Controllers\Api\V1\RolePermissionAuditController;
use App\Http\Controllers\Api\V1\RolePermissionAuditDashboardController;
use App\Http\Controllers\Api\V1\RolePermissionHistoricalStateController;
use App\Http\Controllers\Api\V1\PermissionCatalogController;
use App\Http\Controllers\Api\V1\TenantRoleController;
use App\Http\Controllers\Api\V1\RiskController;
use App\Http\Controllers\Api\V1\AssetController;
use App\Http\Controllers\Api\V1\AssetRiskLinkController;
use App\Http\Controllers\Api\V1\SecurityControlController;
use App\Http\Controllers\Api\V1\SecurityControlAssessmentController;
use App\Http\Controllers\Api\V1\SecurityControlDashboardController;
use App\Http\Controllers\Api\V1\SecurityControlAttentionController;
use App\Http\Controllers\Api\V1\EnterpriseRiskDashboardController;
use App\Http\Controllers\Api\V1\CorrectiveActionController;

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
| Authenticated User - Tenant Discovery
|--------------------------------------------------------------------------
|
| This route must remain outside tenant.context because the user
| has not selected a tenant yet.
|
*/

Route::middleware('auth:sanctum')
    ->get(
        '/v1/my/tenants',
        [MyTenantController::class, 'index']
    )
    ->name('api.my.tenants.index');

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
        | Permission Catalog
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/permission-catalog',
            [PermissionCatalogController::class, 'index']
        )
            ->middleware('tenant.permission:permission.catalog.view')
            ->name('tenants.permission-catalog.index');

        /*
        |--------------------------------------------------------------------------
        | AI Risk Assessment
        |--------------------------------------------------------------------------
        */

        Route::middleware('tenant.permission:ai.risk.assess')
            ->group(function () {

                Route::post(
                    '/ai/risk-assessment',
                    RiskAssessmentController::class
                )->name('tenants.ai.risk.assessment');

                Route::get(
                    '/ai/risk-assessment/{analysis_id}',
                    RiskAssessmentStatusController::class
                )->name('tenants.ai.risk.assessment.status');
            });

        /*
        |--------------------------------------------------------------------------
        | Enterprise Risk Dashboard
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/risks/dashboard',
            EnterpriseRiskDashboardController::class
        )
            ->middleware('tenant.permission:risk.view')
            ->name('tenants.risks.dashboard');

        /*
        |--------------------------------------------------------------------------
        | Risk Register
        |--------------------------------------------------------------------------
        */

        Route::middleware('tenant.permission:risk.view')
            ->group(function () {

                Route::get(
                    '/risks',
                    [RiskController::class, 'index']
                )->name('tenants.risks.index');

                Route::get(
                    '/risks/{risk_id}',
                    [RiskController::class, 'show']
                )->name('tenants.risks.show');
            });

        Route::post(
            '/risks',
            [RiskController::class, 'store']
        )
            ->middleware('tenant.permission:risk.create')
            ->name('tenants.risks.store');

        Route::put(
            '/risks/{risk_id}',
            [RiskController::class, 'update']
        )
            ->middleware('tenant.permission:risk.update')
            ->name('tenants.risks.update');

        Route::patch(
            '/risks/{risk_id}/owner',
            [RiskController::class, 'assignOwner']
        )
            ->middleware('tenant.permission:risk.assign')
            ->name('tenants.risks.assign-owner');

        Route::delete(
            '/risks/{risk_id}',
            [RiskController::class, 'destroy']
        )
            ->middleware('tenant.permission:risk.delete')
            ->name('tenants.risks.destroy');

        /*
        |--------------------------------------------------------------------------
        | Asset Management
        |--------------------------------------------------------------------------
        */

        Route::middleware('tenant.permission:assets.view')
            ->group(function () {

                Route::get(
                    '/assets',
                    [AssetController::class, 'index']
                )->name('tenants.assets.index');

                Route::get(
                    '/assets/{asset_id}',
                    [AssetController::class, 'show']
                )->name('tenants.assets.show');

                Route::get(
                    '/assets/{asset_id}/risk-links',
                    [AssetRiskLinkController::class, 'indexForAsset']
                )->name('tenants.assets.risk-links.index');
            });

        Route::post(
            '/assets',
            [AssetController::class, 'store']
        )
            ->middleware('tenant.permission:assets.create')
            ->name('tenants.assets.store');

        Route::put(
            '/assets/{asset_id}',
            [AssetController::class, 'update']
        )
            ->middleware('tenant.permission:assets.update')
            ->name('tenants.assets.update');

        Route::patch(
            '/assets/{asset_id}/status',
            [AssetController::class, 'changeStatus']
        )
            ->middleware('tenant.permission:assets.update')
            ->name('tenants.assets.change-status');

        /*
        |--------------------------------------------------------------------------
        | Asset-Risk Mapping
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/risks/{risk_id}/asset-links',
            [AssetRiskLinkController::class, 'indexForRisk']
        )
            ->middleware('tenant.permission:risk.view')
            ->name('tenants.risks.asset-links.index');

        Route::post(
            '/assets/{asset_id}/risk-links',
            [AssetRiskLinkController::class, 'store']
        )
            ->middleware('tenant.permission:assets.update')
            ->name('tenants.assets.risk-links.store');

        Route::delete(
            '/asset-risk-links/{link_id}',
            [AssetRiskLinkController::class, 'destroy']
        )
            ->middleware('tenant.permission:assets.update')
            ->name('tenants.asset-risk-links.destroy');

        /*
        |--------------------------------------------------------------------------
        | Security Controls
        |--------------------------------------------------------------------------
        */

        Route::middleware('tenant.permission:securitycontrols.view')
            ->group(function () {

                Route::get(
                    '/security-controls',
                    [SecurityControlController::class, 'index']
                )->name('tenants.security-controls.index');

                Route::get(
                    '/security-controls/dashboard',
                    SecurityControlDashboardController::class
                )->name('tenants.security-controls.dashboard');

                Route::get(
                    '/security-controls/attention',
                    [SecurityControlAttentionController::class, 'index']
                )->name('tenants.security-controls.attention');

                Route::get(
                    '/security-controls/{control_id}',
                    [SecurityControlController::class, 'show']
                )->name('tenants.security-controls.show');

                /*
                |--------------------------------------------------------------------------
                | Security Control Assessment History
                |--------------------------------------------------------------------------
                */

                Route::get(
                    '/security-controls/{control_id}/assessments',
                    [SecurityControlAssessmentController::class, 'index']
                )->name('tenants.security-controls.assessments.index');

                Route::get(
                    '/security-control-assessments/{assessment_id}',
                    [SecurityControlAssessmentController::class, 'show']
                )->name('tenants.security-control-assessments.show');
            });

        Route::post(
            '/security-controls',
            [SecurityControlController::class, 'store']
        )
            ->middleware('tenant.permission:securitycontrols.create')
            ->name('tenants.security-controls.store');

        Route::put(
            '/security-controls/{control_id}',
            [SecurityControlController::class, 'update']
        )
            ->middleware('tenant.permission:securitycontrols.update')
            ->name('tenants.security-controls.update');

        Route::patch(
            '/security-controls/{control_id}/status',
            [SecurityControlController::class, 'changeStatus']
        )
            ->middleware('tenant.permission:securitycontrols.update')
            ->name('tenants.security-controls.change-status');

        /*
        |--------------------------------------------------------------------------
        | Security Control Assessment Operations
        |--------------------------------------------------------------------------
        */

        Route::post(
            '/security-controls/{control_id}/assessments',
            [SecurityControlAssessmentController::class, 'store']
        )
            ->middleware('tenant.permission:securitycontrols.create')
            ->name('tenants.security-controls.assessments.store');

        Route::post(
            '/security-control-assessments/{assessment_id}/complete',
            [SecurityControlAssessmentController::class, 'complete']
        )
            ->middleware('tenant.permission:securitycontrols.update')
            ->name('tenants.security-control-assessments.complete');

        Route::post(
            '/security-control-assessments/{assessment_id}/cancel',
            [SecurityControlAssessmentController::class, 'cancel']
        )
            ->middleware('tenant.permission:securitycontrols.update')
            ->name('tenants.security-control-assessments.cancel');

        /*
        |--------------------------------------------------------------------------
        | Corrective Action Management
        |--------------------------------------------------------------------------
        */

        Route::prefix('corrective-actions')
            ->name('tenants.corrective-actions.')
            ->group(function () {

                Route::get(
                    '/',
                    [CorrectiveActionController::class, 'index']
                )
                    ->middleware('tenant.permission:correctiveactions.view')
                    ->name('index');

                Route::post(
                    '/',
                    [CorrectiveActionController::class, 'store']
                )
                    ->middleware('tenant.permission:correctiveactions.create')
                    ->name('store');

                Route::get(
                    '/{action_id}',
                    [CorrectiveActionController::class, 'show']
                )
                    ->middleware('tenant.permission:correctiveactions.view')
                    ->name('show');

                Route::post(
                    '/{action_id}/assign',
                    [CorrectiveActionController::class, 'assign']
                )
                    ->middleware('tenant.permission:correctiveactions.assign')
                    ->name('assign');

                Route::post(
                    '/{action_id}/start',
                    [CorrectiveActionController::class, 'start']
                )
                    ->middleware('tenant.permission:correctiveactions.update')
                    ->name('start');

                Route::post(
                    '/{action_id}/complete',
                    [CorrectiveActionController::class, 'complete']
                )
                    ->middleware('tenant.permission:correctiveactions.update')
                    ->name('complete');

                Route::post(
                    '/{action_id}/verify',
                    [CorrectiveActionController::class, 'verify']
                )
                    ->middleware('tenant.permission:correctiveactions.verify')
                    ->name('verify');

                Route::post(
                    '/{action_id}/close',
                    [CorrectiveActionController::class, 'close']
                )
                    ->middleware('tenant.permission:correctiveactions.close')
                    ->name('close');

                Route::post(
                    '/{action_id}/cancel',
                    [CorrectiveActionController::class, 'cancel']
                )
                    ->middleware('tenant.permission:correctiveactions.update')
                    ->name('cancel');
            });

        /*
        |--------------------------------------------------------------------------
        | Role Permissions Management
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/roles/{role_id}/permissions',
            [RolePermissionController::class, 'index']
        )
            ->middleware('tenant.permission:role.permissions.view')
            ->name('tenants.roles.permissions.index');

        Route::get(
            '/roles/{role_id}/permissions/historical-state',
            [RolePermissionHistoricalStateController::class, 'show']
        )
            ->middleware('tenant.permission:role.audit.view')
            ->name('tenants.roles.permissions.historical-state');

        Route::get(
            '/roles/{role_id}/permission-assignment-catalog',
            [RolePermissionAssignmentController::class, 'index']
        )
            ->middleware('tenant.permission:role.permissions.view')
            ->name('tenants.roles.permission-assignment-catalog');

        Route::post(
            '/roles/{role_id}/permissions/preview',
            [RolePermissionAssignmentPreviewController::class, 'store']
        )
            ->middleware('tenant.permission:role.permissions.view')
            ->name('tenants.roles.permissions.preview');

        Route::post(
            '/roles/{role_id}/permissions/bulk',
            [RolePermissionBulkAssignmentController::class, 'store']
        )
            ->middleware('tenant.permission:role.assign_permissions')
            ->name('tenants.roles.permissions.bulk');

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
        | Role Permission Audit
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/role-permission-audits/dashboard',
            RolePermissionAuditDashboardController::class
        )
            ->middleware('tenant.permission:role.audit.view')
            ->name('tenants.role-permission-audits.dashboard');

        Route::get(
            '/role-permission-audits',
            [RolePermissionAuditController::class, 'index']
        )
            ->middleware('tenant.permission:role.audit.view')
            ->name('tenants.role-permission-audits.index');

        /*
        |--------------------------------------------------------------------------
        | Tenant Roles
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/roles',
            [TenantRoleController::class, 'index']
        )->name('tenants.roles.index');
    });
