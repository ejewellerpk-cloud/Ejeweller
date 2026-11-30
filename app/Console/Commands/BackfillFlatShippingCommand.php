<?php

namespace App\Console\Commands;

use App\Enums\Ask;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\ShippingMethod;
use App\Models\Order;
use Dipokhalder\Settings\Facades\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillFlatShippingCommand extends Command
{
    protected $signature = 'orders:backfill-flat-shipping
                            {--apply : Write changes (default is dry-run)}
                            {--include-closed : Also fix canceled/rejected orders}
                            {--include-postex : Also fix orders already booked on PostEx (COD stays old unless you cancel+rebook)}
                            {--since= : Only orders on/after this datetime (Y-m-d or Y-m-d H:i:s)}';

    protected $description = 'Add missing flat-rate shipping to Delivery orders that were saved with 0 shipping';

    public function handle(): int
    {
        $setup  = Settings::group('shipping_setup')->all();
        $method = (int) ($setup['shipping_setup_method'] ?? 0);
        $flat   = max(0, (float) ($setup['shipping_setup_flat_rate_wise_cost'] ?? 0));

        if ($method !== ShippingMethod::FLAT_WISE) {
            $this->error('Shipping method is not Flat Rate Wise. Aborting.');

            return self::FAILURE;
        }

        if ($flat <= 0) {
            $this->error('Flat rate shipping cost is 0. Aborting.');

            return self::FAILURE;
        }

        $query = Order::query()
            ->where('active', Ask::YES)
            ->where('order_type', OrderType::DELIVERY)
            ->where('shipping_charge', '<=', 0);

        if (!$this->option('include-closed')) {
            $query->whereNotIn('status', [OrderStatus::CANCELED, OrderStatus::REJECTED]);
        }

        if ($since = trim((string) $this->option('since'))) {
            $query->where('order_datetime', '>=', $since);
        }

        $all = $query->orderBy('id')->get([
            'id',
            'order_serial_no',
            'subtotal',
            'discount',
            'tax',
            'shipping_charge',
            'total',
            'status',
            'order_datetime',
            'postex_tracking_number',
        ]);

        if ($all->isEmpty()) {
            $this->info('No Delivery orders found with zero shipping.');

            return self::SUCCESS;
        }

        $booked = $all->filter(fn (Order $o) => filled($o->postex_tracking_number))->values();
        $orders = $this->option('include-postex')
            ? $all
            : $all->reject(fn (Order $o) => filled($o->postex_tracking_number))->values();

        if ($booked->isNotEmpty() && !$this->option('include-postex')) {
            $this->warn(sprintf(
                '%d order(s) already booked on PostEx — skipped (COD/airway bill already locked). Use --include-postex only if you will cancel+rebook on PostEx.',
                $booked->count()
            ));
            $this->table(
                ['ID', 'Serial', 'PostEx tracking', 'Old total'],
                $booked->map(fn (Order $o) => [
                    $o->id,
                    $o->order_serial_no,
                    $o->postex_tracking_number,
                    number_format((float) $o->total, 2, '.', ''),
                ])->all()
            );
        }

        if ($orders->isEmpty()) {
            $this->info('Nothing left to update after skipping PostEx-booked orders.');

            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Found %d Delivery order(s) with shipping_charge=0. Will add flat rate %s each.',
            $orders->count(),
            number_format($flat, 2, '.', '')
        ));

        $rows = $orders->map(function (Order $order) use ($flat) {
            $newShipping = $flat;
            $newTotal    = round((float) $order->subtotal - (float) $order->discount + (float) $order->tax + $newShipping, 2);

            return [
                $order->id,
                $order->order_serial_no,
                (string) $order->order_datetime,
                $order->postex_tracking_number ?: '-',
                number_format((float) $order->shipping_charge, 2, '.', ''),
                number_format($newShipping, 2, '.', ''),
                number_format((float) $order->total, 2, '.', ''),
                number_format($newTotal, 2, '.', ''),
            ];
        })->all();

        $this->table(
            ['ID', 'Serial', 'Datetime', 'PostEx', 'Old ship', 'New ship', 'Old total', 'New total'],
            $rows
        );

        if (!$this->option('apply')) {
            $this->warn('Dry-run only. Re-run with --apply to save.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($orders, $flat) {
            foreach ($orders as $order) {
                $newShipping = $flat;
                $newTotal    = round((float) $order->subtotal - (float) $order->discount + (float) $order->tax + $newShipping, 2);

                $order->shipping_charge = $newShipping;
                $order->total           = $newTotal;
                $order->save();
            }
        });

        $this->info(sprintf('Updated %d order(s).', $orders->count()));

        return self::SUCCESS;
    }
}
