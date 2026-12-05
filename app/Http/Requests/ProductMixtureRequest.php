<?php

namespace App\Http\Requests;

use App\Enums\Status;
use App\Rules\IniAmount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductMixtureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'                  => ['required', 'string', 'max:190'],
            'sku'                   => ['nullable', 'string', 'max:100'],
            'fixed_price'           => ['required', new IniAmount(), 'gt:0'],
            'start_at'              => ['nullable', 'date'],
            'end_at'                => ['nullable', 'date', 'after_or_equal:start_at'],
            'status'                => ['required', 'numeric', Rule::in([Status::ACTIVE, Status::INACTIVE])],
            'description'           => ['nullable', 'string', 'max:5000'],
            'items'                 => ['required', 'array', 'min:2'],
            'items.*.product_id'    => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.quantity'      => ['nullable', 'integer', 'min:1', 'max:999'],
        ];
    }
}
