<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends BaseModel
{
    protected $table = 'conversations';

    protected $fillable = [
        'type', 'name', 'avatar_url', 'description', 'is_public',
        'created_by', 'source_type', 'source_id', 'settings',
    ];

    protected $casts = [
        'is_public' => 'boolean',
        'settings' => 'array',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'creator' => 'Creator',
            'members' => 'Members',
            'messages' => 'Messages',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function members(): HasMany
    {
        return $this->hasMany(ConversationMember::class, 'conversation_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ConversationMessage::class, 'conversation_id');
    }
}
