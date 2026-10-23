<?php

namespace App\Http\Requests\Api\V1;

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
     * Validation rules for updating a record. "sometimes" means:
     * validate the field only when it was sent.
     */
    public function rules(): array
    {
        return [
            'data.attributes.title' => 'sometimes|string',
            'data.attributes.abstract' => 'sometimes|string',
            'data.attributes.status' => 'sometimes|string|in:A,C,H,X',
            'data.relationships.user.data.id' => 'sometimes|integer|exists:users,id',
        ];
    }
}
