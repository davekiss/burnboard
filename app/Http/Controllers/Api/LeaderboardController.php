<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\LeaderboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LeaderboardController extends Controller
{
    public function __construct(
        private LeaderboardService $leaderboardService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $period = $request->get('period', 'week');
        $limit = min((int) $request->get('limit', 100), 100);

        $leaderboard = $this->leaderboardService->getLeaderboard($period, $limit);

        return response()->json([
            'period' => $period,
            'leaderboard' => $leaderboard,
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $this->authenticateUser($request);

        if (! $user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $period = $request->get('period', 'week');

        $stats = $this->leaderboardService->getUserStats($user, $period);
        $modelBreakdown = $this->leaderboardService->getModelBreakdown($user, $period);

        return response()->json([
            'period' => $period,
            'stats' => $stats,
            'model_breakdown' => $modelBreakdown,
        ]);
    }

    /**
     * Authenticate the reporter by the same Bearer api_token the OTLP ingest endpoints use.
     */
    private function authenticateUser(Request $request): ?User
    {
        $token = $request->bearerToken();

        if (! $token) {
            return null;
        }

        return User::where('api_token', $token)->first();
    }
}
