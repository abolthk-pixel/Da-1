<?php

namespace App\Http\Controllers\Api\Chess;

use App\Http\Controllers\Api\ApiController;
use App\Models\Chess\ChessGame;
use App\Models\Chess\ChessRatingHistory;
use App\Models\Chess\ChessStatistic;
use App\Services\Chess\ChessRealtimeService;
use Illuminate\Http\Request;

class ChessStatsController extends ApiController
{
    public function __construct(private ChessRealtimeService $realtime)
    {
    }

    /** Full chess profile: statistics + rating history + recent games. */
    public function me(Request $request)
    {
        $user = $request->user();
        $stats = $this->realtime->ensureStats((int) $user->id);

        $rank = ChessStatistic::where('rating', '>', $stats->rating)->count() + 1;
        $totalPlayers = ChessStatistic::count();

        $ratingHistory = ChessRatingHistory::with('game:id,created_at')
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->map(fn ($h) => $h->toArray());

        $recent = ChessGame::with(['whiteUser', 'blackUser'])
            ->where(function ($q) use ($user) {
                $q->where('white_user_id', $user->id)->orWhere('black_user_id', $user->id);
            })
            ->where('status', 'finished')
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(fn ($g) => $this->realtime->gameSnapshot($g));

        return response()->json([
            'success' => true,
            'data' => [
                'stats' => $stats->toArray(),
                'rank' => $rank,
                'totalPlayers' => $totalPlayers,
                'ratingHistory' => $ratingHistory,
                'recentGames' => $recent,
            ],
        ]);
    }
}