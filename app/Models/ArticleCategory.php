<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class ArticleCategory extends BaseModel
{
    protected $table = 'article_categories';

    public $timestamps = false;

    protected $fillable = [
        'name', 'slug', 'description',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class, 'category_id');
    }
}
