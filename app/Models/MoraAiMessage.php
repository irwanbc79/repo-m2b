<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MoraAiMessage extends Model
{
    protected $fillable = [
        'conversation_id',
        'role',
        'content',
        'model',
        'prompt_tokens',
        'completion_tokens',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(MoraAiConversation::class, 'conversation_id');
    }
}
