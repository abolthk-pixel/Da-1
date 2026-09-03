<?php

namespace App\Models;

use App\Support\Constants;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Article extends BaseModel
{
    protected $table = 'articles';

    /** Serialized as `statusLabel` (camelized) on every article payload. */
    protected $appends = ['status_label'];

    public function getStatusLabelAttribute(): string
    {
        return Constants::ARTICLE_STATUS_LABEL[$this->status] ?? $this->status;
    }

    protected $casts = [
        'content' => 'array',
        'view_count' => 'integer',
        'reading_time' => 'integer',
        'is_featured' => 'boolean',
        'is_commentable' => 'boolean',
        'scheduled_at' => 'datetime',
        'published_at' => 'datetime',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'category' => 'Category',
            'author' => 'Author',
            'tags' => 'Tags',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ArticleCategory::class, 'category_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(ArticleTag::class, 'article_tag_links', 'article_id', 'tag_id');
    }
}
