<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notification extends BaseModel
{
    protected $table = 'notifications';

    protected $fillable = [
        'user_id', 'type', 'title', 'message',
        'related_entity_id', 'is_read',
    ];

    protected $casts = [
        'is_read' => 'boolean',
    ];
}
