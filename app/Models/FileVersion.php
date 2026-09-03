<?php

namespace App\Models;

class FileVersion extends BaseModel
{
    protected $table = 'file_versions';

    public $timestamps = false;

    protected $casts = [
        'size_bytes' => 'integer',
        'created_at' => 'datetime',
    ];
}
