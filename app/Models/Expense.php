<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends BaseModel
{
    protected $table = 'expenses';

    protected $fillable = [
        'title', 'category', 'amount', 'vendor_id', 'budget_id',
        'expense_date', 'receipt_url', 'notes', 'paid_by',
    ];

    protected $casts = [
        'amount' => 'string',
        'expense_date' => 'date:Y-m-d',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'vendor' => 'Vendor',
            'budget' => 'Budget',
        ];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class, 'budget_id');
    }
}
