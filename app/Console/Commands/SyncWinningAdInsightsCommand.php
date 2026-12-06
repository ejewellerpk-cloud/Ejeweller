<?php

namespace App\Console\Commands;

use App\Services\WinningAdDetectionService;
use Illuminate\Console\Command;

class SyncWinningAdInsightsCommand extends Command
{
    protected $signature = 'campaigns:winning-ads-sync
        {--from= : Start date Y-m-d}
        {--to= : End date Y-m-d}
        {--window=7d : Verdict window 7d|14d|30d}';

    protected $description = 'Live-fetch Meta ad Insights, then compute winning-ad verdicts';

    public function handle(WinningAdDetectionService $winningAds): int
    {
        $this->info('Live Meta ad Insights → detect…');
        $result = $winningAds->refreshAndDetect(
            $this->option('from') ?: null,
            $this->option('to') ?: null,
            (string) $this->option('window')
        );

        if (!($result['ok'] ?? false)) {
            $this->error($result['message'] ?? 'Failed');

            return self::FAILURE;
        }

        $this->info($result['message'] ?? 'Done');
        $summary = $result['board']['summary'] ?? [];
        if ($summary) {
            $this->line('Winners: ' . ($summary['winner'] ?? 0)
                . ' · Losers: ' . ($summary['loser'] ?? 0)
                . ' · Fatigued: ' . ($summary['fatigued'] ?? 0)
                . ' · Testing: ' . ($summary['testing'] ?? 0));
        }

        return self::SUCCESS;
    }
}
