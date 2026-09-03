<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Announcement extends BaseModel
{
    protected $table = 'announcements';

    protected $casts = [
        'is_published' => 'boolean',
        'publish_date' => 'datetime',
    ];
}
