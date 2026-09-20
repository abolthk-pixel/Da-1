<?php

namespace App\Http\Controllers\Api\Chess;

use App\Http\Controllers\Api\ApiController;
use App\Models\Chess\ChessAchievement;
use App\Models\Chess\ChessPlayerAchievement;
use Illuminate\Http\Request;

class ChessAchievementController extends ApiController
{
    /** Catalog + my unlock state, computed from real game data. */
    public function index(Request $request)
    {
        $user = $request->user();

        $unlocked = ChessPlayerAchievement::with('achievement')
            ->where('user_id', $user->id)
            ->get()
            ->keyBy('achievement_id');

        $items = ChessAchievement::orderBy('sort')->get()->map(function ($a) use ($unlocked) {
            $mine = $unlocked->get($a->id);

            return array_merge($a->toArray(), [
                'unlocked' => $mine !== null,
                'unlockedAt' => $mine?->unlocked_at?->toIso8601String(),
                'gameId' => $mine?->game_id,
            ]);
        });

        return response()->json([
            'success' => true,
            'data' => [
                'items' => $items,
                'unlockedCount' => count($unlocked),
                'totalCount' => count($items),
            ],
        ]);
    }
}