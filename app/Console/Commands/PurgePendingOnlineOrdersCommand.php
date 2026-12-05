<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Console\Command;

/**
 * Targeted cleanup for stuck pending online/WhatsApp orders (never bulk-wipes).
 *
 * Examples (server):
 *   php artisan orders:purge-pending --list
 *   php artisan orders:purge-pending --sole --force
 *   php artisan orders:purge-pending --id=123 --force
 */
class PurgePendingOnlineOrdersCommand extends Command
{
    protected $signature = 'orders:purge-pending
        {--list : List pending non-POS orders and exit}
        {--id= : Delete exactly this pending order id}
        {--sole : Delete only when there is exactly one pending non-POS order}
        {--force : Actually delete (without this flag, dry-run only)}';

    protected $description = 'Safely list/delete stuck pending online orders (never deletes all; requires --id or --sole)';

    public function handle(OrderService $orderService): int
    {
        $pending = Order::query()
            ->where('status', OrderStatus::PENDING)
            ->where('order_type', '!=', OrderType::POS)
            ->orderBy('id')
            ->get([
                'id',
                'order_serial_no',
                'order_type',
                'source',
                'payment_status',
                'total',
                'order_datetime',
                'created_at',
                'user_id',
            ]);

        $this->info('Pending non-POS orders: ' . $pending->count());

        if ($pending->isEmpty()) {
            $this->info('Nothing to do.');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Serial', 'Type', 'Source', 'Pay', 'Total', 'Order datetime', 'Created'],
            $pending->map(fn (Order $o) => [
                $o->id,
                $o->order_serial_no,
                $o->order_type,
                $o->source,
                $o->payment_status,
                $o->total,
                $o->order_datetime,
                $o->created_at,
            ])->all()
        );

        if ($this->option('list')) {
            return self::SUCCESS;
        }

        $target = null;
        $idOpt = $this->option('id');
        $sole = (bool) $this->option('sole');

        if ($idOpt !== null && $idOpt !== '') {
            $id = (int) $idOpt;
            $target = $pending->firstWhere('id', $id);
            if (! $target) {
                $this->error("Order #{$id} is not in the pending non-POS set. Refusing delete.");

                return self::FAILURE;
            }
        } elseif ($sole) {
            if ($pending->count() !== 1) {
                $this->error(
                    'Refusing --sole delete: found ' . $pending->count()
                    . ' pending order(s). Use --id=… to target one.'
                );

                return self::FAILURE;
            }
            $target = $pending->first();
        } else {
            $this->warn('Dry list only. Pass --list, or --id=… / --sole with --force to delete.');

            return self::SUCCESS;
        }

        if (! $this->option('force')) {
            $this->warn(
                "Dry-run: would delete order #{$target->id} ({$target->order_serial_no}). "
                . 'Re-run with --force to delete.'
            );

            return self::SUCCESS;
        }

        $order = Order::with(['orderProducts', 'transaction', 'address', 'outletAddress', 'orderCoupon'])
            ->findOrFail($target->id);
        $serial = (string) $order->order_serial_no;
        $orderId = (int) $order->id;
        $orderService->destroy($order);
        $this->info("Deleted pending order #{$orderId} ({$serial}).");

        return self::SUCCESS;
    }
}
