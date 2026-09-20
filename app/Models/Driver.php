<?php

namespace App\Models;

class Driver extends BaseModel
{
    protected $table = 'drivers';

    protected $fillable = [
        'name', 'license_number', 'phone', 'emergency_contact',
        'emergency_phone', 'status',
    ];
}
