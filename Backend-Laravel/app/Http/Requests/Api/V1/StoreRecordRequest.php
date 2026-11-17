<?php

namespace App\Http\Requests\Api\V1;

use App\Permissions\V1\Abilities;

/**
 * Validates the body of POST /records and POST /users/{user}/records.
 */
class StoreRecordRequest extends BaseRecordRequest
{
    /**
     * Who may send this request is decided later by RecordPolicy (Step 19),
     * so this class always allows it.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Validation rules for creating a record (deny by default).
     * Null-safe so Scribe can read the rules while no user is logged in.
     */
    public function rules(): array
    {
        // Where the author id comes from: the body on /records,
        // or the URL (merged into "user" below) on /users/{user}/records
        $userIdAttr = $this->routeIs('records.store')
            ? 'data.relationships.user.data.id'
            : 'user';

        $user = $this->user();
        $userRule = 'required|integer|exists:users,id';

        $rules = [
            'data' => 'required|array',
            'data.attributes' => 'required|array',
            'data.attributes.title' => 'required|string',
            'data.attributes.abstract' => 'required|string',
            // Optional: staff may set it; for faculty it is ignored and the record is published (A)
            'data.attributes.status' => 'sometimes|string|in:A,C,H,X',
            // Default: the author must be the logged-in user
            $userIdAttr => $user ? $userRule . '|size:' . $user->id : $userRule,
        ];

        // Only the broad ability lifts the restriction (managers)
        if ($user?->tokenCan(Abilities::CreateRecord)) {
            $rules[$userIdAttr] = $userRule;
        }

        return $rules;
    }

    /**
     * Runs before validation. On /users/{user}/records the author id is in the URL,
     * so we copy it into a "user" field that the rules above can validate.
     */
    protected function prepareForValidation(): void
    {
        if ($this->routeIs('users.records.store')) {
            $this->merge([
                'user' => $this->route('user')->getKey(),
            ]);
        }
    }

    /**
     * Descriptions and examples that Scribe shows in the documentation.
     */
    public function bodyParameters(): array
    {
        $documentation = [
            'data.attributes.title' => [
                'description' => 'The record title.',
                'example' => 'Machine Learning for Crop Yield Prediction',
            ],
            'data.attributes.abstract' => [
                'description' => 'The record abstract.',
                'example' => 'This study applies machine learning to predict crop yield.',
            ],
            'data.attributes.status' => [
                'description' => 'Librarians and managers only (A, C, H or X). Ignored for other users: their records are published (A).',
                'example' => 'A',
            ],
        ];

        // The author id is in the body on /records, and in the URL on /users/{user}/records
        if ($this->routeIs('records.store')) {
            $documentation['data.relationships.user.data.id'] = [
                'description' => 'The id of the author assigned to the record.',
                'example' => 1,
            ];
        } else {
            $documentation['user'] = [
                'description' => 'The author id. It is taken from the URL, so repeat the {user} path value.',
                'example' => 1,
            ];
        }

        return $documentation;
    }
}
