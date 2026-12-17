
<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

use App\Http\Middleware\EstablishTenantContext;
use App\Http\Middleware\EnsureTenantPermission;

return Application::configure(basePath: dirname(__DIR__))

    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        health: '/up',
    )

    ->withMiddleware(function (Middleware $middleware): void {

        /*
         * Enable Sanctum Stateful API authentication
         * for first-party SPA requests.
         */
        $middleware->statefulApi();

        /*
         * Tenant Security Middleware Aliases
         */
        $middleware->alias([

            /*
             * Establish and validate signed tenant context.
             */
            'tenant.context' =>
                EstablishTenantContext::class,

            /*
             * Enforce tenant-specific RBAC permissions.
             */
            'tenant.permission' =>
                EnsureTenantPermission::class,

        ]);

    })

    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })

    ->create();
