<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransportStop extends BaseModel
{
    protected $table = 'transport_stops';

    public $timestamps = false;

    protected $fillable = [
        'route_id', 'name', 'address', 'latitude', 'longitude',
        'order_index', 'time',
    ];

    protected $casts = [
        'latitude' => 'string',
        'longitude' => 'string',
        'created_at' => 'datetime',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'route' => 'Route',
        ];
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(TransportRoute::class, 'route_id');
    }
}
