<?php

namespace App\Http\Requests\Api;

use App\Services\ActivityLogger;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Validates the data sent to POST /api/v1/auth/register.
 */
class RegisterUserRequest extends FormRequest
{
    /**
     * Anyone may call this endpoint, so authorization always passes.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The validation rules. On failure Laravel stops here and returns 422.
     */
    public function rules(): array
    {
        return [
            'name'     => ['required', 'string', 'max:255'],
            // unique:users,email rejects an email that is already registered
            'email'    => ['required', 'email', 'max:255', 'unique:users,email'],
            // confirmed requires a matching password_confirmation field
            'password' => ['required', 'string', Password::min(8)->letters()->mixedCase()->numbers(), 'confirmed'],
        ];
    }

    /** A refused registration is written to the session logs (e-mail and the fields that failed, never the password). */
    protected function failedValidation(Validator $validator): void
    {
        ActivityLogger::log('register_failed', details: [
            'email' => (string) $this->input('email'),
            'fields' => array_keys($validator->errors()->toArray()),
        ]);

        parent::failedValidation($validator);
    }
}
