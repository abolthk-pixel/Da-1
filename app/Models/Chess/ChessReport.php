<?php

namespace App\Models\Chess;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChessReport extends BaseModel
{
    protected $table = 'chess_reports';

    protected $fillable = [
        'game_id', 'reporter_id', 'reported_user_id', 'reason',
        'details', 'status', 'resolved_by', 'resolved_at',
    ];

    protected $casts = [
        'resolved_at' => 'datetime',
    ];

    public function game(): BelongsTo
    {
        return $this->belongsTo(ChessGame::class, 'game_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function reportedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_user_id');
    }
}