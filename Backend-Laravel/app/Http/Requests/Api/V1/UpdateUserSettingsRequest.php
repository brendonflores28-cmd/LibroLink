<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the body of PUT /api/v1/settings/me.
 * The body is a flat JSON object of the user's own preferences, for example
 * {"theme": "dark", "recordsPerPage": 25}. Keys are namespaced and values must be
 * scalars; the whole object replaces the user's previous preferences.
 */
class UpdateUserSettingsRequest extends FormRequest
{
    /**
     * Any signed-in user may save their own preferences (SettingPolicy::updateMe()).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Field rules are added in withValidator(), because the keys come from the client.
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * Validate the flat preferences object as a whole: it must be an object (not a
     * list), with at most 50 keys that match a safe pattern and scalar values.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $input = $this->json()->all();

            if (! is_array($input)) {
                $validator->errors()->add('preferences', 'Preferences must be a JSON object.');

                return;
            }

            if (count($input) > 50) {
                $validator->errors()->add('preferences', 'Too many preferences (max 50).');
            }

            foreach ($input as $key => $value) {
                if (! is_string($key) || ! preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,99}$/', (string) $key)) {
                    $validator->errors()->add('preferences', "The key '$key' is invalid. Use letters, numbers or underscores, starting with a letter.");
                }

                if (is_array($value)) {
                    $validator->errors()->add('preferences', "The value of '$key' must be a scalar (string, number or boolean).");
                }

                if (is_string($value) && strlen($value) > 2000) {
                    $validator->errors()->add('preferences', "The value of '$key' is too long (max 2000 characters).");
                }
            }
        });
    }

    /**
     * The validated preferences, as a flat associative array read from the JSON body.
     * Using json()->all() instead of input() excludes URL query parameters.
     */
    public function preferences(): array
    {
        return $this->json()->all() ?? [];
    }
}
