<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConversationPinnedMessage extends BaseModel
{
    protected $table = 'conversation_pinned_messages';

    public $timestamps = false;

    protected $fillable = [
        'conversation_id', 'message_id', 'pinned_by',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'message' => 'Message',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(ConversationMessage::class, 'message_id');
    }
}
