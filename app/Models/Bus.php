<?php

namespace App\Models;

class Bus extends BaseModel
{
    protected $table = 'buses';

    protected $fillable = [
        'bus_number', 'plate_number', 'model', 'capacity', 'status',
    ];
}
