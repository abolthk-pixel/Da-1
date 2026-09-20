<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

abstract class BaseModel extends Model
{
    use Concerns\CamelCaseSerialization;

    /**
     * All child models must define their own $fillable array.
     * This ensures mass-assignment protection by default.
     */
}
