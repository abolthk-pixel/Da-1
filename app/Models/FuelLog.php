<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FuelLog extends BaseModel
{
    protected $table = 'fuel_logs';

    public $timestamps = false;

    protected $fillable = [
        'bus_id', 'date', 'liters', 'cost', 'odometer', 'station',
    ];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'liters' => 'string',
        'cost' => 'string',
        'created_at' => 'datetime',
    ];

    public function bus(): BelongsTo
    {
        return $this->belongsTo(Bus::class, 'bus_id');
    }
}
