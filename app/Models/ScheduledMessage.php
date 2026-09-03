<?php

namespace App\Models;

class ScheduledMessage extends BaseModel
{
    protected $table = 'scheduled_messages';

    protected $casts = [
        'attachments' => 'array',
        'silent' => 'boolean',
        'send_when_online' => 'boolean',
        'scheduled_for' => 'datetime',
        'sent_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];
}
