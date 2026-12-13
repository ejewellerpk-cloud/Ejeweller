<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stocks', function (Blueprint $table) {
            if (!Schema::hasColumn('stocks', 'admin_discount_type')) {
                $table->unsignedTinyInteger('admin_discount_type')->nullable()->after('discount');
            }
            if (!Schema::hasColumn('stocks', 'admin_discount_value')) {
                $table->decimal('admin_discount_value', 19, 6)->default(0)->after('admin_discount_type');
            }
        });
    }

    public function down(): void
    {
        Schema::table('stocks', function (Blueprint $table) {
            if (Schema::hasColumn('stocks', 'admin_discount_value')) {
                $table->dropColumn('admin_discount_value');
            }
            if (Schema::hasColumn('stocks', 'admin_discount_type')) {
                $table->dropColumn('admin_discount_type');
            }
        });
    }
};
