<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Poll extends BaseModel
{
    protected $table = 'polls';

    protected $fillable = [
        'conversation_id', 'created_by', 'question', 'is_anonymous',
        'multiple_choice', 'is_closed', 'closes_at',
    ];

    protected $casts = [
        'is_anonymous' => 'boolean',
        'multiple_choice' => 'boolean',
        'is_closed' => 'boolean',
        'closes_at' => 'datetime',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'options' => 'Options',
            'votes' => 'Votes',
        ];
    }

    public function options(): HasMany
    {
        return $this->hasMany(PollOption::class, 'poll_id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(PollVote::class, 'poll_id');
    }
}
