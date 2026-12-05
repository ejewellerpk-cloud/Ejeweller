<?php

namespace App\Console\Commands;

use App\Libraries\AppLibrary;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Backfill phones to national format without trunk 0 (03… → 3… beside +92).
 *
 *   php artisan phones:normalize-pakistan --list
 *   php artisan phones:normalize-pakistan --force
 */
class NormalizePakistanPhonesCommand extends Command
{
    protected $signature = 'phones:normalize-pakistan
        {--list : Show sample rows that would change}
        {--force : Apply updates}
        {--limit=50 : Sample size for --list}';

    protected $description = 'Normalize PK phones to +92 + 3XXXXXXXXX (strip leading 0) across users/addresses/orders';

    /** @var list<array{table:string,phone:string,code:?string}> */
    private array $targets = [
        ['table' => 'users', 'phone' => 'phone', 'code' => 'country_code'],
        ['table' => 'addresses', 'phone' => 'phone', 'code' => 'country_code'],
        ['table' => 'order_addresses', 'phone' => 'phone', 'code' => 'country_code'],
        ['table' => 'order_outlet_addresses', 'phone' => 'phone', 'code' => 'country_code'],
        ['table' => 'outlets', 'phone' => 'phone', 'code' => 'country_code'],
        ['table' => 'suppliers', 'phone' => 'phone', 'code' => 'country_code'],
    ];

    public function handle(): int
    {
        $list = (bool) $this->option('list');
        $force = (bool) $this->option('force');
        $sampleLimit = max(1, (int) $this->option('limit'));

        if (! $list && ! $force) {
            $this->warn('Dry scan only. Pass --list or --force.');
        }

        $totalChanged = 0;

        foreach ($this->targets as $target) {
            if (! Schema::hasTable($target['table'])) {
                continue;
            }
            if (! Schema::hasColumn($target['table'], $target['phone'])) {
                continue;
            }

            $hasCode = $target['code'] && Schema::hasColumn($target['table'], $target['code']);
            $query = DB::table($target['table'])->whereNotNull($target['phone'])->where($target['phone'], '!=', '');

            $changed = 0;
            $samples = [];

            $query->orderBy('id')->chunkById(500, function ($rows) use (
                $target,
                $hasCode,
                $force,
                $list,
                $sampleLimit,
                &$changed,
                &$samples
            ) {
                foreach ($rows as $row) {
                    $rawPhone = (string) ($row->{$target['phone']} ?? '');
                    $rawCode = $hasCode ? (string) ($row->{$target['code']} ?? '') : '+92';
                    $dial = AppLibrary::cleanDialCode($rawCode !== '' ? $rawCode : '+92');
                    if ($dial === '') {
                        $dial = '+92';
                    }
                    $nextPhone = AppLibrary::nationalPhone($rawPhone, $dial);
                    $nextCode = $hasCode ? $dial : null;

                    $phoneChanged = $nextPhone !== '' && $nextPhone !== $rawPhone;
                    $codeChanged = $hasCode && $nextCode !== null && $nextCode !== $rawCode;

                    if (! $phoneChanged && ! $codeChanged) {
                        continue;
                    }

                    $changed++;
                    if ($list && count($samples) < $sampleLimit) {
                        $samples[] = [
                            $target['table'],
                            $row->id,
                            $rawCode,
                            $rawPhone,
                            $nextCode ?? $rawCode,
                            $nextPhone,
                        ];
                    }

                    if ($force) {
                        $payload = [$target['phone'] => $nextPhone];
                        if ($hasCode && $nextCode !== null) {
                            $payload[$target['code']] = $nextCode;
                        }
                        DB::table($target['table'])->where('id', $row->id)->update($payload);
                    }
                }
            });

            $totalChanged += $changed;
            $this->info(sprintf(
                '%s: %d row(s) %s',
                $target['table'],
                $changed,
                $force ? 'updated' : 'would change'
            ));

            if ($list && $samples) {
                $this->table(
                    ['Table', 'ID', 'Old code', 'Old phone', 'New code', 'New phone'],
                    $samples
                );
            }
        }

        $this->info('Total: ' . $totalChanged . ($force ? ' updated.' : ' would change.'));

        return self::SUCCESS;
    }
}
