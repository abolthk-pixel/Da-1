<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchoolEvent extends BaseModel
{
    protected $table = 'events';

    protected $fillable = [
        'title', 'description', 'event_type', 'start_at', 'end_at',
        'all_day', 'recurring_rule', 'color', 'location', 'room_id',
        'class_id', 'related_exam_id', 'related_assignment_id',
        'created_by', 'is_public',
    ];

    protected $casts = [
        'start_at' => 'datetime',
        'end_at' => 'datetime',
        'all_day' => 'boolean',
        'is_public' => 'boolean',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'room' => 'Room',
            'klass' => 'Class',
            'attendees' => 'Attendees',
        ];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }

    public function klass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function attendees(): HasMany
    {
        return $this->hasMany(EventAttendee::class, 'event_id');
    }
}
