<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ConversationMessage extends BaseModel
{
    protected $table = 'conversation_messages';

    protected $fillable = [
        'conversation_id', 'sender_id', 'reply_to_id',
        'forwarded_from_id', 'poll_id', 'client_key', 'kind',
        'content', 'attachments', 'is_edited', 'silent',
        'scheduled_for', 'deleted_for_user_id', 'deleted_at',
    ];

    protected $casts = [
        'attachments' => 'array',
        'is_edited' => 'boolean',
        'silent' => 'boolean',
        'scheduled_for' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'conversation' => 'Conversation',
            // Sequelize alias was lowercase 'sender' in the messenger API
            'sender' => 'sender',
            'replyTo' => 'replyTo',
            'poll' => 'Poll',
            'reactions' => 'reactions',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(ConversationMessage::class, 'reply_to_id');
    }

    public function forwardedFrom(): BelongsTo
    {
        return $this->belongsTo(ConversationMessage::class, 'forwarded_from_id');
    }

    public function poll(): BelongsTo
    {
        return $this->belongsTo(Poll::class, 'poll_id');
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(ConversationReaction::class, 'message_id');
    }
}
