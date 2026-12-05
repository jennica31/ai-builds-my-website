<?php

namespace App\Http\Requests\Business;

use Illuminate\Foundation\Http\FormRequest;

class UploadFilesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file_category' => ['required', 'in:pdf_document,price_list,brochure,image,product_photo,service_photo'],
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp'],
        ];
    }

    public function messages(): array
    {
        return [
            'files.*.mimes' => 'Only PDF, JPG, JPEG, PNG, and WEBP files are supported.',
            'files.*.max' => 'Each uploaded file must be 10 MB or smaller.',
        ];
    }
}

