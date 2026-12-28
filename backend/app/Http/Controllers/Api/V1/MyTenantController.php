
<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MyTenantController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if (!$user || !$user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Authenticated active user is required.',
            ], 403);
        }

        $tenants = DB::transaction(function () use ($user) {

            // Establish trusted user context for membership discovery.
            DB::select(
                "SELECT set_config('app.user_id', ?, true)",
                [$user->id]
            );

            return DB::table('tenant_user_memberships as memberships')
                ->join(
                    'tenants',
                    'tenants.id',
                    '=',
                    'memberships.tenant_id'
                )
                ->where('memberships.user_id', $user->id)
                ->where('memberships.status', 'ACTIVE')
                ->where(function ($query) {
                    $query->whereNull('memberships.expires_at')
                        ->orWhere(
                            'memberships.expires_at',
                            '>',
                            now()
                        );
                })
                ->where('tenants.status', 'ACTIVE')
                ->select([
                    'tenants.id as tenant_id',
                    'tenants.name',
                    'tenants.slug',
                    'memberships.role_code',
                ])
                ->orderBy('tenants.name')
                ->get();
        });

        return response()->json([
            'success' => true,
            'data' => $tenants,
        ]);
    }
}
