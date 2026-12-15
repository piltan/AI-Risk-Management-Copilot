
<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RiskAnalysisValidator
{
    /**
     * Validate and normalize the AI risk assessment result.
     *
     * @throws ValidationException
     */
    public function validate(array $data): array
    {
        $validator = Validator::make($data, [
            'title' => ['required', 'string', 'min:3', 'max:255'],
            'description' => ['required', 'string', 'min:10', 'max:10000'],
            'category' => [
                'required',
                'string',
                'regex:/\A[a-z][a-z0-9_]*\z/',
                'max:100',
            ],
            'context' => ['present', 'string', 'max:10000'],
            'cause' => ['present', 'string', 'max:10000'],
            'consequence' => ['present', 'string', 'max:10000'],
            'likelihood' => ['required', 'integer', 'between:1,5'],
            'impact' => ['required', 'integer', 'between:1,5'],
            'existingControls' => ['present', 'string', 'max:10000'],
            'recommendedControls' => [
                'required',
                'array',
                'min:1',
                'max:15',
            ],
            'recommendedControls.*' => [
                'required',
                'string',
                'min:3',
                'max:2000',
            ],
            'treatmentPlan' => [
                'required',
                'string',
                'min:3',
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
                'present',
                'array',
                'max:15',
            ],
            'assumptions.*' => [
                'required',
                'string',
                'max:2000',
            ],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $validator->validated();
    }
}
