<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

abstract class BaseModel extends Model
{
    use Concerns\CamelCaseSerialization;

    /** Guarded by default; controllers whitelist fields explicitly. */
    protected $guarded = [];
}
