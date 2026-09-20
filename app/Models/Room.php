<?php

namespace App\Models;

class Room extends BaseModel
{
    protected $table = 'rooms';

    protected $fillable = [
        'name', 'location', 'capacity', 'room_type', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
