<?php

namespace App\Models;

class ArticleReaction extends BaseModel
{
    protected $table = 'article_reactions';

    public $timestamps = false;

    protected $fillable = [
        'article_id', 'user_id', 'reaction',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];
}
