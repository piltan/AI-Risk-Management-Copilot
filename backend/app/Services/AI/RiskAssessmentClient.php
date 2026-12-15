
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
        $baseUrl = rtrim(
            (string) config('ai.risk_service.url'),
            '/'
        );

        $token = (string) config('ai.risk_service.token');

        $timeout = (int) config(
            'ai.risk_service.timeout',
            70
        );

        if ($baseUrl === '' || $token === '') {
            throw new RuntimeException(
                'AI service configuration is incomplete.'
            );
        }

        return Http::baseUrl($baseUrl)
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
