<?php

namespace App\Models;

use App\Support\Constants;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends BaseModel
{
    protected $table = 'attendance';

    protected $fillable = [
        'student_id', 'class_id', 'attendance_date', 'status',
        'remarks', 'marked_by',
    ];

    /** Serialized as `statusLabel` (camelized) on every attendance payload. */
    protected $appends = ['status_label'];

    public function getStatusLabelAttribute(): ?string
    {
        return Constants::ATTENDANCE_STATUS_LABEL[$this->status] ?? $this->status;
    }

    protected $casts = [
        'attendance_date' => 'date:Y-m-d',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'student' => 'Student',
            'klass' => 'Class',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function klass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }
}
