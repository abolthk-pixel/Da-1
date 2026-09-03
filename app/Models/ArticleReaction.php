<?php

namespace App\Models;

class ArticleReaction extends BaseModel
{
    protected $table = 'article_reactions';

    public $timestamps = false;

    protected $casts = [
        'created_at' => 'datetime',
    ];
}
