<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaintenanceRecord extends BaseModel
{
    protected $table = 'maintenance_records';

    public $timestamps = false;

    protected $fillable = [
        'bus_id', 'date', 'type', 'cost', 'description',
        'odometer', 'next_due_date',
    ];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'cost' => 'string',
        'next_due_date' => 'date:Y-m-d',
        'created_at' => 'datetime',
    ];

    public function bus(): BelongsTo
    {
        return $this->belongsTo(Bus::class, 'bus_id');
    }
}
