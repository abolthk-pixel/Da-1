<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FileShare extends BaseModel
{
    protected $table = 'file_shares';

    public $timestamps = false;

    protected $fillable = [
        'file_item_id', 'shared_with_user_id', 'permission',
        'token', 'created_by',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'fileItem' => 'FileItem',
            'sharedWith' => 'sharedWith',
        ];
    }

    public function fileItem(): BelongsTo
    {
        return $this->belongsTo(FileItem::class, 'file_item_id');
    }

    public function sharedWith(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shared_with_user_id');
    }
}
