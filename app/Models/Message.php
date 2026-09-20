<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends BaseModel
{
    protected $table = 'messages';

    protected $fillable = [
        'sender_id', 'recipient_id', 'subject', 'content',
        'attachment_url', 'is_read',
    ];

    protected $casts = [
        'is_read' => 'boolean',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'sender' => 'sender',
            'recipient' => 'recipient',
        ];
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }
}
