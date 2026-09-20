<?php

namespace App\Models;

class MediaFavorite extends BaseModel
{
    protected $table = 'media_favorites';

    public $timestamps = false;

    protected $fillable = [
        'media_item_id', 'user_id',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];
}
