<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Assignment extends BaseModel
{
    protected $table = 'assignments';

    protected $casts = [
        'due_date' => 'date:Y-m-d',
        'is_published' => 'boolean',
        'rubric' => 'array',
    ];

    protected $attributes = [
        'rubric' => '{}',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'klass' => 'Class',
            'subject' => 'Subject',
        ];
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
