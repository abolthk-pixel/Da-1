<?php

namespace App\Models;

class AcademicTerm extends BaseModel
{
    protected $table = 'academic_terms';

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'is_active' => 'boolean',
    ];
}
