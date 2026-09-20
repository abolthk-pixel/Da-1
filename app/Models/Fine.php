<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Fine extends BaseModel
{
    protected $table = 'fines';

    public $timestamps = false;

    protected $fillable = [
        'loan_id', 'student_id', 'amount', 'reason',
        'is_paid', 'paid_at',
    ];

    protected $casts = [
        'amount' => 'string',
        'is_paid' => 'boolean',
        'paid_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'loan' => 'Loan',
            'student' => 'Student',
        ];
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class, 'loan_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }
}
