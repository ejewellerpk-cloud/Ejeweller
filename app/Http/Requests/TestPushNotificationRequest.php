<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TestPushNotificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title'       => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:2000'],
            'target'      => ['required', Rule::in(['me', 'user', 'token'])],
            'user_id'     => ['nullable', 'required_if:target,user', 'integer', 'exists:users,id'],
            'fcm_token'   => ['nullable', 'string', 'min:20', 'max:4096'],
            'token_id'    => ['nullable', 'integer', 'exists:user_fcm_tokens,id'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($this->input('target') !== 'token') {
                return;
            }

            if (!$this->filled('token_id') && !$this->filled('fcm_token')) {
                $validator->errors()->add('fcm_token', 'Provide an FCM token or token_id.');
            }
        });
    }
}
