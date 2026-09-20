<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassTeacher extends BaseModel
{
    protected $table = 'class_teachers';

    protected $fillable = [
        'class_id', 'teacher_id', 'role', 'subject_id', 'status',
        'start_date', 'end_date', 'notes',
    ];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'teacher' => 'Teacher',
            'subject' => 'Subject',
            'klass' => 'Class',
        ];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'teacher_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function klass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }
}
