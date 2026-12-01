<?php

namespace App\Http\Requests;

use App\Enums\AddressType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrderAddressUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'address_type' => ['nullable', 'integer', Rule::in([AddressType::SHIPPING, AddressType::BILLING])],
            'full_name'    => ['required', 'string', 'max:190'],
            'email'        => ['nullable', 'email', 'max:190'],
            'country_code' => ['nullable', 'string', 'max:20'],
            'phone'        => ['required', 'string', 'max:40'],
            'address'      => ['required', 'string', 'max:1000'],
            'country'      => ['nullable', 'string', 'max:120'],
            'state'        => ['nullable', 'string', 'max:120'],
            'city'         => ['required', 'string', 'max:120'],
            'zip_code'     => ['nullable', 'string', 'max:40'],
            'sync_billing' => ['nullable', 'boolean'],
        ];
    }
}
