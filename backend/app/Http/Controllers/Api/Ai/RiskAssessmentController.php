
<?php

namespace App\Http\Controllers\Api\Ai;

use App\Http\Controllers\Controller;
use App\Services\AI\RiskAssessmentClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class RiskAssessmentController extends Controller
{
    public function __construct(
        private readonly RiskAssessmentClient $client
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'description' => [
                'required',
                'string',
                'min:10',
                'max:10000',
            ],

            'context' => [
                'nullable',
                'string',
                'max:10000',
            ],

            'locale' => [
                'required',
                'in:fa,en',
            ],
        ]);

        $payload = [
            'description' => trim(
                $validated['description']
            ),

            'context' => trim(
                $validated['context'] ?? ''
            ),

            'locale' => $validated['locale'],
        ];

        try {
            $response = $this->client->assess($payload);

            if (!$response->successful()) {
                $status = $response->status();

                if ($status === 422) {
                    return response()->json([
                        'success' => false,
                        'message' => 'The AI service rejected the request.',
                    ], 422);
                }

                return response()->json([
                    'success' => false,
                    'message' => 'AI risk assessment is temporarily unavailable.',
                ], 503);
            }

            $result = $response->json();

            if (
                !is_array($result) ||
                !isset($result['success'], $result['data']) ||
                $result['success'] !== true ||
                !is_array($result['data'])
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid response from AI service.',
                ], 502);
            }

            return response()->json($result);

        } catch (ConnectionException $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'AI service connection failed.',
            ], 503);

        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'AI service configuration error.',
            ], 503);

        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'An unexpected error occurred.',
            ], 500);
        }
    }
}
