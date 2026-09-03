<?php

namespace App\Models;

class Budget extends BaseModel
{
    protected $table = 'budgets';

    protected $casts = [
        'amount' => 'string',
        'year' => 'integer',
    ];
}
