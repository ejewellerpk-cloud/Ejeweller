<?php

namespace App\Http\Requests;

use App\Enums\DiscountType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrderLineDiscountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'discount_type'  => ['required', 'integer', Rule::in([DiscountType::FIXED, DiscountType::PERCENTAGE, 0])],
            'discount_value' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ];
    }
};
