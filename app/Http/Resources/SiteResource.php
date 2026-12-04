<?php

namespace App\Http\Resources;


use Illuminate\Http\Resources\Json\JsonResource;

class SiteResource extends JsonResource
{

    public $info;

    public function __construct($info)
    {
        parent::__construct($info);
        $this->info = $info;
    }

    /**
     * Transform the resource into an array.
     *
     * @param \Illuminate\Http\Request $request
     * @return array
     */
    public function toArray($request): array
    {
        return [
            "site_date_format"                           => $this->info['site_date_format'],
            "site_time_format"                           => $this->info['site_time_format'],
            "site_default_timezone"                      => $this->info['site_default_timezone'],
            'site_default_ai_agent'                      => $this->info['site_default_ai_agent'],
            "site_default_currency"                      => $this->info['site_default_currency'],
            "site_default_currency_symbol"               => $this->info['site_default_currency_symbol'],
            "site_currency_position"                     => $this->info['site_currency_position'],
            "site_digit_after_decimal_point"             => $this->info['site_digit_after_decimal_point'],
            "site_email_verification"                    => $this->info['site_email_verification'],
            "site_phone_verification"                    => $this->info['site_phone_verification'],
            "site_default_language"                      => $this->info['site_default_language'],
            "site_language_switch"                       => $this->info['site_language_switch'],
            "site_app_debug"                             => $this->info['site_app_debug'],
            "site_auto_update"                           => $this->info['site_auto_update'],
            "site_android_app_link"                      => $this->info['site_android_app_link'],
            "site_ios_app_link"                          => $this->info['site_ios_app_link'],
            "site_copyright"                             => $this->info['site_copyright'],
            "site_online_payment_gateway"                => $this->info['site_online_payment_gateway'],
            "site_default_sms_gateway"                   => $this->info['site_default_sms_gateway'],
            "site_cash_on_delivery"                      => $this->info['site_cash_on_delivery'],
            "site_is_return_product_price_add_to_credit" => $this->info['site_is_return_product_price_add_to_credit'] ?? null,
            "site_guest_checkout"                        => $this->info['site_guest_checkout'] ?? 10,
            "site_default_checkout_country"              => $this->stringSetting($this->info['site_default_checkout_country'] ?? null, 'Pakistan'),
            "site_whatsapp_status"                       => $this->info['site_whatsapp_status'] ?? 10,
            "site_facebook_pixel_id"                     => $this->info['site_facebook_pixel_id'] ?? '',
            // Never return raw Meta tokens to the browser — only configured flags + empty write fields.
            "site_facebook_capi_token"                   => '',
            "site_facebook_capi_token_set"               => $this->secretIsSet($this->info['site_facebook_capi_token'] ?? null),
            "site_facebook_capi_status"                  => $this->info['site_facebook_capi_status'] ?? 10,
            "site_meta_ad_account_id"                    => $this->info['site_meta_ad_account_id'] ?? '',
            "site_meta_page_id"                          => $this->info['site_meta_page_id'] ?? '',
            "site_meta_catalog_id"                       => $this->info['site_meta_catalog_id'] ?? '',
            "site_meta_marketing_token"                  => '',
            "site_meta_marketing_token_set"              => $this->secretIsSet($this->info['site_meta_marketing_token'] ?? null),
            "site_homepage_theme"                        => $this->info['site_homepage_theme'] ?? 'default',
            "site_show_stock_out"                        => isset($this->info['site_show_stock_out']) ? (int) $this->info['site_show_stock_out'] : \App\Enums\Activity::ENABLE,
            "site_abandoned_cart_reminder"               => isset($this->info['site_abandoned_cart_reminder']) ? (int) $this->info['site_abandoned_cart_reminder'] : \App\Enums\Activity::ENABLE,
        ];
    }

    private function stringSetting(mixed $value, string $default = ''): string
    {
        if (is_array($value)) {
            $value = $value['$value'] ?? $value['name'] ?? null;
        }

        if (is_string($value)) {
            $value = trim($value);
            return $value !== '' ? $value : $default;
        }

        return $default;
    }

    private function secretIsSet(mixed $value): bool
    {
        if (is_array($value)) {
            $value = $value['$value'] ?? null;
        }

        return is_string($value) && trim($value) !== '';
    }
}
