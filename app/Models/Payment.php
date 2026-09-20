<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends BaseModel
{
    protected $table = 'payments';

    public $timestamps = false;

    protected $fillable = [
        'invoice_id', 'student_id', 'amount', 'method', 'type',
        'receipt_no', 'reference', 'paid_at', 'received_by', 'refund_reason',
    ];

    protected $casts = [
        'amount' => 'string',
        'paid_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'invoice' => 'Invoice',
            'student' => 'Student',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }
}
