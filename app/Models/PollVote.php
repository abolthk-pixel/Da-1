<?php

namespace App\Models;

class PollVote extends BaseModel
{
    protected $table = 'poll_votes';

    public $timestamps = false;

    protected $casts = [
        'created_at' => 'datetime',
    ];
}
