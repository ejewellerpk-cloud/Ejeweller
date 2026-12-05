<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('menus')) {
            return;
        }

        $iconsByLanguage = [
            'dashboard' => 'lab lab-line-dashboard',
            'products' => 'lab lab-line-items',
            'online_orders' => 'lab lab-line-online-orders',
            'postex_shipments' => 'lab lab-line-truck-check',
            'campaigns' => 'fa-brands fa-meta',
            'catalog' => 'lab lab-line-item-categories',
            'product_categories' => 'lab lab-line-item-categories',
            'product_attributes' => 'lab lab-line-item-attributes',
            'product_brands' => 'lab lab-line-brand',
            'product_sections' => 'lab lab-line-product-section',
            'reviews' => 'lab lab-line-rating-star',
            'units' => 'lab lab-line-unit',
            'taxes' => 'lab lab-line-taxes',
            'stock' => 'lab lab-line-stock',
            'purchase' => 'lab lab-line-add-purchase',
            'damages' => 'lab lab-line-addons',
            'pos_and_orders' => 'lab lab-line-pos',
            'pos' => 'lab lab-line-pos',
            'pos_orders' => 'lab lab-line-push-notification',
            'whatsapp_order' => 'lab lab-whatsapp',
            'whatsapp_orders' => 'lab lab-line-push-notification',
            'return_orders' => 'lab lab-line-order-setup',
            'return_and_refunds' => 'lab lab-line-3d-rotate',
            'promo' => 'lab lab-line-promotion',
            'coupons' => 'lab lab-line-coupon',
            'promotions' => 'lab lab-line-promotion',
            'communications' => 'lab lab-line-notification',
            'push_notifications' => 'lab lab-line-notification-alert',
            'subscribers' => 'lab lab-line-social',
            'users' => 'lab lab-line-users',
            'administrators' => 'lab lab-line-administrator',
            'customers' => 'lab lab-line-cunstomers',
            'employees' => 'lab lab-line-users',
            'accounts' => 'lab lab-line-transactions',
            'transactions' => 'lab lab-line-transactions',
            'reports' => 'lab lab-line-report',
            'sales_report' => 'lab lab-line-sales-report',
            'products_report' => 'lab lab-line-items-report',
            'credit_balance_report' => 'lab lab-line-report',
            'setup' => 'lab lab-line-settings',
            'settings' => 'lab lab-line-settings',
        ];

        foreach ($iconsByLanguage as $language => $icon) {
            DB::table('menus')
                ->where('language', $language)
                ->where(function ($q) {
                    $q->whereNull('icon')
                        ->orWhere('icon', '')
                        ->orWhere('icon', 'lab')
                        ->orWhere('icon', 'lab ')
                        ->orWhereRaw("TRIM(icon) = 'lab'");
                })
                ->update([
                    'icon' => $icon,
                    'updated_at' => now(),
                ]);
        }

        // Also force-fix known incomplete section parents even if somehow mismatched.
        foreach ([
            'promo' => 'lab lab-line-promotion',
            'communications' => 'lab lab-line-notification',
            'users' => 'lab lab-line-users',
            'accounts' => 'lab lab-line-transactions',
            'reports' => 'lab lab-line-report',
            'setup' => 'lab lab-line-settings',
        ] as $language => $icon) {
            DB::table('menus')
                ->where('language', $language)
                ->where('parent', 0)
                ->update([
                    'icon' => $icon,
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        // Intentionally left blank — restoring blank icons is not useful.
    }
};
