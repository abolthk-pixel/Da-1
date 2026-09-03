<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subject extends BaseModel
{
    protected $table = 'subjects';

    protected function jsonRelationMap(): array
    {
        return [
            'klass' => 'Class',
        ];
    }

    public function klass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }
}
