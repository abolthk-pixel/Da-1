<?php

namespace App\Models\Chess;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChessInvitation extends BaseModel
{
    protected $table = 'chess_invitations';

    protected $fillable = [
        'sender_id', 'receiver_id', 'game_id', 'mode', 'base_seconds',
        'increment_seconds', 'time_control', 'message', 'status',
        'responded_at', 'expires_at',
    ];

    protected $casts = [
        'responded_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'receiver_id');
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(ChessGame::class, 'game_id');
    }
}