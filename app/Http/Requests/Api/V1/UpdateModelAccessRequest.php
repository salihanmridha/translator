<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\BaseApiRequest;

class UpdateModelAccessRequest extends BaseApiRequest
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
            'is_enabled' => ['required', 'boolean'],
        ];
    }

    /**
     * Get the custom error messages for the defined validation rules.
     */
    public function messages(): array
    {
        return [
            'is_enabled.required' => 'The is enabled field is required.',
            'is_enabled.boolean' => 'The is enabled field must be true or false.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     */
    public function attributes(): array
    {
        return [
            'is_enabled' => 'is enabled',
        ];
    }
}
