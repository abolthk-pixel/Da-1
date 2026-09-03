<?php

namespace App\Models;

class GradeCorrection extends BaseModel
{
    protected $table = 'grade_corrections';

    public $timestamps = false;

    protected $casts = [
        'old_marks' => 'string',
        'new_marks' => 'string',
        'created_at' => 'datetime',
    ];
}
