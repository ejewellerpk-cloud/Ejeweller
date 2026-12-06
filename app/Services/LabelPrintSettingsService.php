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
     * Resolved print geometry for clients (inches + mm).
     *
     * @return array{
     *   apply_shipping_slip: bool,
     *   apply_postex_airway: bool,
     *   size_mode: string,
     *   width_in: float,
     *   height_in: float,
     *   scale_percent: float,
     *   margin_left_mm: float,
     *   margin_right_mm: float,
     *   margin_top_mm: float,
     *   margin_bottom_mm: float,
     *   page_mode: string,
     *   labels_per_page: int
     * }
     */
    public function resolved(): array
    {
        $s = $this->list();

        $mode = (string) ($s['label_print_size_mode'] ?? 'preset');
        $width = (float) ($s['label_print_width_in'] ?? 2.75);
        $height = (float) ($s['label_print_height_in'] ?? 5.5);
        $scale = (float) ($s['label_print_scale_percent'] ?? 100);

        if ($mode === 'preset') {
            $preset = (string) ($s['label_print_preset'] ?? '2.75x5.5');
            if (preg_match('/^([\d.]+)x([\d.]+)$/', $preset, $m)) {
                $width = (float) $m[1];
                $height = (float) $m[2];
            }
            $scale = 100.0;
        } elseif ($mode === 'percent') {
            $baseW = 2.75;
            $baseH = 5.5;
            $factor = max(10, min(200, $scale)) / 100;
            $width = round($baseW * $factor, 3);
            $height = round($baseH * $factor, 3);
        } else {
            // manual
            $width = max(0.5, min(12, $width));
            $height = max(0.5, min(18, $height));
            $scale = max(10, min(200, $scale));
            if ($scale != 100.0) {
                $factor = $scale / 100;
                $width = round($width * $factor, 3);
                $height = round($height * $factor, 3);
            }
        }

        return [
            'apply_shipping_slip' => (int) ($s['label_print_apply_shipping_slip'] ?? Activity::ENABLE) === Activity::ENABLE,
            'apply_postex_airway' => (int) ($s['label_print_apply_postex_airway'] ?? Activity::ENABLE) === Activity::ENABLE,
            'size_mode'           => $mode,
            'width_in'            => $width,
            'height_in'           => $height,
            'scale_percent'       => (float) ($s['label_print_scale_percent'] ?? 100),
            'margin_left_mm'      => (float) ($s['label_print_margin_left_mm'] ?? 0),
            'margin_right_mm'     => (float) ($s['label_print_margin_right_mm'] ?? 0),
            'margin_top_mm'       => (float) ($s['label_print_margin_top_mm'] ?? 0),
            'margin_bottom_mm'    => (float) ($s['label_print_margin_bottom_mm'] ?? 0),
            'page_mode'           => (string) ($s['label_print_page_mode'] ?? 'label'),
            'labels_per_page'     => max(1, min(6, (int) ($s['label_print_labels_per_page'] ?? 1))),
            'raw'                 => $s,
        ];
    }

    protected function defaults(): array
    {
        return [
            'label_print_apply_shipping_slip' => Activity::ENABLE,
            'label_print_apply_postex_airway' => Activity::ENABLE,
            'label_print_size_mode'           => 'preset',
            'label_print_preset'              => '2.75x5.5',
            'label_print_width_in'            => 2.75,
            'label_print_height_in'           => 5.5,
            'label_print_scale_percent'       => 100,
            'label_print_margin_left_mm'      => 0,
            'label_print_margin_right_mm'     => 0,
            'label_print_margin_top_mm'       => 0,
            'label_print_margin_bottom_mm'    => 0,
            'label_print_page_mode'           => 'label',
            'label_print_labels_per_page'     => 1,
        ];
    }
}
