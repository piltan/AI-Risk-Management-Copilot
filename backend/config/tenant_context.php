
<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Tenant Context HMAC Secret
    |--------------------------------------------------------------------------
    |
    | Base64-encoded secret.
    | Minimum decoded length: 32 bytes.
    |
    | This value must match the secret stored in:
    | public.aprm_context_secrets
    |
    | Never commit the actual secret to Git.
    |
    */

    'secret_base64' => env('TENANT_CONTEXT_SECRET'),

];
