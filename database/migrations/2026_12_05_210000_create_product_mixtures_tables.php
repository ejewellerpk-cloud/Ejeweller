<?php

use App\Enums\Status;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_mixtures', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('sku')->nullable();
            $table->decimal('fixed_price', 16, 6);
            $table->timestamp('start_at')->nullable();
            $table->timestamp('end_at')->nullable();
            $table->unsignedTinyInteger('status')->default(Status::ACTIVE);
            $table->text('description')->nullable();
            $table->string('creator_type')->nullable();
            $table->unsignedBigInteger('creator_id')->nullable();
            $table->string('editor_type')->nullable();
            $table->unsignedBigInteger('editor_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_mixture_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_mixture_id')->constrained('product_mixtures')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['product_mixture_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_mixture_items');
        Schema::dropIfExists('product_mixtures');
    }
};
