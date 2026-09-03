<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notification extends BaseModel
{
    protected $table = 'notifications';

    protected $casts = [
        'is_read' => 'boolean',
    ];
}
