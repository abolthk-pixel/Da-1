<?php

namespace App\Models;

class PollVote extends BaseModel
{
    protected $table = 'poll_votes';

    public $timestamps = false;

    protected $fillable = [
        'poll_id', 'option_id', 'user_id',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];
}
