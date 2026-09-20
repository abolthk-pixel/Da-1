<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends BaseModel
{
    protected $table = 'audit_logs';

    public $timestamps = false;

    protected $fillable = [
        'user_id', 'action', 'resource_type', 'resource_id',
        'ip_address', 'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];
}
