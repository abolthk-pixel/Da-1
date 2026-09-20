<?php

namespace App\Models;

class Vendor extends BaseModel
{
    protected $table = 'vendors';

    protected $fillable = [
        'name', 'category', 'contact_person', 'phone', 'email',
        'address', 'notes',
    ];
}
