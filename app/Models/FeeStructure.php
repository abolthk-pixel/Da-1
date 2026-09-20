<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeeStructure extends BaseModel
{
    protected $table = 'fee_structures';

    protected $fillable = [
        'title', 'class_id', 'amount', 'recurrence', 'academic_year',
        'academic_term_id', 'description', 'is_active',
    ];

    protected $casts = [
        'amount' => 'string',
        'is_active' => 'boolean',
        'academic_year' => 'integer',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'klass' => 'Class',
            'term' => 'Term',
        ];
    }

    public function klass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class, 'academic_term_id');
    }
}
