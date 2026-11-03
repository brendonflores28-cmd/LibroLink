<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/** FR-02: upload the full-copy PDF (multipart/form-data, field "file"). */
class UploadRecordFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:pdf', 'max:'.config('librolink.max_pdf_kb')],
        ];
    }
}
