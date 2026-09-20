<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MessageReport extends BaseModel
{
    protected $table = 'message_reports';

    protected $fillable = [
        'message_id', 'reporter_id', 'reason', 'status',
        'handled_by', 'handled_at',
    ];

    protected function jsonRelationMap(): array
    {
        return [
            'message' => 'Message',
            'reporter' => 'Reporter',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(ConversationMessage::class, 'message_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }
}
