<?php

namespace App\Http\Resources;

use App\Libraries\AppLibrary;
use App\Models\ThemeSetting;
use Illuminate\Http\Resources\Json\JsonResource;

class SettingResource extends JsonResource
{

    public array $info;

    /** @var \Illuminate\Support\Collection<string, ThemeSetting>|null */
    private $themeImagesByKey = null;

    public function __construct($info)
    {
        parent::__construct($info);
        $this->info = $info;
    }

    public function toArray($request): array
    {
        return [
            'app_version'                           => AppLibrary::appVersion(),
            'company_name'                          => $this->info['company_name'],
            'company_email'                         => $this->info['company_email'],
            "company_calling_code"                  => $this->info['company_calling_code'],
            'company_phone'                         => $this->info['company_phone'],
            'company_country_code'                  => $this->info['company_country_code'],
            'company_address'                       => $this->info['company_address'],
            'site_default_language'                 => $this->info['site_default_language'],
            'site_android_app_link'                 => $this->info['site_android_app_link'],
            'site_ios_app_link'                     => $this->info['site_ios_app_link'],
            'site_copyright'                        => $this->info['site_copyright'],
            'site_currency_position'                => $this->info['site_currency_position'],
            'site_digit_after_decimal_point'        => $this->info['site_digit_after_decimal_point'],
            'site_default_currency_symbol'          => $this->info['site_default_currency_symbol'],
            'site_phone_verification'               => $this->info['site_phone_verification'],
            'site_email_verification'               => $this->info['site_email_verification'],
            'site_language_switch'                  => $this->info['site_language_switch'],
            'site_online_payment_gateway'           => $this->info['site_online_payment_gateway'],
            'site_cash_on_delivery'                 => $this->info['site_cash_on_delivery'],
            'site_cod_min_order'                    => (float) ($this->info['site_cod_min_order'] ?? 0),
            'site_cod_max_order'                    => (float) ($this->info['site_cod_max_order'] ?? 0),
            'site_cod_fee'                          => (float) ($this->info['site_cod_fee'] ?? 0),
            'shipping_setup_method'                 => $this->info['shipping_setup_method'],
            'shipping_setup_flat_rate_wise_cost'    => $this->info['shipping_setup_flat_rate_wise_cost'],
            'shipping_setup_area_wise_default_cost' => $this->info['shipping_setup_area_wise_default_cost'],
            'site_guest_checkout'                   => $this->info['site_guest_checkout'] ?? 10,
            'site_default_checkout_country'         => $this->stringSetting($this->info['site_default_checkout_country'] ?? null, 'Pakistan'),
            'theme_logo'                            => $this->themeImage('theme_logo')?->logo,
            'theme_footer_logo'                     => $this->themeImage('theme_footer_logo')?->footerLogo,
            'theme_favicon_logo'                    => $this->themeImage('theme_favicon_logo')?->faviconLogo,
            'otp_type'                              => $this->info['otp_type'],
            'otp_digit_limit'                       => $this->info['otp_digit_limit'],
            'otp_expire_time'                       => $this->info['otp_expire_time'],
            'otp_login_status'                      => $this->info['otp_login_status'] ?? 10,
            'social_media_facebook'                 => $this->info['social_media_facebook'],
            'social_media_instagram'                => $this->info['social_media_instagram'],
            'social_media_twitter'                  => $this->info['social_media_twitter'],
            'social_media_youtube'                  => $this->info['social_media_youtube'],
            'cookies_details_page_id'               => $this->info['cookies_details_page_id'],
            'cookies_summary'                       => $this->info['cookies_summary'],
            'notification_fcm_api_key'              => $this->info['notification_fcm_api_key'],
            'notification_fcm_auth_domain'          => $this->info['notification_fcm_auth_domain'],
            'notification_fcm_project_id'           => $this->info['notification_fcm_project_id'],
            'notification_fcm_storage_bucket'       => $this->info['notification_fcm_storage_bucket'],
            'notification_fcm_messaging_sender_id'  => $this->info['notification_fcm_messaging_sender_id'],
            'notification_fcm_app_id'               => $this->info['notification_fcm_app_id'],
            'notification_fcm_measurement_id'       => $this->info['notification_fcm_measurement_id'],
            'notification_fcm_public_vapid_key'     => $this->info['notification_fcm_public_vapid_key'],
            'whatsapp_status'                       => $this->info['whatsapp_status'],
            'whatsapp_floating_status'              => $this->info['whatsapp_floating_status'] ?? 10,
            'whatsapp_checkout_status'              => $this->info['whatsapp_checkout_status'] ?? 10,
            'whatsapp_product_status'               => $this->info['whatsapp_product_status'] ?? 10,
            'whatsapp_number'                       => $this->info['whatsapp_number'],
            'whatsapp_calling_code'                 => $this->info['whatsapp_calling_code'],
            'notification_audio'                    => asset('/audio/notification.mp3'),
            'image_cart'                            => asset('/images/required/empty-cart.gif'),
            'image_wishlist'                        => asset('/images/required/empty-wishlist.gif'),
            'image_app_store'                       => asset('/images/required/app-store.png'),
            'image_play_store'                      => asset('/images/required/play-store.png'),
            'image_confirm'                         => asset('/images/required/confirm.gif'),
            'image_403'                             => asset('/images/required/403.png'),
            'image_404'                             => asset('/images/required/404.png'),
            'not_found'                             => asset('/images/default/not-found/not_found.png'),
            'site_facebook_pixel_id'                => $this->info['site_facebook_pixel_id'] ?? '',
            'top_bar_status'                        => $this->info['top_bar_status'] ?? 'inactive',
            'top_bar_text'                          => $this->info['top_bar_text'] ?? '',
            'top_bar_link'                          => $this->info['top_bar_link'] ?? '',
            'top_bar_bg_color'                      => $this->info['top_bar_bg_color'] ?? '#ff5c00',
            'top_bar_text_color'                    => $this->info['top_bar_text_color'] ?? '#ffffff',
            'site_homepage_theme'                   => $this->info['site_homepage_theme'] ?? 'default',
            'site_show_stock_out'                   => isset($this->info['site_show_stock_out']) ? (int) $this->info['site_show_stock_out'] : \App\Enums\Activity::ENABLE,
            'site_abandoned_cart_reminder'          => isset($this->info['site_abandoned_cart_reminder']) ? (int) $this->info['site_abandoned_cart_reminder'] : \App\Enums\Activity::ENABLE,
            'product_page_related_status'           => isset($this->info['product_page_related_status']) ? (int) $this->info['product_page_related_status'] : \App\Enums\Activity::ENABLE,
            'product_page_related_autoscroll'       => isset($this->info['product_page_related_autoscroll']) ? (int) $this->info['product_page_related_autoscroll'] : \App\Enums\Activity::ENABLE,
            'product_page_related_speed'            => isset($this->info['product_page_related_speed']) ? (int) $this->info['product_page_related_speed'] : \App\Services\ProductPageService::DEFAULT_SCROLL_SPEED,
            'product_page_related_touch'            => isset($this->info['product_page_related_touch']) ? (int) $this->info['product_page_related_touch'] : \App\Enums\Activity::ENABLE,
            'product_page_related_direction'        => $this->info['product_page_related_direction'] ?? 'rtl',
        ];
    }

    public function themeImage($key)
    {
        if ($this->themeImagesByKey === null) {
            $this->themeImagesByKey = ThemeSetting::query()
                ->whereIn('key', ['theme_logo', 'theme_footer_logo', 'theme_favicon_logo'])
                ->with('media')
                ->get()
                ->keyBy('key');
        }

        return $this->themeImagesByKey->get($key);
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
}
