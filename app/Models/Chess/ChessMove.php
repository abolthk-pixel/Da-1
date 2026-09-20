<?php

namespace App\Models\Chess;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChessMove extends BaseModel
{
    protected $table = 'chess_moves';

    public $timestamps = false;

    protected $fillable = [
        'game_id', 'move_number', 'color', 'from_square', 'to_square',
        'piece', 'captured', 'promotion', 'san', 'fen_after',
        'white_clock_ms', 'black_clock_ms',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function game(): BelongsTo
    {
        return $this->belongsTo(ChessGame::class, 'game_id');
    }
}