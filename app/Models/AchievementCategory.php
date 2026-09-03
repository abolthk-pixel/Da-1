<?php

namespace App\Models;

class AchievementCategory extends BaseModel
{
    protected $table = 'achievement_categories';

    public $timestamps = false;

    protected $casts = [
        'created_at' => 'datetime',
    ];
}
