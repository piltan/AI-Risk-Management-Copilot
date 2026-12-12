
<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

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
        'resolve.tenant',
        'tenant.context',
    ])
    ->prefix('tenants/{tenant_id}')
    ->group(function () {

        /*
        |--------------------------------------------------------------------------
        | Tenant Context
        |--------------------------------------------------------------------------
        */

        Route::get('/context', function (Request $request) {

            return response()->json([
                'tenant_id' => $request->attributes->get(
                    'tenant_id'
                ),

                'membership_id' => $request->attributes->get(
                    'tenant_membership_id'
                ),

                'role' => $request->attributes->get(
                    'tenant_role'
                ),
            ]);

        })->name('api.tenant.context');

    });

});
