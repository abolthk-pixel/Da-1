<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassSubject extends BaseModel
{
    protected $table = 'class_subjects';

    protected $fillable = [
        'class_id', 'subject_id', 'teacher_id',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'teacher' => 'Teacher',
            'klass' => 'Class',
            'subject' => 'Subject',
        ];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'teacher_id');
    }

    public function klass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }
}
