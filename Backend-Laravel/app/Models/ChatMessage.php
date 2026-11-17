<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['chat_session_id', 'question', 'answer', 'sources', 'answered_by_llm'])]
class ChatMessage extends Model
{
    /** The only reply when the selected PDF has no answer (also the exact sentence the NLP service returns). */
    public const NOT_FOUND = "I can't find an answer to that in this document. Please ask about the content of this PDF.";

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
