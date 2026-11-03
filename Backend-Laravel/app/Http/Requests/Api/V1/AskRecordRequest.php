<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/** FR-09: a question about the opened paper. */
class AskRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'min:3', 'max:1000'],
            'sessionId' => ['sometimes', 'nullable', 'integer', 'exists:chat_sessions,id'],
        ];
    }
}
