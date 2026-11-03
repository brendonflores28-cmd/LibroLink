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
                'createdAt' => $this->created_at,
            ],
        ];
    }
}
