<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FileFolder extends BaseModel
{
    protected $table = 'file_folders';

    protected $fillable = [
        'name', 'parent_id', 'created_by', 'is_trashed', 'trashed_at',
    ];

    protected $casts = [
        'is_trashed' => 'boolean',
        'trashed_at' => 'datetime',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'parent' => 'Parent',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(FileFolder::class, 'parent_id');
    }
}
