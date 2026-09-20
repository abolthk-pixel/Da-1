<?php

namespace App\Models\Chess;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChessStatistic extends BaseModel
{
    protected $table = 'chess_statistics';

    protected $fillable = [
        'user_id', 'rating', 'highest_rating', 'games_played',
        'wins', 'losses', 'draws', 'win_streak', 'best_streak',
        'games_vs_ai', 'games_vs_players', 'ai_wins', 'checkmates',
        'rated_games', 'last_game_at',
    ];

    protected $casts = [
        'last_game_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}