<?php

namespace App\Models\Chess;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChessRatingHistory extends BaseModel
{
    protected $table = 'chess_rating_history';

    public $timestamps = false;

    protected $fillable = [
        'user_id', 'game_id', 'rating_before', 'rating_after', 'delta',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function game(): BelongsTo
    {
        return $this->belongsTo(ChessGame::class, 'game_id');
    }
}