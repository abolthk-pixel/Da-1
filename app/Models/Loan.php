<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Loan extends BaseModel
{
    protected $table = 'loans';

    protected $fillable = [
        'copy_id', 'student_id', 'loan_date', 'due_date', 'return_date',
        'status', 'renewed_count', 'fine_amount', 'issued_by',
    ];

    protected $casts = [
        'loan_date' => 'date:Y-m-d',
        'due_date' => 'date:Y-m-d',
        'return_date' => 'date:Y-m-d',
        'renewed_count' => 'integer',
        'fine_amount' => 'string',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'copy' => 'Copy',
            'student' => 'Student',
        ];
    }

    public function copy(): BelongsTo
    {
        return $this->belongsTo(BookCopy::class, 'copy_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }
}
