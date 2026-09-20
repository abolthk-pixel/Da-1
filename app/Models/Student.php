<?php

namespace App\Models;

use App\Support\Constants;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Student extends BaseModel
{
    protected $table = 'students';

    protected $fillable = [
        'user_id', 'student_id', 'date_of_birth', 'gender', 'address',
        'city', 'state', 'zip_code', 'parent_id', 'parent_name',
        'parent_phone', 'class_id', 'enrollment_date', 'status',
    ];

    /** Serialized as `statusLabel` (camelized) on every student payload. */
    protected $appends = ['status_label'];

    public function getStatusLabelAttribute(): ?string
    {
        return Constants::STUDENT_STATUS_LABEL[$this->status] ?? $this->status;
    }

    protected $casts = [
        'date_of_birth' => 'date:Y-m-d',
        'enrollment_date' => 'date:Y-m-d',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'user' => 'User',
            'klass' => 'Class',
            'parent' => 'parent',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function klass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_id');
    }
}
