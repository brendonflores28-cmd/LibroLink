<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the body of PUT /api/v1/settings/global.
 * The body is a flat object: {"allowDownload": true|false}.
 */
class UpdateGlobalSettingsRequest extends FormRequest
{
    /**
     * Who may send this request is decided by SettingPolicy::updateGlobal()
     * (called from the controller), so this class always allows it.
     */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'allowDownload' => ['required', 'boolean'],
        ];
    }
}
