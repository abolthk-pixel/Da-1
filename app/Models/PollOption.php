<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class PollOption extends BaseModel
{
    protected $table = 'poll_options';

    public $timestamps = false;

    protected $fillable = [
        'poll_id', 'text',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'votes' => 'Votes',
        ];
    }

    public function votes(): HasMany
    {
        return $this->hasMany(PollVote::class, 'option_id');
    }
}
