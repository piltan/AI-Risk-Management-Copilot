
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
         * Atomically claim a queued analysis.
         *
         * Only queued records can be claimed.
         * This prevents concurrent duplicate processing.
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

                if ($analysis->status !== 'queued') {
                    return null;
                }

                $analysis->update([
                    'status' => 'processing',
                    'started_at' => now(),
                    'completed_at' => null,
                    'error_code' => null,
                ]);

                return $analysis->input;
            }
        );

        if ($input === null) {
            return;
        }

        try {
            /*
             * Step 2:
             * Call the AI service outside the database transaction.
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

            /*
             * Step 3:
             * Validate untrusted AI output.
             */

            $validatedResult = $validator->validate($responseData);

            /*
             * Step 4:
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

        } catch (Throwable $exception) {

            /*
             * Step 5:
             * Requeue a failed attempt only if the user still
             * has a valid tenant context and permission.
             *
             * Never bypass authorization to update the record.
             */

            try {
                $tenantContextRunner->run(
                    $this->tenantId,
                    $this->userId,
                    'ai.risk.assess',
                    function () {
                        AiRiskAnalysis::query()
                            ->where('id', $this->analysisId)
                            ->where('tenant_id', $this->tenantId)
                            ->where('requested_by', $this->userId)
                            ->where('status', 'processing')
                            ->update([
                                'status' => 'queued',
                                'started_at' => null,
                                'error_code' => null,
                            ]);
                    }
                );
            } catch (Throwable $requeueFailure) {
                /*
                 * Do not bypass RLS or permission checks.
                 * The original exception remains the job failure.
                 */
            }

            throw $exception;
        }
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
             * Never bypass tenant authorization or RLS.
             * A separate audited system-level failure transition
             * is required if the user's permission has been revoked.
             */
        }
    }
}
