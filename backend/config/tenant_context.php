
<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Tenant Context Secret
    |--------------------------------------------------------------------------
    |
    | A base64-encoded secret containing at least 32 random bytes.
    | Never commit the actual secret to Git.
    |
    */

    'secret' => env('TENANT_CONTEXT_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | Signed Context Time To Live
    |--------------------------------------------------------------------------
    */

    'ttl' => (int) env('TENANT_CONTEXT_TTL', 240),

];
