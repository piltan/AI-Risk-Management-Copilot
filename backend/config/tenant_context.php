
<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Signed Tenant Context
    |--------------------------------------------------------------------------
    */

    'secret' => env('TENANT_CONTEXT_SECRET'),

    /*
    | Context lifetime in seconds.
    */

    'ttl' => 240,

];
