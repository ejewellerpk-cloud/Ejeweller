<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize() : bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $email = trim((string) $this->input('email', ''));
        $phone = trim((string) $this->input('phone', ''));

        $this->merge([
            'email' => $email !== '' ? $email : null,
            'phone' => $phone !== '' ? $phone : null,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $customerId = $this->route('customer')?->id ?? $this->route('customer.id');

        return [
            'name'                  => ['required', 'string', 'max:190'],
            'email'                 => [
                'nullable',
                'required_without:phone',
                'email',
                'max:190',
                Rule::unique("users", "email")->ignore($customerId)->whereNull('deleted_at')
            ],
            'password'              => [
                'nullable',
                'string',
                'min:6',
            ],
            'username'              => [
                'nullable',
                'max:190',
                Rule::unique("users", "username")->ignore($customerId)->whereNull('deleted_at')
            ],
            'device_token'          => ['nullable', 'string'],
            'web_token'             => ['nullable', 'string'],
            'password_confirmation' => [
                'nullable',
                'required_with:password',
                'string',
                'min:6',
                'same:password',
            ],
            'phone'                 => [
                'nullable',
                'required_without:email',
                'string',
                'max:20',
                Rule::unique("users", "phone")->ignore($customerId)->whereNull('deleted_at')
            ],
            'status'                => ['required', 'numeric', 'max:24'],
            'country_code'          => ['required', 'string', 'max:20'],
        ];
    }

    public function messages(){
        return [
            'password_confirmation.same' => 'Password confirmation does not match.',
            'email.required_without' => 'Email or phone is required.',
            'phone.required_without' => 'Phone or email is required.',
        ];
    }
}
