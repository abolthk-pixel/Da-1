<?php

namespace App\Models;

class Room extends BaseModel
{
    protected $table = 'rooms';

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
