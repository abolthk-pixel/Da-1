<?php

namespace App\Models;

use App\Support\Constants;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Exam extends BaseModel
{
    protected $table = 'exams';

    protected $fillable = [
        'term_id', 'title', 'description', 'class_id', 'subject_id',
        'exam_type', 'exam_date', 'start_time', 'end_time',
        'duration_minutes', 'max_marks', 'weight', 'status', 'created_by',
    ];

    /** Serialized as `examTypeLabel` / `statusLabel` (camelized) on every exam payload. */
    protected $appends = ['exam_type_label', 'status_label'];

    public function getExamTypeLabelAttribute(): ?string
    {
        return Constants::EXAM_TYPE_LABEL[$this->exam_type] ?? $this->exam_type;
    }

    public function getStatusLabelAttribute(): ?string
    {
        return Constants::EXAM_STATUS_LABEL[$this->status] ?? $this->status;
    }

    protected $casts = [
        'exam_date' => 'date:Y-m-d',
        'max_marks' => 'string',
        'weight' => 'string',
        'duration_minutes' => 'integer',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'term' => 'Term',
            'klass' => 'Class',
            'subject' => 'Subject',
        ];
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class, 'term_id');
    }

    public function klass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }
}
