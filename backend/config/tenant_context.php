
<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Tenant Context Security
    |--------------------------------------------------------------------------
    |
    | The HMAC secret is loaded from the backend/.env file.
    | Never commit the actual secret to Git.
    |
    */

    'secret_base64' => env('TENANT_CONTEXT_SECRET'),

];
