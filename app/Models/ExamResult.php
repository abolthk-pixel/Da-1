<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamResult extends BaseModel
{
    protected $table = 'exam_results';

    protected $fillable = [
        'exam_id', 'student_id', 'marks', 'max_marks', 'comments',
        'is_finalized', 'finalized_by', 'finalized_at', 'graded_by',
    ];

    protected $casts = [
        'marks' => 'string',
        'max_marks' => 'string',
        'is_finalized' => 'boolean',
        'finalized_at' => 'datetime',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'exam' => 'Exam',
            'student' => 'Student',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class, 'exam_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }
}
