<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Validation\Rule;

/**
 * Validates the body of PUT /users/{user}: every field is required.
 */
class ReplaceUserRequest extends BaseUserRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'data' => 'required|array',
            'data.attributes' => 'required|array',
            'data.attributes.name' => 'required|string',
            'data.attributes.email' => [
                'required',
                'email',
                // The email must be unique, except for the user being replaced
                Rule::unique('users', 'email')->ignore($this->route('user')),
            ],
            'data.attributes.isManager' => 'required|boolean',
            'data.attributes.role' => 'sometimes|in:user,faculty,librarian',
            'data.attributes.isActive' => 'sometimes|boolean',
            'data.attributes.dailyQuestionLimit' => 'sometimes|nullable|integer|min:0|max:1000',
            'data.attributes.password' => ['required', 'string', \Illuminate\Validation\Rules\Password::min(8)->letters()->mixedCase()->numbers()],
        ];
    }
}
