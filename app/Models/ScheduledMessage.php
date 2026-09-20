<?php

namespace App\Models;

class ScheduledMessage extends BaseModel
{
    protected $table = 'scheduled_messages';

    protected $fillable = [
        'conversation_id', 'sender_id', 'content', 'attachments',
        'reply_to_id', 'kind', 'silent', 'send_when_online',
        'scheduled_for', 'sent_at', 'cancelled_at',
    ];

    protected $casts = [
        'attachments' => 'array',
        'silent' => 'boolean',
        'send_when_online' => 'boolean',
        'scheduled_for' => 'datetime',
        'sent_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];
}
