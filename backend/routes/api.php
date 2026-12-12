
<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\TenantContextController;

/*
|--------------------------------------------------------------------------
| Public API Routes
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {

    Route::get('/health', function () {
        return response()->json([
            'status' => 'ok',
            'service' => 'risk-management-api',
            'version' => 'v1',
        ]);
    })->name('api.health');


    /*
    |--------------------------------------------------------------------------
    | Authenticated Tenant Routes
    |--------------------------------------------------------------------------
    */

    Route::middleware([
        'auth:sanctum',
        'tenant.context',
    ])
    ->prefix('tenants/{tenant_id}')
    ->group(function () {

        Route::get(
            '/context',
            [TenantContextController::class, 'show']
        )->name('api.tenant.context');

    });

});
