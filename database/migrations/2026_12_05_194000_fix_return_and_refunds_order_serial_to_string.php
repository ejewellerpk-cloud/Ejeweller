<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * New order serials use DDMMYY-###### (with hyphen). The returns table was
 * incorrectly typed as unsignedBigInteger and would corrupt those values.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('return_and_refunds', function (Blueprint $table) {
            $table->string('order_serial_no', 64)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('return_and_refunds', function (Blueprint $table) {
            $table->unsignedBigInteger('order_serial_no')->nullable()->change();
        });
    }
};
