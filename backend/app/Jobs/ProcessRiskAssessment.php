
<?php

namespace App\Jobs;

use App\Models\AiRiskAnalysis;
use App\Services\AI\RiskAnalysisValidator;
use App\Services\AI\RiskAssessmentClient;
use App\Services\Tenant\TenantContextRunner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;
use Throwable;

class ProcessRiskAssessment implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 90;

    public int $tries = 3;

    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly string $analysisId,
        public readonly string $tenantId,
        public readonly string $userId
    ) {
        $this->onQueue('ai');
    }

    public function handle(
        TenantContextRunner $tenantContextRunner,
        RiskAssessmentClient $client,
        RiskAnalysisValidator $validator
    ): void {
        /*
         * Step 1:
         * Revalidate tenant membership and permission.
         * Mark the analysis as processing.
         *
         * The callback contains database operations only.
         */
        $input = $tenantContextRunner->run(
            $this->tenantId,
            $this->userId,
            'ai.risk.assess',
            function () {
                $analysis = AiRiskAnalysis::query()
                    ->where('id', $this->analysisId)
                    ->where('tenant_id', $this->tenantId)
                    ->where('requested_by', $this->userId)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($analysis->status === 'completed') {
                    return null;
                }

                if ($analysis->status === 'failed') {
                    return null;
                }

                $analysis->update([
                    'status' => 'processing',
                    'started_at' => now(),
                    'error_code' => null,
                ]);

                return $analysis->input;
            }
        );

        if ($input === null) {
            return;
        }

        /*
         * Step 2:
         * Call the AI service outside any database transaction.
         */
        $response = $client->assess($input);

        if (!$response->successful()) {
            throw new RuntimeException(
                'AI risk assessment service returned an unsuccessful response.'
            );
        }

        $responseData = $response->json('data');

        if (!is_array($responseData)) {
            throw new RuntimeException(
                'AI risk assessment response is invalid.'
            );
        }

        $validatedResult = $validator->validate($responseData);

        /*
         * Step 3:
         * Revalidate permission and persist the result.
         */
        $tenantContextRunner->run(
            $this->tenantId,
            $this->userId,
            'ai.risk.assess',
            function () use ($validatedResult) {
                $analysis = AiRiskAnalysis::query()
                    ->where('id', $this->analysisId)
                    ->where('tenant_id', $this->tenantId)
                    ->where('requested_by', $this->userId)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($analysis->status !== 'processing') {
                    throw new RuntimeException(
                        'Analysis is no longer in processing state.'
                    );
                }

                $analysis->update([
                    'status' => 'completed',
                    'result' => $validatedResult,
                    'error_code' => null,
                    'completed_at' => now(),
                ]);
            }
        );
    }

    /**
     * Handle a job that exhausted its retry attempts.
     */
    public function failed(?Throwable $exception): void
    {
        try {
            app(TenantContextRunner::class)->run(
                $this->tenantId,
                $this->userId,
                'ai.risk.assess',
                function () {
                    AiRiskAnalysis::query()
                        ->where('id', $this->analysisId)
                        ->where('tenant_id', $this->tenantId)
                        ->where('requested_by', $this->userId)
                        ->whereIn('status', ['queued', 'processing'])
                        ->update([
                            'status' => 'failed',
                            'error_code' => 'AI_ANALYSIS_FAILED',
                            'completed_at' => now(),
                        ]);
                }
            );
        } catch (Throwable $failure) {
            /*
             * Do not expose internal exception details.
             * If permission has been revoked, the worker must not
             * bypass authorization merely to update the analysis.
             */
        }
    }
}
