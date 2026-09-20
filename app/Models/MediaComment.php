<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MediaComment extends BaseModel
{
    protected $table = 'media_comments';

    public $timestamps = false;

    protected $fillable = [
        'media_item_id', 'user_id', 'content',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'mediaCommenter' => 'mediaCommenter',
        ];
    }

    public function mediaCommenter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
