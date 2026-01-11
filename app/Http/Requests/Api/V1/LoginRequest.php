<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\BaseApiRequest;
use Illuminate\Validation\Rules\Password;

class LoginRequest extends BaseApiRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array
     */
    public function messages(): array
    {
        return [
            'email.required' => 'Email address is required.',
            'email.email' => 'Please provide a valid email address.',
            'password.required' => 'Password is required.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array
     */
    public function attributes(): array
    {
        return [
            'email' => 'email address',
            'password' => 'password',
        ];
    }

    /**
     * Get the validated data with additional processing.
     *
     * @return array
     */
    public function getValidatedWith(): array
    {
        $data = $this->validated();


        // Set default remember value if not provided
        if (!isset($data['remember'])) {
            $data['remember'] = false;
        }

        return $data;
    }
}
