<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Scholarship extends BaseModel
{
    protected $table = 'scholarships';

    protected $fillable = [
        'title', 'type', 'value', 'student_id', 'description', 'is_active',
    ];

    protected $casts = [
        'value' => 'string',
        'is_active' => 'boolean',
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
