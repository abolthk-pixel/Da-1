<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventAttendee extends BaseModel
{
    protected $table = 'event_attendees';

    public $timestamps = false;

    protected $fillable = [
        'event_id', 'user_id', 'status',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'attendeeUser' => 'attendeeUser',
        ];
    }

    public function attendeeUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
