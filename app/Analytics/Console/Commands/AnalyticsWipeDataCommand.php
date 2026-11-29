<?php

namespace App\Analytics\Console\Commands;

use App\Analytics\Support\AnalyticsRedis;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Wipe tracked analytics behaviour data for a clean restart.
 * Keeps analytics_sites / keys / workspace / members so the tracker keeps working.
 */
class AnalyticsWipeDataCommand extends Command
{
    protected $signature = 'analytics:wipe-data
        {--force : Skip confirmation}
        {--including-sites : Also delete analytics sites and public keys (requires re-setup)}';

    protected $description = 'Erase analytics events/sessions/visitors (and related) so you can start fresh';

    /** Data tables — child → parent order for truncate with FKs. */
    private array $dataTables = [
        'analytics_replay_chunks',
        'analytics_replay_recordings',
        'analytics_heatmap_buckets',
        'analytics_heatmap_points',
        'analytics_behavior_events',
        'analytics_ai_insights',
        'analytics_journey_entries',
        'analytics_recovery_events',
        'analytics_recovery_queue',
        'analytics_recovery_campaigns',
        'analytics_experiment_assignments',
        'analytics_experiments',
        'analytics_alert_events',
        'analytics_alert_rules',
        'analytics_customer_scores',
        'analytics_segment_definitions',
        'analytics_campaign_costs',
        'analytics_attribution_touches',
        'analytics_funnel_definitions',
        'analytics_event_failures',
        'analytics_daily_metrics',
        'analytics_events',
        'analytics_devices',
        'analytics_sessions',
        'analytics_visitors',
    ];

    private array $siteTables = [
        'analytics_site_members',
        'analytics_sites',
        'analytics_workspaces',
    ];

    public function handle(): int
    {
        $includingSites = (bool) $this->option('including-sites');

        $this->warn('This will permanently erase analytics tracking data.');
        $this->line($includingSites
            ? 'Sites + public keys will also be deleted (you must re-connect / re-install).'
            : 'Sites + public keys will be KEPT so tracking continues immediately.');

        if (!$this->option('force') && !$this->confirm('Wipe analytics data now?', false)) {
            $this->info('Cancelled.');

            return self::SUCCESS;
        }

        $tables = $this->dataTables;
        if ($includingSites) {
            $tables = array_merge($tables, $this->siteTables);
        }

        Schema::disableForeignKeyConstraints();

        $wiped = 0;
        foreach ($tables as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            try {
                DB::table($table)->truncate();
                $this->line("Truncated {$table}");
                $wiped++;
            } catch (Throwable $e) {
                // Some MySQL setups block truncate with leftover FKs — fall back to delete.
                try {
                    DB::table($table)->delete();
                    $this->line("Deleted rows from {$table}");
                    $wiped++;
                } catch (Throwable $inner) {
                    $this->error("Failed {$table}: ".$inner->getMessage());
                }
            }
        }

        Schema::enableForeignKeyConstraints();

        $this->clearRealtimeCaches();

        $this->newLine();
        $this->info("Done. Cleared {$wiped} table(s).");
        if (!$includingSites) {
            $this->comment('Tracker keys intact — browse the storefront to collect fresh customer data.');
        } else {
            $this->comment('Run: php artisan analytics:install-site  (then refresh Intelligence keys / Connect).');
        }

        return self::SUCCESS;
    }

    private function clearRealtimeCaches(): void
    {
        // File/array cache fallbacks used when Redis is unavailable.
        foreach ([
            'analytics:realtime',
        ] as $prefix) {
            // Best-effort: forget known snapshot keys for site ids 1..50.
            for ($siteId = 1; $siteId <= 50; $siteId++) {
                Cache::forget($prefix.':'.$siteId);
                Cache::forget('analytics:rt:cache:'.$siteId.':active');
                foreach (['counters', 'pages', 'sources'] as $bucket) {
                    Cache::forget('analytics:rt:cache:'.$siteId.':'.$bucket);
                    // Date-keyed variants for last few days.
                    for ($d = 0; $d < 3; $d++) {
                        $day = now()->subDays($d)->toDateString();
                        Cache::forget('analytics:rt:cache:'.$siteId.':'.$bucket.':'.$day);
                    }
                }
            }
        }
        $this->line('Cleared analytics realtime cache keys.');

        if (!AnalyticsRedis::available()) {
            return;
        }

        try {
            $patterns = [
                (string) config('analytics.realtime.redis_prefix', 'analytics:rt').':*',
                'analytics:rt:cache:*',
                'analytics:dedup:*',
                'analytics:realtime:*',
            ];
            foreach ($patterns as $pattern) {
                $keys = Redis::keys($pattern) ?: [];
                if ($keys !== []) {
                    Redis::del(...$keys);
                    $this->line('Cleared Redis '.$pattern.' ('.count($keys).')');
                }
            }
        } catch (Throwable $e) {
            $this->warn('Redis cleanup skipped: '.$e->getMessage());
        }
    }
}
