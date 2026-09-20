<?php

namespace App\Http\Controllers\Api\Chess;

use App\Http\Controllers\Api\ApiController;
use App\Models\Chess\ChessGame;
use App\Models\Chess\ChessReport;
use App\Models\Chess\ChessSetting;
use App\Models\Chess\ChessStatistic;
use App\Services\Chess\ChessRealtimeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Chess administration — no direct database access needed for any normal
 * operation. Route group is guarded by require.admin middleware.
 */
class ChessAdminController extends ApiController
{
    public function __construct(private ChessRealtimeService $realtime)
    {
    }

    public function overview(Request $request)
    {
        return response()->json([
            'success' => true,
            'data' => [
                'activeGames' => ChessGame::where('status', 'active')->count(),
                'finishedGames' => ChessGame::where('status', 'finished')->count(),
                'todayGames' => ChessGame::whereDate('created_at', today())->count(),
                'players' => ChessStatistic::count(),
                'openReports' => ChessReport::where('status', 'open')->count(),
                'suspiciousGames' => $this->suspiciousGames()->count(),
            ],
        ]);
    }

    public function settings(Request $request)
    {
        $setting = ChessSetting::where('game_key', 'chess')->firstOr(function () {
            return ChessSetting::create([
                'game_key' => 'chess',
                'name' => 'شطرنج',
                'icon' => 'chess',
                'route' => '/games/chess',
                'category' => 'board',
                'config' => ['timeControls' => ['1+0', '3+0', '3+2', '5+0', '5+3', '10+0', '10+5', '15+10', '30+0']],
            ]);
        });

        return response()->json(['success' => true, 'data' => $setting->toArray()]);
    }

    public function updateSettings(Request $request)
    {
        $data = $this->body([
            'enabled' => 'required|boolean',
            'rankedEnabled' => 'required|boolean',
        ], $request);

        $setting = ChessSetting::where('game_key', 'chess')->firstOrFail();
        $setting->enabled = (bool) $data['enabled'];
        $setting->ranked_enabled = (bool) $data['rankedEnabled'];
        $setting->save();

        return response()->json([
            'success' => true,
            'message' => 'تنظیمات شطرنج ذخیره شد.',
            'data' => $setting->toArray(),
        ]);
    }

    public function games(Request $request)
    {
        $data = $this->query([
            'status' => 'nullable|in:active,finished,aborted,waiting',
            'page' => 'nullable|integer|min:1',
            'perPage' => 'nullable|integer|between:5,100',
        ], $request);

        $q = ChessGame::with(['whiteUser', 'blackUser'])
            ->when($data['status'] ?? null, fn ($q2, $s) => $q2->where('status', $s))
            ->orderByDesc('id');

        $games = $q->paginate((int) ($data['perPage'] ?? 20), ['*'], 'page', (int) ($data['page'] ?? 1));

        $items = collect($games->items())->map(function (ChessGame $g) {
            return [
                'id' => $g->id,
                'white' => $g->white_type === 'ai' ? 'کامپیوتر' : optional($g->whiteUser)->name,
                'black' => $g->black_type === 'ai' ? 'کامپیوتر' : optional($g->blackUser)->name,
                'mode' => $g->mode,
                'timeControl' => $g->time_control,
                'status' => $g->status,
                'result' => $g->result,
                'resultReason' => $g->result_reason,
                'movesCount' => $g->moves_count,
                'createdAt' => $g->created_at?->toIso8601String(),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => [
                'items' => $items,
                'total' => $games->total(),
                'page' => $games->currentPage(),
                'hasMore' => $games->hasMorePages(),
            ],
        ]);
    }

    public function reports(Request $request)
    {
        $data = $this->query([
            'status' => 'nullable|in:open,reviewed,resolved,dismissed',
        ], $request);

        $reports = ChessReport::with(['game:id,created_at', 'reporter', 'reportedUser'])
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(function (ChessReport $r) {
                return array_merge($r->toArray(), [
                    'gameId' => $r->game_id,
                    'reporterName' => optional($r->reporter)->name,
                    'reportedName' => optional($r->reportedUser)->name,
                ]);
            });

        return response()->json(['success' => true, 'data' => $reports]);
    }

    public function updateReport(Request $request, int $id)
    {
        $data = $this->body([
            'status' => 'required|in:open,reviewed,resolved,dismissed',
        ], $request);

        $report = ChessReport::findOrFail($id);
        $report->status = $data['status'];
        $report->resolved_by = $request->user()->id;
        $report->resolved_at = now();
        $report->save();

        return response()->json([
            'success' => true,
            'message' => 'گزارش بهروزرسانی شد.',
            'data' => $report->toArray(),
        ]);
    }

    /** Finished ranked games with very few moves — possible abuse pattern. */
    private function suspiciousGames()
    {
        return ChessGame::where('status', 'finished')
            ->where('mode', 'ranked')
            ->where('moves_count', '<=', 6)
            ->where('created_at', '>', now()->subDays(14))
            ->with(['whiteUser', 'blackUser'])
            ->orderByDesc('id')
            ->limit(50);
    }
}