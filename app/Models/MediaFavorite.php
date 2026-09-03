<?php

namespace App\Models;

class MediaFavorite extends BaseModel
{
    protected $table = 'media_favorites';

    public $timestamps = false;

    protected $casts = [
        'created_at' => 'datetime',
    ];
}
