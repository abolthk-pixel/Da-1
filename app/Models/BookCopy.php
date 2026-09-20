<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BookCopy extends BaseModel
{
    protected $table = 'book_copies';

    public $timestamps = false;

    protected $fillable = [
        'book_id', 'copy_code', 'status', 'acquired_date',
    ];

    protected $casts = [
        'acquired_date' => 'date:Y-m-d',
        'created_at' => 'datetime',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'book' => 'Book',
        ];
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class, 'book_id');
    }

    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class, 'copy_id');
    }
}
