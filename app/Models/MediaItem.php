<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MediaItem extends BaseModel
{
    protected $table = 'media_items';

    protected $fillable = [
        'album_id', 'title', 'description', 'type', 'url',
        'thumbnail_url', 'mime_type', 'size_bytes', 'width', 'height',
        'tags', 'metadata', 'is_public', 'uploaded_by',
    ];

    protected $casts = [
        'tags' => 'array',
        'metadata' => 'array',
        'size_bytes' => 'integer',
        'is_public' => 'boolean',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'album' => 'Album',
            'uploader' => 'uploader',
        ];
    }

    public function album(): BelongsTo
    {
        return $this->belongsTo(Album::class, 'album_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
