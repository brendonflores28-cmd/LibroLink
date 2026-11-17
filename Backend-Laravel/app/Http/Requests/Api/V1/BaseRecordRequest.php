<?php

namespace App\Http\Requests\Api\V1;

use App\Permissions\V1\Abilities;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared by every record request (store, replace, update).
 */
class BaseRecordRequest extends FormRequest
{
    /**
     * Converts the nested JSON:API payload into database columns.
     * Only keys that were actually sent are returned, which is what makes PATCH work.
     *
     * Example: data.attributes.title  ->  title
     */
    public function mappedAttributes(array $otherAttributes = []): array
    {
        // JSON path in the request  =>  column in the records table
        $attributeMap = array_merge([
            'data.attributes.title' => 'title',
            'data.attributes.abstract' => 'abstract',
            'data.attributes.status' => 'status',
            'data.relationships.user.data.id' => 'user_id',
        ], $otherAttributes);

        $attributesToUpdate = [];

        foreach ($attributeMap as $key => $attribute) {
            // Keep the value only if the client sent that field
            if ($this->has($key)) {
                $attributesToUpdate[$attribute] = $this->input($key);
            }
        }

        // Only librarians and managers set the status. For everybody else the field is
        // ignored: new records are published by default and a hold cannot be changed.
        if (! $this->canSetStatus()) {
            unset($attributesToUpdate['status']);
        }

        return $attributesToUpdate;
    }

    protected function canSetStatus(): bool
    {
        return (bool) $this->user()?->tokenCan(Abilities::UpdateRecord);
    }

    /**
     * Custom validation messages. The key format is "field.rule".
     */
    public function messages(): array
    {
        return [
            'data.attributes.status.in' => 'The data.attributes.status value is invalid. Please use A, C, H, or X.',
        ];
    }
}
