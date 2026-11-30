<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $guestId = $this->route('guest')?->id ?? $this->route('guest');

        return [
            'name'                  => ['required', 'string', 'max:190'],
            'email'                 => [
                'required',
                'email',
                'max:190',
                Rule::unique('users', 'email')->ignore($guestId)->whereNull('deleted_at'),
            ],
            'password'              => ['nullable', 'string', 'min:6'],
            'password_confirmation' => ['nullable', 'string', 'min:6', 'same:password'],
            'phone'                 => [
                'nullable',
                'string',
                'max:20',
                Rule::unique('users', 'phone')->ignore($guestId)->whereNull('deleted_at'),
            ],
            'status'                => ['required', 'numeric', 'max:24'],
            'country_code'          => ['required', 'string', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return [
            'password_confirmation.same' => 'Password confirmation does not match.',
        ];
    }
}
