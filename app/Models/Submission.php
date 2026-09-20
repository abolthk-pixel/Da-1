<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Submission extends BaseModel
{
    protected $table = 'submissions';

    protected $fillable = [
        'assignment_id', 'student_id', 'submission_date', 'file_url',
        'status', 'grade', 'basis', 'feedback', 'graded_by', 'graded_date',
    ];

    protected $casts = [
        'submission_date' => 'datetime',
        'graded_date' => 'datetime',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'student' => 'Student',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }
}
