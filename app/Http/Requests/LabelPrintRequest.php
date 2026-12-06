<?php

namespace App\Http\Requests;

use App\Enums\Activity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LabelPrintRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'label_print_apply_shipping_slip' => ['required', 'numeric', Rule::in([Activity::ENABLE, Activity::DISABLE])],
            'label_print_apply_postex_airway' => ['required', 'numeric', Rule::in([Activity::ENABLE, Activity::DISABLE])],
            'label_print_scale_percent'       => ['required', 'numeric', 'min:10', 'max:200'],
            'label_print_margin_left_mm'      => ['nullable', 'numeric', 'min:0', 'max:50'],
            'label_print_margin_right_mm'     => ['nullable', 'numeric', 'min:0', 'max:50'],
        ];
    }
}
