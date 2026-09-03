<?php

namespace App\Models;

class ArticleBookmark extends BaseModel
{
    protected $table = 'article_bookmarks';

    public $timestamps = false;

    protected $casts = [
        'created_at' => 'datetime',
    ];
}
