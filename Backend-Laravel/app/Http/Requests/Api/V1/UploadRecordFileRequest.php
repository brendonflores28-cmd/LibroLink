<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/** FR-02: upload the full-copy PDF (multipart/form-data, field "file"). */
class UploadRecordFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->tokenCan(\App\Permissions\V1\Abilities::UploadFile);
    }

    public function rules(): array
    {
        return [
            'file' => [
                'required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:'.config('librolink.max_pdf_kb'),
                // The first bytes of a real PDF are "%PDF-"
                function (string $attribute, mixed $value, \Closure $fail) {
                    $head = $value instanceof \Illuminate\Http\UploadedFile ? (string) @file_get_contents($value->getRealPath(), false, null, 0, 5) : '';

                    if ($head !== '%PDF-') {
                        $fail('The file is not a valid PDF.');
                    }
                },
            ],
        ];
    }
}
