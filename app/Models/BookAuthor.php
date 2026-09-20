<?php

namespace App\Models;

class BookAuthor extends BaseModel
{
    protected $table = 'book_authors';

    public $timestamps = false;

    protected $fillable = [
        'name', 'bio',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];
}
