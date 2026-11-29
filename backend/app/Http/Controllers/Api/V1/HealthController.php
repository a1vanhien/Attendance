<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HealthController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $organization = $request->attributes->get('organization');

        return response()->json([
            'success' => true,
            'data' => [
                'status' => 'ok',
                'application' => config('app.name'),
                'environment' => app()->environment(),
                'organization' => $organization?->slug,
                'timestamp' => now()->toIso8601String(),
            ],
        ]);
    }
}
