<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentTransportAssignment extends BaseModel
{
    protected $table = 'student_transport_assignments';

    public $timestamps = false;

    protected $fillable = [
        'student_id', 'route_id', 'stop_id', 'direction', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'created_at' => 'datetime',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'student' => 'Student',
            'route' => 'Route',
            'stop' => 'Stop',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(TransportRoute::class, 'route_id');
    }

    public function stop(): BelongsTo
    {
        return $this->belongsTo(TransportStop::class, 'stop_id');
    }
}
