<?php

namespace App\Models;

class BookCategory extends BaseModel
{
    protected $table = 'book_categories';

    public $timestamps = false;

    protected $casts = [
        'created_at' => 'datetime',
    ];
}
