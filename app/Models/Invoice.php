<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends BaseModel
{
    protected $table = 'invoices';

    protected $casts = [
        'amount' => 'string',
        'discount_amount' => 'string',
        'due_date' => 'date:Y-m-d',
        'is_recurring' => 'boolean',
        'academic_year' => 'integer',
        'issued_at' => 'datetime',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'student' => 'Student',
            'scholarship' => 'Scholarship',
            'feeStructure' => 'FeeStructure',
            'payments' => 'Payments',
            'installments' => 'Installments',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function scholarship(): BelongsTo
    {
        return $this->belongsTo(Scholarship::class, 'scholarship_id');
    }

    public function feeStructure(): BelongsTo
    {
        return $this->belongsTo(FeeStructure::class, 'fee_structure_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'invoice_id');
    }

    public function installments(): HasMany
    {
        return $this->hasMany(Installment::class, 'invoice_id');
    }
}
