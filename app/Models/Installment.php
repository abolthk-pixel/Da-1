<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Installment extends BaseModel
{
    protected $table = 'installments';

    protected $fillable = [
        'invoice_id', 'part_no', 'amount', 'due_date',
        'is_paid', 'paid_at', 'paid_by',
    ];

    protected $casts = [
        'amount' => 'string',
        'due_date' => 'date:Y-m-d',
        'is_paid' => 'boolean',
        'paid_at' => 'datetime',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'invoice' => 'Invoice',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_id');
    }
}
