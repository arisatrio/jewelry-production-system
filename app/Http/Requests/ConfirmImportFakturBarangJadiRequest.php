<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ConfirmImportFakturBarangJadiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'preview_token' => [
                'required',
                'string',
                'uuid',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'preview_token.required' => 'Token pratinjau wajib diisi.',
            'preview_token.uuid' => 'Token pratinjau tidak valid.',
        ];
    }
}