<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Book extends BaseModel
{
    protected $table = 'books';

    protected $fillable = [
        'title', 'isbn', 'author_id', 'category_id', 'publisher',
        'publish_year', 'edition', 'language', 'description', 'cover_url',
        'total_copies', 'shelf', 'is_digital', 'digital_url', 'digital_size_mb',
    ];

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
