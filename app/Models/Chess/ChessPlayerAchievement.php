<?php

namespace App\Models\Chess;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChessPlayerAchievement extends BaseModel
{
    protected $table = 'chess_player_achievements';

    protected $fillable = [
        'user_id', 'achievement_id', 'game_id', 'unlocked_at',
    ];

    protected $casts = [
        'unlocked_at' => 'datetime',
    ];

    public function achievement(): BelongsTo
    {
        return $this->belongsTo(ChessAchievement::class, 'achievement_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}