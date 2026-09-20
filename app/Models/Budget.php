<?php

namespace App\Models;

class Budget extends BaseModel
{
    protected $table = 'budgets';

    protected $fillable = [
        'title', 'category', 'year', 'amount', 'notes',
    ];

    protected $casts = [
        'amount' => 'string',
        'year' => 'integer',
    ];
}
