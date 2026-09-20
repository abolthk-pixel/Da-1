<?php

namespace App\Http\Controllers\Api\Chess;

use App\Http\Controllers\Api\ApiController;
use App\Models\Chess\ChessGame;
use App\Models\Chess\ChessReport;
use App\Support\AppError;
use Illuminate\Http\Request;

class ChessReportController extends ApiController
{
    /** Report a game/player (cheating, abuse, offensive, technical). */
    public function store(Request $request)
    {
        $data = $this->body([
            'gameId' => 'required|integer',
            'reason' => 'required|in:cheating,abuse,offensive,technical',
            'details' => 'nullable|string|max:1000',
        ], $request);

        $game = ChessGame::find((int) $data['gameId']);
        if (! $game) {
            throw new AppError('بازی یافت نشد.', 404);
        }
        if (! $game->hasUser((int) $request->user()->id)) {
            throw new AppError('شما عضو این بازی نیستید.', 403);
        }

        $reportedId = (int) $request->user()->id === (int) $game->white_user_id
            ? $game->black_user_id
            : $game->white_user_id;

        $existing = ChessReport::where('game_id', $game->id)
            ->where('reporter_id', $request->user()->id)
            ->first();
        if ($existing) {
            throw new AppError('گزارش این بازی قبلاً ثبت شده است.', 422);
        }

        $report = ChessReport::create([
            'game_id' => $game->id,
            'reporter_id' => $request->user()->id,
            'reported_user_id' => $reportedId,
            'reason' => $data['reason'],
            'details' => $data['details'] ?? null,
            'status' => 'open',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'گزارش شما ثبت شد و بررسی میشود.',
            'data' => ['report' => $report->toArray()],
        ], 201);
    }
}