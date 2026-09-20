<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The `classes` table. Named SchoolClass because `Class` is a reserved
 * PHP keyword and cannot be used as a class name.
 */
class SchoolClass extends BaseModel
{
    protected $table = 'classes';

    protected $fillable = [
        'class_name', 'grade', 'class_teacher_id', 'total_capacity',
    ];

    protected $casts = [
        'grade' => 'string',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'classTeacher' => 'classTeacher',
            'teacherAssignments' => 'teacherAssignments',
        ];
    }

    public function classTeacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'class_teacher_id');
    }

    public function teacherAssignments(): HasMany
    {
        return $this->hasMany(ClassTeacher::class, 'class_id');
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class, 'class_id');
    }
}
