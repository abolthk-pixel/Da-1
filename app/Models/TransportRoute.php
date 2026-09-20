<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransportRoute extends BaseModel
{
    protected $table = 'transport_routes';

    protected $fillable = [
        'name', 'description', 'bus_id', 'driver_id',
        'start_time', 'end_time', 'status',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'bus' => 'Bus',
            'driver' => 'Driver',
            'stops' => 'Stops',
        ];
    }

    public function bus(): BelongsTo
    {
        return $this->belongsTo(Bus::class, 'bus_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    public function stops(): HasMany
    {
        return $this->hasMany(TransportStop::class, 'route_id');
    }
}
