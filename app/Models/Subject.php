<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subject extends BaseModel
{
    protected $table = 'subjects';

    protected $fillable = [
        'subject_code', 'subject_name', 'credit_hours', 'description',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'klass' => 'Class',
        ];
    }

    public function klass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }
}
