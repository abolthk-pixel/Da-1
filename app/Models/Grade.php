<?php

namespace App\Models;

use App\Support\Constants;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Grade extends BaseModel
{
    protected $table = 'grades';

    protected $fillable = [
        'student_id', 'subject_id', 'class_id', 'assessment_type',
        'marks', 'max_marks', 'basis', 'source', 'source_exam_id',
        'source_assignment_id', 'comments', 'recorded_by', 'recorded_date',
    ];

    protected $casts = [
        'recorded_date' => 'datetime',
    ];

    /** Serialized as `assessmentTypeLabel` (camelized) on every grade payload. */
    protected $appends = ['assessment_type_label'];

    public function getAssessmentTypeLabelAttribute(): ?string
    {
        return Constants::ASSESSMENT_TYPE_LABEL[$this->assessment_type] ?? $this->assessment_type;
    }

    protected function jsonRelationMap(): array
    {
        return [
            'student' => 'Student',
            'subject' => 'Subject',
            'klass' => 'Class',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function klass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }
}
