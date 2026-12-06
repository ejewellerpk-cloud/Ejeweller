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
            'label_print_size_mode'           => ['required', 'string', Rule::in(['preset', 'percent', 'manual'])],
            'label_print_preset'              => ['nullable', 'string', 'max:32'],
            'label_print_width_in'            => ['nullable', 'numeric', 'min:0.5', 'max:12'],
            'label_print_height_in'           => ['nullable', 'numeric', 'min:0.5', 'max:18'],
            'label_print_scale_percent'       => ['nullable', 'numeric', 'min:10', 'max:200'],
            'label_print_margin_left_mm'      => ['nullable', 'numeric', 'min:0', 'max:50'],
            'label_print_margin_right_mm'     => ['nullable', 'numeric', 'min:0', 'max:50'],
            'label_print_margin_top_mm'       => ['nullable', 'numeric', 'min:0', 'max:50'],
            'label_print_margin_bottom_mm'    => ['nullable', 'numeric', 'min:0', 'max:50'],
            'label_print_page_mode'           => ['required', 'string', Rule::in(['label', 'a4'])],
            'label_print_labels_per_page'     => ['nullable', 'integer', 'min:1', 'max:6'],
        ];
    }
}
