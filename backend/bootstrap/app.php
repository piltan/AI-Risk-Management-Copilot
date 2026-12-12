
<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))

    /*
    |--------------------------------------------------------------------------
    | Routing Configuration
    |--------------------------------------------------------------------------
    */

    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )

    /*
    |--------------------------------------------------------------------------
    | Middleware Configuration
    |--------------------------------------------------------------------------
    */

    ->withMiddleware(function (Middleware $middleware): void {

        /*
         * Custom Middleware Aliases
         */

        $middleware->alias([

            /*
             * Establish authenticated tenant context
             * and PostgreSQL RLS session context.
             */

            'tenant.context' =>
                \App\Http\Middleware\EstablishTenantContext::class,

        ]);

    })

    /*
    |--------------------------------------------------------------------------
    | Exception Configuration
    |--------------------------------------------------------------------------
    */

    ->withExceptions(function (Exceptions $exceptions): void {

        /*
         * Laravel default exception handling is retained.
         *
         * API-specific exception formatting will be
         * configured in a later development stage.
         */

    })

    ->create();
