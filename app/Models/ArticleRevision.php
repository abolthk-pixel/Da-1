<?php

namespace App\Models;

class ArticleRevision extends BaseModel
{
    protected $table = 'article_revisions';

    public $timestamps = false;

    protected $fillable = [
        'article_id', 'title', 'content', 'revision_by',
    ];

    protected $casts = [
        'content' => 'array',
        'created_at' => 'datetime',
    ];
}
