<?php

use App\Http\Controllers\Api\Chess\ChessAchievementController;
use App\Http\Controllers\Api\Chess\ChessAdminController;
use App\Http\Controllers\Api\Chess\ChessGameController;
use App\Http\Controllers\Api\Chess\ChessHubController;
use App\Http\Controllers\Api\Chess\ChessInvitationController;
use App\Http\Controllers\Api\Chess\ChessLeaderboardController;
use App\Http\Controllers\Api\Chess\ChessRealtimeController;
use App\Http\Controllers\Api\Chess\ChessReportController;
use App\Http\Controllers\Api\Chess\ChessStatsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Chess platform routes (Games Hub)
|--------------------------------------------------------------------------
| The realtime stream authenticates from the JWT query param (EventSource
| can't send headers); everything else goes through the normal auth.api
| guard. All game-state writes are validated + authorized inside the
| services with row locks — the browser is never trusted.
*/

// Realtime stream — no header auth, token verified inside the controller.
Route::get('/chess/stream', [ChessRealtimeController::class, 'stream']);

Route::middleware('auth.api')->group(function () {
    Route::prefix('chess')->group(function () {
        Route::get('hub', [ChessHubController::class, 'hub']);
        Route::get('stats/me', [ChessStatsController::class, 'me']);
        Route::get('achievements', [ChessAchievementController::class, 'index']);
        Route::get('leaderboard', [ChessLeaderboardController::class, 'index']);

        Route::prefix('games')->group(function () {
            Route::get('/', [ChessGameController::class, 'history']);
            Route::post('/', [ChessGameController::class, 'store'])->middleware('throttle:chess');
            Route::get('{id}', [ChessGameController::class, 'show']);
            Route::get('{id}/legal-moves', [ChessGameController::class, 'legalMoves']);
            Route::post('{id}/move', [ChessGameController::class, 'move'])->middleware('throttle:chess');
            Route::post('{id}/resign', [ChessGameController::class, 'resign'])->middleware('throttle:chess');
            Route::post('{id}/draw', [ChessGameController::class, 'offerDraw'])->middleware('throttle:chess');
            Route::post('{id}/draw-response', [ChessGameController::class, 'answerDraw'])->middleware('throttle:chess');
            Route::post('{id}/abort', [ChessGameController::class, 'abort'])->middleware('throttle:chess');
            Route::post('{id}/rematch', [ChessGameController::class, 'rematch'])->middleware('throttle:chess');
            Route::get('{id}/replay', [ChessGameController::class, 'replay']);
            Route::get('{id}/pgn', [ChessGameController::class, 'pgn']);
        });

        Route::prefix('invitations')->group(function () {
            Route::get('/', [ChessInvitationController::class, 'index']);
            Route::post('/', [ChessInvitationController::class, 'send'])->middleware('throttle:chess');
            Route::post('{id}/accept', [ChessInvitationController::class, 'accept'])->middleware('throttle:chess');
            Route::post('{id}/reject', [ChessInvitationController::class, 'reject'])->middleware('throttle:chess');
            Route::post('{id}/cancel', [ChessInvitationController::class, 'cancel'])->middleware('throttle:chess');
        });

        Route::post('reports', [ChessReportController::class, 'store'])->middleware('throttle:chess');
    });

    Route::prefix('admin/chess')->middleware('require.admin')->group(function () {
        Route::get('overview', [ChessAdminController::class, 'overview']);
        Route::get('settings', [ChessAdminController::class, 'settings']);
        Route::put('settings', [ChessAdminController::class, 'updateSettings']);
        Route::get('games', [ChessAdminController::class, 'games']);
        Route::get('reports', [ChessAdminController::class, 'reports']);
        Route::patch('reports/{id}', [ChessAdminController::class, 'updateReport']);
    });
});