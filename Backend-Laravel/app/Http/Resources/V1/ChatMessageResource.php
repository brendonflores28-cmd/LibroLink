<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ChatMessage */
class ChatMessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'type' => 'chat-message',
            'id' => $this->id,
            'attributes' => [
                'question' => $this->question,
                'answer' => $this->answer,
                // [{page, text, score}] - the pages the answer came from (FR-10).
                'sources' => $this->sources ?? [],
                'answeredByLlm' => $this->answered_by_llm,
                // false when the PDF has no answer: the fixed "I can't find an answer..." message, shown as a notice
                'found' => trim((string) $this->answer) !== \App\Models\ChatMessage::NOT_FOUND,
                'createdAt' => $this->created_at,
            ],
        ];
    }
}
