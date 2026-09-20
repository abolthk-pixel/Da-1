<?php

namespace App\Http\Controllers\Api\Chess;

use App\Http\Controllers\Api\ApiController;
use App\Models\Chess\ChessGame;
use App\Models\Chess\ChessInvitation;
use App\Models\Chess\ChessSetting;
use App\Models\Chess\ChessStatistic;
use App\Services\Chess\ChessRealtimeService;
use Illuminate\Http\Request;

/**
 * Games Hub entry point — the scalable registry. Future games are rows in
 * chess_settings; the hub lists them generically, so a new game is a row +
 * a route, not a rewrite.
 */
class ChessHubController extends ApiController
{
    public function __construct(private ChessRealtimeService $realtime)
    {
    }

    public function hub(Request $request)
    {
        $user = $request->user();

        $games = ChessSetting::orderBy('sort')->get()->map(function ($setting) {
            return [
                'key' => $setting->game_key,
                'name' => $setting->name,
                'icon' => $setting->icon,
                'route' => $setting->route,
                'category' => $setting->category,
                'enabled' => $setting->enabled,
                'rankedEnabled' => $setting->ranked_enabled,
                'sort' => $setting->sort,
            ];
        });

        $chess = ChessSetting::where('game_key', 'chess')->first();
        $stats = $this->realtime->ensureStats((int) $user->id);

        $incoming = ChessInvitation::with('sender')
            ->where('receiver_id', $user->id)
            ->where('status', 'pending')
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            // Only the sender's display fields — never the whole user row.
            ->map(fn ($inv) => array_merge($inv->toArray(), [
                'sender' => $inv->sender ? $inv->sender->publicCard() : null,
            ]));

        $recent = ChessGame::with(['whiteUser', 'blackUser'])
            ->where(function ($q) use ($user) {
                $q->where('white_user_id', $user->id)->orWhere('black_user_id', $user->id);
            })
            ->where('status', 'finished')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn ($g) => $this->realtime->gameSnapshot($g));

        $activeGame = ChessGame::where(function ($q) use ($user) {
            $q->where('white_user_id', $user->id)->orWhere('black_user_id', $user->id);
        })
            ->whereIn('status', ['active', 'paused'])
            ->orderByDesc('id')
            ->first();

        return response()->json([
            'success' => true,
            'data' => [
                'games' => $games,
                'chess' => [
                    'enabled' => $chess?->enabled ?? true,
                    'rankedEnabled' => $chess?->ranked_enabled ?? true,
                    'difficulties' => [
                        ['level' => 1, 'name' => 'مبتدی'],
                        ['level' => 2, 'name' => 'آسان'],
                        ['level' => 3, 'name' => 'متوسط'],
                        ['level' => 4, 'name' => 'سخت'],
                        ['level' => 5, 'name' => 'استاد'],
                    ],
                    'timeControls' => $chess?->config['timeControls'] ?? ['1+0', '3+0', '3+2', '5+0', '5+3', '10+0', '10+5', '15+10', '30+0'],
                ],
                'stats' => $stats->toArray(),
                'incomingInvitations' => $incoming,
                'recentGames' => $recent,
                'activeGame' => $activeGame ? $this->realtime->gameSnapshot($activeGame) : null,
            ],
        ]);
    }
}