<?php

namespace App\Models;

class Draft extends BaseModel
{
    protected $table = 'drafts';

    public $timestamps = false;

    protected $fillable = [
        'conversation_id', 'user_id', 'content',
    ];
}
