<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['chat_session_id', 'question', 'answer', 'sources', 'answered_by_llm'])]
class ChatMessage extends Model
{
    protected function casts(): array
    {
        return [
            'sources' => 'array',
            'answered_by_llm' => 'boolean',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ChatSession::class, 'chat_session_id');
    }
}
