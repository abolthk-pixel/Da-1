<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserPrivacy extends BaseModel
{
    protected $table = 'user_privacy';

    public $timestamps = false;

    protected $fillable = [
        'user_id', 'message_from', 'add_to_groups',
        'see_online', 'see_last_seen', 'see_profile',
    ];

    protected $casts = [
        'see_online' => 'boolean',
        'see_last_seen' => 'boolean',
        'see_profile' => 'boolean',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'user' => 'User',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
