<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SchoolSettings extends BaseModel
{
    protected $table = 'school_settings';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $casts = [
        'current_academic_year' => 'integer',
    ];
}
