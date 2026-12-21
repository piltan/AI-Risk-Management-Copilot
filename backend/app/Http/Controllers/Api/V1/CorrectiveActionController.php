
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\CorrectiveActions\CorrectiveActionManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CorrectiveActionController extends Controller
{
    public function __construct(
        private readonly CorrectiveActionManagementService $service
    ) {
    }

    /**
     * List corrective actions.
     */
    public function index(
        Request $request,
        string $tenant_id
    ): JsonResponse {
        $result = $this->service->index(
            $tenant_id,
            (string) $request->user()->getAuthIdentifier(),
            $request->query()
        );

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    /**
     * Show a corrective action.
     */
    public function show(
        Request $request,
        string $tenant_id,
        string $action_id
    ): JsonResponse {
        $action = $this->service->show(
            $tenant_id,
            (string) $request->user()->getAuthIdentifier(),
            $action_id
        );

        return response()->json([
            'success' => true,
            'data' => $action,
        ]);
    }

    /**
     * Create a corrective action.
     */
    public function store(
        Request $request,
        string $tenant_id
    ): JsonResponse {
        $action = $this->service->create(
            $tenant_id,
            (string) $request->user()->getAuthIdentifier(),
            $request->all()
        );

        return response()->json([
            'success' => true,
            'message' => 'اقدام اصلاحی با موفقیت ایجاد شد.',
            'data' => $action,
        ], 201);
    }

    /**
     * Assign or reassign an action.
     */
    public function assign(
        Request $request,
        string $tenant_id,
        string $action_id
    ): JsonResponse {
        $data = $request->validate([
            'owner_user_id' => ['required', 'uuid'],
            'due_at' => ['nullable', 'date', 'after:now'],
        ]);

        $action = $this->service->assign(
            $tenant_id,
            (string) $request->user()->getAuthIdentifier(),
            $action_id,
            $data['owner_user_id'],
            $data['due_at'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'مسئول اقدام اصلاحی با موفقیت تعیین شد.',
            'data' => $action,
        ]);
    }

    /**
     * Start an action.
     */
    public function start(
        Request $request,
        string $tenant_id,
        string $action_id
    ): JsonResponse {
        $action = $this->service->start(
            $tenant_id,
            (string) $request->user()->getAuthIdentifier(),
            $action_id
        );

        return response()->json([
            'success' => true,
            'message' => 'اجرای اقدام اصلاحی آغاز شد.',
            'data' => $action,
        ]);
    }

    /**
     * Complete an action.
     */
    public function complete(
        Request $request,
        string $tenant_id,
        string $action_id
    ): JsonResponse {
        $action = $this->service->complete(
            $tenant_id,
            (string) $request->user()->getAuthIdentifier(),
            $action_id,
            $request->all()
        );

        return response()->json([
            'success' => true,
            'message' => 'اقدام اصلاحی تکمیل شد و در انتظار ارزیابی اثربخشی است.',
            'data' => $action,
        ]);
    }

    /**
     * Verify the effectiveness of an action.
     */
    public function verify(
        Request $request,
        string $tenant_id,
        string $action_id
    ): JsonResponse {
        $action = $this->service->verify(
            $tenant_id,
            (string) $request->user()->getAuthIdentifier(),
            $action_id,
            $request->all()
        );

        return response()->json([
            'success' => true,
            'message' => 'نتیجه ارزیابی اثربخشی ثبت شد.',
            'data' => $action,
        ]);
    }

    /**
     * Close an effectively verified action.
     */
    public function close(
        Request $request,
        string $tenant_id,
        string $action_id
    ): JsonResponse {
        $action = $this->service->close(
            $tenant_id,
            (string) $request->user()->getAuthIdentifier(),
            $action_id
        );

        return response()->json([
            'success' => true,
            'message' => 'اقدام اصلاحی بسته شد.',
            'data' => $action,
        ]);
    }

    /**
     * Cancel an action.
     */
    public function cancel(
        Request $request,
        string $tenant_id,
        string $action_id
    ): JsonResponse {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:5000'],
        ]);

        $action = $this->service->cancel(
            $tenant_id,
            (string) $request->user()->getAuthIdentifier(),
            $action_id,
            $data['reason']
        );

        return response()->json([
            'success' => true,
            'message' => 'اقدام اصلاحی لغو شد.',
            'data' => $action,
        ]);
    }
}
