<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Installment extends BaseModel
{
    protected $table = 'installments';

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
