<?php

namespace App\Models;

class ArticleTag extends BaseModel
{
    protected $table = 'article_tags';

    public $timestamps = false;

    protected $casts = [
        'created_at' => 'datetime',
    ];
}
