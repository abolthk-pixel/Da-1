<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Assignment extends BaseModel
{
    protected $table = 'assignments';

    protected $fillable = [
        'title', 'description', 'class_id', 'subject_id', 'created_by',
        'due_date', 'due_time', 'attachment_url', 'rubric', 'is_published',
    ];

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
