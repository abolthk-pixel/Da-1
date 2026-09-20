<?php

namespace App\Models\Chess;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChessAchievement extends BaseModel
{
    protected $table = 'chess_achievements';

    protected $fillable = [
        'key', 'title', 'description', 'icon', 'condition_type',
        'condition_value', 'sort',
    ];

    public function unlocks(): HasMany
    {
        return $this->hasMany(ChessPlayerAchievement::class, 'achievement_id');
    }
}