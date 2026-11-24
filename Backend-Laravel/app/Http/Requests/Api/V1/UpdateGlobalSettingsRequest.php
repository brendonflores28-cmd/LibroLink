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
            'allowDownload' => ['required_without:dailyQuestionLimit', 'boolean'],
            // Questions each user may ask the PDF assistant per day (the manager sets it on the Settings page).
            'dailyQuestionLimit' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ];
    }
}
