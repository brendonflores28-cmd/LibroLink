<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Validation\Rule;

/**
 * Validates the body of PATCH /users/{user}: only the fields sent are checked.
 */
class UpdateUserRequest extends BaseUserRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'data.attributes.name' => 'sometimes|string',
            'data.attributes.email' => [
                'sometimes',
                'email',
                Rule::unique('users', 'email')->ignore($this->route('user')),
            ],
            'data.attributes.isManager' => 'sometimes|boolean',
            'data.attributes.role' => 'sometimes|in:user,faculty,librarian',
            'data.attributes.isActive' => 'sometimes|boolean',
            'data.attributes.dailyQuestionLimit' => 'sometimes|nullable|integer|min:0|max:1000',
            'data.attributes.password' => ['sometimes', 'string', \Illuminate\Validation\Rules\Password::min(8)->letters()->mixedCase()->numbers()],
        ];
    }
}
