<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\BaseApiRequest;

class UpdateApiKeyRequest extends BaseApiRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'key_name' => ['sometimes', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'key_name.max' => 'The key name may not be greater than 100 characters.',
            'is_active.boolean' => 'The is active field must be true or false.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     */
    public function attributes(): array
    {
        return [
            'key_name' => 'key name',
            'is_active' => 'is active',
        ];
    }
}
