<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\BaseApiRequest;

class StoreApiKeyRequest extends BaseApiRequest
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
        $userId = $this->user()?->id;

        return [
            'provider_id' => ['required', 'integer', 'exists:ai_providers,id'],
            'key_name' => [
                'required',
                'string',
                'max:100',
                "unique:user_api_keys,key_name,NULL,id,user_id,{$userId}"
            ],
            'api_key' => ['required', 'string', 'min:10'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'provider_id.required' => 'The provider ID is required.',
            'provider_id.exists' => 'The selected provider is invalid.',
            'key_name.required' => 'The key name is required.',
            'key_name.max' => 'The key name may not be greater than 100 characters.',
            'key_name.unique' => 'You already have an API key with this name.',
            'api_key.required' => 'The API key is required.',
            'api_key.min' => 'The API key must be at least 10 characters.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     */
    public function attributes(): array
    {
        return [
            'provider_id' => 'provider ID',
            'key_name' => 'key name',
            'api_key' => 'API key',
        ];
    }
}
