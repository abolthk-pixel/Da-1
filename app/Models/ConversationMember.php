<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConversationMember extends BaseModel
{
    protected $table = 'conversation_members';

    public $timestamps = false;

    protected $fillable = [
        'conversation_id', 'user_id', 'role', 'last_read_at', 'joined_at',
        'is_muted', 'muted_until', 'is_archived', 'is_pinned',
        'pin_order', 'notify_settings',
    ];

    protected $casts = [
        'last_read_at' => 'datetime',
        'joined_at' => 'datetime',
        'is_muted' => 'boolean',
        'muted_until' => 'datetime',
        'is_archived' => 'boolean',
        'is_pinned' => 'boolean',
        'pin_order' => 'integer',
        'notify_settings' => 'array',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'conversation' => 'Conversation',
            'user' => 'User',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
