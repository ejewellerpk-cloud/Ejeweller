<?php

namespace App\Http\Requests;

use App\Enums\Activity;
use Dipokhalder\Settings\Facades\Settings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SiteRequest extends FormRequest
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
            'site_date_format'                            => ['required', 'string', 'max:190'],
            'site_time_format'                            => ['required', 'string', 'max:190'],
            'site_default_timezone'                       => ['required', 'string', 'max:190'],
            'site_default_ai_agent'                       => ['nullable', 'numeric', 'exists:ai_agents,id'],
            'site_default_currency'                       => ['required', 'numeric', 'exists:currencies,id'],
            'site_currency_position'                      => ['required', 'numeric'],
            'site_digit_after_decimal_point'              => ['required', 'integer', 'min:0', 'max:6'],
            'site_email_verification'                     => ['required', 'numeric'],
            'site_phone_verification'                     => ['required', 'numeric'],
            'site_default_language'                       => ['required', 'numeric', 'exists:languages,id'],
            'site_language_switch'                        => ['required', 'numeric'],
            'site_app_debug'                              => ['required', 'numeric'],
            'site_auto_update'                            => ['nullable', 'numeric'],
            'site_android_app_link'                       => ['nullable', 'string', 'max:190'],
            'site_ios_app_link'                           => ['nullable', 'string', 'max:190'],
            'site_copyright'                              => ['required', 'string', 'max:190'],
            'site_online_payment_gateway'                 => ['required', 'numeric'],
            'site_default_sms_gateway'                    => ['nullable', 'numeric', 'exists:sms_gateways,id'],
            'site_cash_on_delivery'                       => ['required', 'numeric'],
            'site_cod_min_order'                          => ['nullable', 'numeric', 'min:0'],
            'site_cod_max_order'                          => ['nullable', 'numeric', 'min:0'],
            'site_cod_fee'                                => ['nullable', 'numeric', 'min:0'],
            'site_is_return_product_price_add_to_credit' => ['required', 'numeric'],
            'site_whatsapp_status'                        => ['required', 'numeric'],
            'site_facebook_pixel_id'                      => ['required_if:site_facebook_capi_status,' . Activity::ENABLE, 'nullable', 'string', 'max:190'],
            // Blank token = keep existing (UI redacts secrets). Only require when enabling and none saved.
            'site_facebook_capi_token'                    => [
                Rule::requiredIf(fn () => $this->capiTokenRequiredOnEnable()),
                'nullable',
                'string',
                'max:2048',
            ],
            'site_facebook_capi_status'                   => ['nullable', 'numeric'],
            'site_meta_ad_account_id'                     => ['nullable', 'string', 'max:64'],
            'site_meta_page_id'                           => ['nullable', 'string', 'max:64'],
            'site_meta_catalog_id'                        => ['nullable', 'string', 'max:64'],
            'site_meta_marketing_token'                   => ['nullable', 'string', 'max:2048'],
            'site_guest_checkout'                         => ['nullable', 'numeric'],
            'site_default_checkout_country'               => ['nullable', 'string', 'max:190'],
            'site_homepage_theme'                         => ['nullable', 'string', 'in:default,ramadan,eid,wedding,winter'],
            'site_show_stock_out'                         => ['nullable', 'numeric'],
            'site_abandoned_cart_reminder'                => ['nullable', 'numeric'],
        ];
    }

    private function capiTokenRequiredOnEnable(): bool
    {
        if ((int) $this->input('site_facebook_capi_status') !== Activity::ENABLE) {
            return false;
        }

        $incoming = trim((string) $this->input('site_facebook_capi_token', ''));
        if ($incoming !== '' && ! str_starts_with($incoming, '•')) {
            return false;
        }

        $existing = trim((string) (Settings::group('site')->get('site_facebook_capi_token') ?? ''));

        return $existing === '';
    }
}
