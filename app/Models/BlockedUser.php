<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlockedUser extends BaseModel
{
    protected $table = 'blocked_users';

    public $timestamps = false;

    protected $fillable = ['blocker_id', 'blocked_id', 'reason'];

    protected function jsonRelationMap(): array
    {
        return [
            'blocker' => 'Blocker',
            'blocked' => 'Blocked',
        ];
    }

    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocker_id');
    }

    public function blocked(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_id');
    }
}
