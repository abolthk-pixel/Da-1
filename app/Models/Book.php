<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Book extends BaseModel
{
    protected $table = 'books';

    protected $casts = [
        'publish_year' => 'integer',
        'total_copies' => 'integer',
        'is_digital' => 'boolean',
        'digital_size_mb' => 'string',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'author' => 'Author',
            'category' => 'Category',
            'copies' => 'Copies',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(BookAuthor::class, 'author_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(BookCategory::class, 'category_id');
    }

    public function copies(): HasMany
    {
        return $this->hasMany(BookCopy::class, 'book_id');
    }
}
