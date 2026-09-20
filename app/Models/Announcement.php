<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Announcement extends BaseModel
{
    protected $table = 'announcements';

    protected $fillable = [
        'title', 'content', 'created_by', 'target_audience',
        'target_grade', 'target_class_id', 'target_user_id',
        'attachment_url', 'is_published', 'publish_date',
    ];

    protected $casts = [
        'is_published' => 'boolean',
        'publish_date' => 'datetime',
    ];
}
