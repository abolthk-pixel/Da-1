<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Appointment extends BaseModel
{
    protected $table = 'appointments';

    protected $casts = [
        'date_time' => 'datetime',
        'duration_minutes' => 'integer',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'parent' => 'Parent',
            'student' => 'Student',
            'teacher' => 'Teacher',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'teacher_id');
    }
}
