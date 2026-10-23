<?php

namespace App\Http\Requests\Api\V1;

use App\Permissions\V1\Abilities;

/**
 * Validates the body of PATCH /records/{record}: only the fields sent are checked.
 */
class UpdateRecordRequest extends BaseRecordRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Validation rules for updating a record (deny by default). "sometimes" means:
     * validate the field only when it was sent.
     * Null-safe so Scribe can read the rules while no user is logged in.
     */
    public function rules(): array
    {
        $rules = [
            'data.attributes.title' => 'sometimes|string',
            'data.attributes.abstract' => 'sometimes|string',
            'data.attributes.status' => 'sometimes|string|in:A,C,H,X',
            // Default: nobody may change the author
            'data.relationships.user.data.id' => 'prohibited',
        ];

        // Only the broad ability lifts the restriction (managers)
        if ($this->user()?->tokenCan(Abilities::UpdateRecord)) {
            $rules['data.relationships.user.data.id'] = 'sometimes|integer|exists:users,id';
        }

        return $rules;
    }
}
