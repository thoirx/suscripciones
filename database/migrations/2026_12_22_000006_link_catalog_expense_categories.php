<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_categories', function (Blueprint $table): void {
            $table->string('catalog_slug', 80)->nullable()->unique();
        });

        // The original expense migration inserts these global rows in canonical order.
        $catalog = json_decode(file_get_contents(database_path('data/catalog.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach (array_values($catalog['categories']) as $offset => $entry) {
            DB::table('expense_categories')->where('id', $offset + 1)->whereNull('user_id')
                ->update(['catalog_slug' => $entry['slug']]);
        }

        // Catalog categories added by an operator before this upgrade also need a suggestion.
        foreach (DB::table('catalog_categories')->orderBy('id')->get() as $category) {
            if (! DB::table('expense_categories')->where('catalog_slug', $category->slug)->exists()) {
                $matching = DB::table('expense_categories')->whereNull('user_id')->whereNull('catalog_slug')
                    ->where('name', $category->name_es)->where('name_en', $category->name_en)->pluck('id');
                if ($matching->count() === 1) {
                    DB::table('expense_categories')->where('id', $matching->sole())
                        ->update(['catalog_slug' => $category->slug]);
                    continue;
                }

                DB::table('expense_categories')->insert([
                    'catalog_slug' => $category->slug,
                    'name' => $category->name_es,
                    'name_en' => $category->name_en,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Keep category IDs and references even if the feature is rolled back.
        Schema::table('expense_categories', function (Blueprint $table): void {
            $table->dropUnique(['catalog_slug']);
            $table->dropColumn('catalog_slug');
        });
    }
};
