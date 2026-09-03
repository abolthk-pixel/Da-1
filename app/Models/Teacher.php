<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Teacher extends BaseModel
{
    protected $table = 'teachers';

    protected $casts = [
        'joining_date' => 'date:Y-m-d',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'user' => 'User',
            'homeroomClasses' => 'homeroomClasses',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function homeroomClasses()
    {
        return $this->hasMany(SchoolClass::class, 'class_teacher_id');
    }
}
