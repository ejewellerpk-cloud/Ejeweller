<?php

namespace App\Console\Commands;

use App\Services\PostEx\PostExStatusSyncService;
use Illuminate\Console\Command;

class PostExSyncStatusesCommand extends Command
{
    protected $signature = 'postex:sync-statuses
                            {--chunk=25 : Orders per API batch}
                            {--lookback=30 : Days of PostEx Delivered list to scan}';

    protected $description = 'Pull PostEx tracking statuses and auto-mark shop orders (including Delivered)';

    public function handle(PostExStatusSyncService $syncService): int
    {
        if (!$syncService->isAutoSyncEnabled()) {
            $this->info('PostEx auto status sync is disabled or PostEx is off.');

            return self::SUCCESS;
        }

        $chunk    = max(1, min(50, (int) $this->option('chunk')));
        $lookback = max(7, min(60, (int) $this->option('lookback')));
        $stats    = $syncService->sync($chunk, $lookback);

        $this->info(sprintf(
            'PostEx sync done. checked=%d postex_updated=%d shop_updated=%d delivered=%d payment_checked=%d paid=%d errors=%d',
            $stats['checked'],
            $stats['updated_postex'],
            $stats['updated_shop'],
            $stats['delivered'],
            $stats['payment_checked'],
            $stats['paid'],
            $stats['errors']
        ));

        return self::SUCCESS;
    }
}
