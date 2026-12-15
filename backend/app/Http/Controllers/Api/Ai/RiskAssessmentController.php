
<?php

namespace App\Http\Controllers\Api\Ai;

use App\Http\Controllers\Controller;
use App\Services\AI\RiskAssessmentClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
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
        /*
         * 1. Normalize user input.
         */

        $request->merge([
            'description' => is_string($request->input('description'))
                ? trim($request->input('description'))
                : $request->input('description'),

            'context' => is_string($request->input('context'))
                ? trim($request->input('context'))
                : $request->input('context'),
        ]);

        /*
         * 2. Validate incoming request.
         */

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
                'string',
                'in:fa,en',
            ],
        ]);

        /*
         * 3. Build AI service payload.
         */

        $payload = [
            'description' => $validated['description'],

            'context' => $validated['context'] ?? '',

            'locale' => $validated['locale'],
        ];

        try {

            /*
             * 4. Call independent FastAPI service.
             */

            $response = $this->client->assess($payload);

            /*
             * 5. Handle upstream HTTP errors.
             */

            if (!$response->successful()) {

                $status = $response->status();

                report(new RuntimeException(
                    'AI service returned HTTP status: ' . $status
                ));

                if ($status === 422) {
                    return response()->json([
                        'success' => false,
                        'message' => 'AI service rejected the request.',
                    ], 502);
                }

                return response()->json([
                    'success' => false,
                    'message' => 'AI risk assessment is temporarily unavailable.',
                ], 503);
            }

            /*
             * 6. Decode upstream response.
             */

            $result = $response->json();

            if (
                !is_array($result) ||
                ($result['success'] ?? null) !== true ||
                !isset($result['data']) ||
                !is_array($result['data'])
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid response from AI service.',
                ], 502);
            }

            /*
             * 7. Validate AI result structure.
             */

            $dataValidator = Validator::make(
                $result['data'],
                [
                    'title' => [
                        'required',
                        'string',
                        'min:1',
                        'max:255',
                    ],

                    'description' => [
                        'required',
                        'string',
                        'min:1',
                        'max:10000',
                    ],

                    'category' => [
                        'required',
                        'string',
                        'regex:/\A[a-z][a-z0-9_]*\z/',
                        'max:100',
                    ],

                    'context' => [
                        'required',
                        'string',
                        'max:10000',
                    ],

                    'cause' => [
                        'required',
                        'string',
                        'max:10000',
                    ],

                    'consequence' => [
                        'required',
                        'string',
                        'max:10000',
                    ],

                    'likelihood' => [
                        'required',
                        'integer',
                        'between:1,5',
                    ],

                    'impact' => [
                        'required',
                        'integer',
                        'between:1,5',
                    ],

                    'existingControls' => [
                        'required',
                        'string',
                        'max:10000',
                    ],

                    'recommendedControls' => [
                        'required',
                        'array',
                        'min:1',
                        'max:15',
                    ],

                    'recommendedControls.*' => [
                        'required',
                        'string',
                        'min:1',
                        'max:2000',
                    ],

                    'treatmentPlan' => [
                        'required',
                        'string',
                        'max:10000',
                    ],

                    'response' => [
                        'required',
                        'in:avoid,mitigate,transfer,accept',
                    ],

                    'confidence' => [
                        'required',
                        'numeric',
                        'between:0,100',
                    ],

                    'assumptions' => [
                        'required',
                        'array',
                        'max:15',
                    ],

                    'assumptions.*' => [
                        'required',
                        'string',
                        'max:2000',
                    ],
                ]
            );

            if ($dataValidator->fails()) {

                report(new RuntimeException(
                    'AI service returned an invalid response structure.'
                ));

                return response()->json([
                    'success' => false,
                    'message' => 'Invalid response from AI service.',
                ], 502);
            }

            /*
             * 8. Return validated response.
             */

            return response()->json([
                'success' => true,
                'data' => $dataValidator->validated(),
            ]);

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
