<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FileItem extends BaseModel
{
    protected $table = 'file_items';

    protected $fillable = [
        'name', 'folder_id', 'url', 'size_bytes', 'mime_type',
        'version', 'is_trashed', 'trashed_at', 'is_favorite', 'uploaded_by',
    ];

    protected $casts = [
        'size_bytes' => 'integer',
        'version' => 'integer',
        'is_trashed' => 'boolean',
        'trashed_at' => 'datetime',
        'is_favorite' => 'boolean',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'folder' => 'Folder',
            'uploader' => 'uploader',
            'versions' => 'Versions',
            'shares' => 'Shares',
        ];
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(FileFolder::class, 'folder_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(FileVersion::class, 'file_item_id');
    }

    public function shares(): HasMany
    {
        return $this->hasMany(FileShare::class, 'file_item_id');
    }
}
