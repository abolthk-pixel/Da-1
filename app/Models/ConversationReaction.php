<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConversationReaction extends BaseModel
{
    protected $table = 'conversation_reactions';

    public $timestamps = false;

    protected $fillable = [
        'message_id', 'user_id', 'emoji',
    ];

    protected $casts = [
        'created_at' => 'datetime',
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
