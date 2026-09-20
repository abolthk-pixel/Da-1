<?php

namespace App\Models;

class FileVersion extends BaseModel
{
    protected $table = 'file_versions';

    public $timestamps = false;

    protected $fillable = [
        'file_item_id', 'version', 'url', 'size_bytes', 'uploaded_by',
    ];

    protected $casts = [
        'size_bytes' => 'integer',
        'created_at' => 'datetime',
    ];
}
