<?php

namespace App\Models;

class GradeCorrection extends BaseModel
{
    protected $table = 'grade_corrections';

    public $timestamps = false;

    protected $fillable = [
        'exam_result_id', 'grade_id', 'old_marks', 'new_marks',
        'reason', 'changed_by',
    ];

    protected $casts = [
        'old_marks' => 'string',
        'new_marks' => 'string',
        'created_at' => 'datetime',
    ];
}
