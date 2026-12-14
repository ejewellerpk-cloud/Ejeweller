<?php

use App\Models\ProductCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Fix corrupted category slugs like "women-ringsNULL" created when
     * FormData parent_id="NULL" was concatenated onto the slug.
     */
    public function up(): void
    {
        $rows = ProductCategory::query()
            ->where('slug', 'like', '%NULL')
            ->orWhere('slug', 'like', '%null')
            ->get(['id', 'slug', 'name', 'parent_id']);

        foreach ($rows as $row) {
            $cleaned = preg_replace('/NULL$/i', '', (string) $row->slug);
            $cleaned = trim((string) $cleaned, '-_');
            if ($cleaned === '') {
                $cleaned = Str::slug((string) $row->name) ?: ('category-' . $row->id);
            }

            $candidate = $cleaned;
            $i = 0;
            while (
                ProductCategory::where('slug', $candidate)
                    ->where('id', '!=', $row->id)
                    ->exists()
                && $i < 30
            ) {
                $i++;
                $candidate = $cleaned . '-' . $row->id . ($i > 1 ? '-' . $i : '');
            }

            if ($candidate !== $row->slug) {
                Log::info('Fixed product category slug', [
                    'id' => $row->id,
                    'from' => $row->slug,
                    'to' => $candidate,
                ]);
                DB::table('product_categories')
                    ->where('id', $row->id)
                    ->update(['slug' => $candidate]);
            }
        }

        Cache::forget('product_categories_tree_with_media_v1');
        Cache::increment('category_descendant_ids_version');
    }

    public function down(): void
    {
        // Irreversible data cleanup.
    }
};
