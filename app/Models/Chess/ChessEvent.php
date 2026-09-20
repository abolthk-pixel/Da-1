<?php

namespace App\Models\Chess;

use App\Models\BaseModel;

class ChessEvent extends BaseModel
{
    protected $table = 'chess_events';

    public $timestamps = false;

    protected $fillable = [
        'user_id', 'game_id', 'type', 'payload',
    ];

    protected $casts = [
        'payload' => 'array',
        'created_at' => 'datetime',
    ];
}