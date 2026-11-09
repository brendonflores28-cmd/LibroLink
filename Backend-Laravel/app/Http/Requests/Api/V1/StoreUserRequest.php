<?php

namespace App\Http\Requests\Api\V1;

/**
 * Validates the body of POST /users.
 */
class StoreUserRequest extends BaseUserRequest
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
            // unique:users,email rejects an email that is already taken
            'data.attributes.email' => 'required|email|unique:users,email',
            'data.attributes.isManager' => 'required|boolean',
            'data.attributes.role' => 'sometimes|in:user,faculty,librarian',
            'data.attributes.isActive' => 'sometimes|boolean',
            'data.attributes.dailyQuestionLimit' => 'sometimes|nullable|integer|min:0|max:1000',
            'data.attributes.password' => ['required', 'string', \Illuminate\Validation\Rules\Password::min(8)->letters()->mixedCase()->numbers()],
        ];
    }
}
