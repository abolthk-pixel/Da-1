<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SchoolSettings extends BaseModel
{
    protected $table = 'school_settings';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = [
        'school_name', 'school_code', 'contact_email', 'contact_phone',
        'address', 'logo_url', 'current_academic_year', 'grading_max',
        'passing_score', 'currency', 'currency_symbol', 'default_theme',
    ];

    protected $casts = [
        'current_academic_year' => 'integer',
    ];
}
