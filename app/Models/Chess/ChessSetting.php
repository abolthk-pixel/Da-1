<?php

namespace App\Models\Chess;

use App\Models\BaseModel;

class ChessSetting extends BaseModel
{
    protected $table = 'chess_settings';

    protected $fillable = [
        'game_key', 'name', 'icon', 'route', 'category',
        'enabled', 'ranked_enabled', 'config', 'sort',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'ranked_enabled' => 'boolean',
        'config' => 'array',
    ];
}