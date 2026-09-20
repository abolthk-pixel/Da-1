<?php

namespace App\Models\Chess;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChessGame extends BaseModel
{
    protected $table = 'chess_games';

    protected $fillable = [
        'white_user_id', 'black_user_id', 'white_type', 'black_type',
        'ai_difficulty', 'mode', 'base_seconds', 'increment_seconds',
        'time_control', 'initial_fen', 'current_fen', 'turn',
        'move_number', 'moves_count', 'halfmove_clock', 'status',
        'result', 'result_reason', 'white_time_ms', 'black_time_ms',
        'last_move_at', 'started_at', 'finished_at', 'winner_user_id',
        'rating_before', 'rating_after', 'white_rating_delta',
        'black_rating_delta', 'draw_offered_by', 'rematch_of_id',
        'rematch_id', 'pgn',
    ];

    protected $casts = [
        'rating_before' => 'array',
        'rating_after' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'last_move_at' => 'datetime',
    ];

    /**
     * Canonical clock label ("10+0", "3+2") from seconds.
     *
     * The picker lists controls in minutes, so a 600-second game is "10+0" —
     * storing the raw seconds produced "600+0", which is what users saw in
     * the game header, history and invitations.
     */
    public static function clockLabel(int $baseSeconds, int $incrementSeconds): string
    {
        $base = $baseSeconds > 0 && $baseSeconds % 60 === 0
            ? (string) intdiv($baseSeconds, 60)
            : $baseSeconds.'s';

        return $base.'+'.$incrementSeconds;
    }

    public function whiteUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'white_user_id');
    }

    public function blackUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'black_user_id');
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'winner_user_id');
    }

    public function drawOfferedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'draw_offered_by');
    }

    public function moves(): HasMany
    {
        return $this->hasMany(ChessMove::class, 'game_id')->orderBy('move_number');
    }

    /** True when the given user participates in this game. */
    public function hasUser(int $userId): bool
    {
        return (int) $this->white_user_id === $userId || (int) $this->black_user_id === $userId;
    }

    /** 'w' | 'b' — the color the given user plays (null when not a member). */
    public function colorOf(int $userId): ?string
    {
        if ((int) $this->white_user_id === $userId) {
            return 'w';
        }
        if ((int) $this->black_user_id === $userId) {
            return 'b';
        }

        return null;
    }
}