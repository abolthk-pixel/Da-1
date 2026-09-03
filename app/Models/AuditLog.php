<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends BaseModel
{
    protected $table = 'audit_logs';

    public $timestamps = false;

    protected $casts = [
        'metadata' => 'array',
    ];
}
