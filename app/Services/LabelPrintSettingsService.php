<?php

namespace App\Services;

use App\Enums\Activity;
use App\Http\Requests\LabelPrintRequest;
use App\Libraries\QueryExceptionLibrary;
use Dipokhalder\Settings\Facades\Settings;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class LabelPrintSettingsService
{
    public function list(): array
    {
        try {
            $settings = Settings::group('label_print')->all();

            return array_merge($this->defaults(), is_array($settings) ? $settings : []);
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    public function update(LabelPrintRequest $request): array
    {
        try {
            Settings::group('label_print')->set($request->validated());
            Cache::forget('global_settings');
            Cache::forget('global_settings_v2');
            Cache::forget('label_print_settings');

            return $this->list();
        } catch (Exception $exception) {
            Log::info($exception->getMessage());
            throw new Exception(QueryExceptionLibrary::message($exception), 422);
        }
    }

    /**
     * @return array{
     *   apply_shipping_slip: bool,
     *   apply_postex_airway: bool,
     *   scale_percent: float,
     *   margin_left_mm: float,
     *   margin_right_mm: float,
     *   is_original: bool
     * }
     */
    public function resolved(): array
    {
        $s = $this->list();
        $scale = max(10, min(200, (float) ($s['label_print_scale_percent'] ?? 100)));
        $ml = max(0, min(50, (float) ($s['label_print_margin_left_mm'] ?? 0)));
        $mr = max(0, min(50, (float) ($s['label_print_margin_right_mm'] ?? 0)));

        return [
            'apply_shipping_slip' => (int) ($s['label_print_apply_shipping_slip'] ?? Activity::ENABLE) === Activity::ENABLE,
            'apply_postex_airway' => (int) ($s['label_print_apply_postex_airway'] ?? Activity::ENABLE) === Activity::ENABLE,
            'scale_percent'       => $scale,
            'margin_left_mm'      => $ml,
            'margin_right_mm'     => $mr,
            // 3mm left is the default border-safe inset, still counts as original size.
            'is_original'         => abs($scale - 100.0) < 0.01 && $ml <= 3.01 && $mr <= 0,
            'raw'                 => $s,
        ];
    }

    protected function defaults(): array
    {
        return [
            'label_print_apply_shipping_slip' => Activity::ENABLE,
            'label_print_apply_postex_airway' => Activity::ENABLE,
            'label_print_scale_percent'       => 100,
            'label_print_margin_left_mm'      => 3,
            'label_print_margin_right_mm'     => 0,
        ];
    }
}
