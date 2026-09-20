<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Album extends BaseModel
{
    protected $table = 'albums';

    protected $fillable = [
        'title', 'description', 'cover_media_id', 'is_public', 'created_by',
    ];

    protected $casts = [
        'is_public' => 'boolean',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'cover' => 'cover',
            'albumCreator' => 'albumCreator',
            'media' => 'Media',
        ];
    }

    public function cover(): BelongsTo
    {
        return $this->belongsTo(MediaItem::class, 'cover_media_id');
    }

    public function albumCreator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function media(): HasMany
    {
        return $this->hasMany(MediaItem::class, 'album_id');
    }
}
