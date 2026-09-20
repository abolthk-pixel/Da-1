<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Achievement extends BaseModel
{
    protected $table = 'achievements';

    protected $fillable = [
        'student_id', 'teacher_id', 'category_id', 'title', 'description',
        'achievement_type', 'level', 'date', 'issuer', 'attachment_url',
        'is_public', 'is_verified', 'verified_by', 'verified_at', 'created_by',
    ];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'is_public' => 'boolean',
        'is_verified' => 'boolean',
        'verified_at' => 'datetime',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'student' => 'Student',
            'teacher' => 'Teacher',
            'category' => 'Category',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'teacher_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AchievementCategory::class, 'category_id');
    }
}
