
<?php

return [

    /*
    |--------------------------------------------------------------------------
    | AI Risk Management Service
    |--------------------------------------------------------------------------
    |
    | Laravel communicates with the independent FastAPI service.
    | The browser must never call this service directly.
    |
    */

    'risk_service' => [

        'url' => rtrim(
            (string) env(
                'AI_SERVICE_URL',
                'http://127.0.0.1:8100'
            ),
            '/'
        ),

        'token' => env('AI_SERVICE_TOKEN'),

        'timeout' => (int) env(
            'AI_SERVICE_TIMEOUT',
            70
        ),

        'connect_timeout' => (int) env(
            'AI_SERVICE_CONNECT_TIMEOUT',
            10
        ),

    ],

];
