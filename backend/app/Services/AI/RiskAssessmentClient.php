
<?php

namespace App\Services\AI;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class RiskAssessmentClient
{
    /**
     * Send a risk assessment request to the AI service.
     *
     * @throws ConnectionException
     * @throws RuntimeException
     */
    public function assess(array $payload): Response
    {
        /*
         * 1. Load service configuration.
         */

        $baseUrl = rtrim(
            (string) config('ai.risk_service.url'),
            '/'
        );

        $token = (string) config(
            'ai.risk_service.token'
        );

        $timeout = (int) config(
            'ai.risk_service.timeout',
            70
        );

        $connectTimeout = (int) config(
            'ai.risk_service.connect_timeout',
            10
        );

        /*
         * 2. Validate configuration.
         */

        if (
            $baseUrl === '' ||
            $token === '' ||
            !filter_var($baseUrl, FILTER_VALIDATE_URL)
        ) {
            throw new RuntimeException(
                'AI service configuration is incomplete or invalid.'
            );
        }

        if (
            $timeout < 1 ||
            $connectTimeout < 1 ||
            $connectTimeout > $timeout
        ) {
            throw new RuntimeException(
                'AI service timeout configuration is invalid.'
            );
        }

        /*
         * 3. Send authenticated request.
         */

        return Http::baseUrl($baseUrl)
            ->connectTimeout($connectTimeout)
            ->timeout($timeout)
            ->withHeaders([
                'X-Service-Token' => $token,
            ])
            ->acceptJson()
            ->asJson()
            ->post(
                '/api/v1/risk-assessment',
                $payload
            );
    }
}
