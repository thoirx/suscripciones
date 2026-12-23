<?php

namespace App\Services;

use App\Models\CatalogCategory;
use App\Models\CatalogLogo;
use App\Models\CatalogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ImportCatalog
{
    public function run(array $input): array
    {
        return $this->import($input);
    }

    public function runInitial(array $input, array $marks): array
    {
        return $this->import($input, $marks);
    }

    private function import(array $input, ?array $marks = null): array
    {
        $slug = 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/D';
        Validator::make($input, [
            'categories' => ['required', 'array', 'min:1'],
            'categories.*' => ['required', 'array:slug,name_es,name_en,sort_order'],
            'categories.*.slug' => ['required', 'string', 'max:80', $slug, 'distinct:strict'],
            'categories.*.name_es' => ['required', 'string', 'max:120'],
            'categories.*.name_en' => ['required', 'string', 'max:120'],
            'categories.*.sort_order' => ['required', 'integer', 'between:0,65535'],
            'services' => ['required', 'array', 'min:1'],
            'services.*' => ['required', 'array:slug,name,category_slug'],
            'services.*.slug' => ['required', 'string', 'max:80', $slug, 'distinct:strict'],
            'services.*.name' => ['required', 'string', 'max:160'],
            'services.*.category_slug' => ['required', 'string', Rule::in(array_column(is_array($input['categories'] ?? null) ? $input['categories'] : [], 'slug'))],
        ])->validate();

        return DB::transaction(function () use ($input, $marks): array {
            DB::table('settings')->where('key', 'catalog_import')->lockForUpdate()->sole();
            $categories = [];
            $addedCategories = 0;
            $addedServices = 0;
            $ids = $conflicts = [];
            $localCategories = $marks === null ? collect() : CatalogCategory::all();
            $localServices = $marks === null ? collect() : CatalogService::all()->keyBy('id');
            $versionsByDigest = [];
            if ($marks !== null) {
                foreach (CatalogLogo::select(['catalog_service_id', 'sha256', 'provenance'])->cursor() as $logo) {
                    $localSlug = $localServices[$logo->catalog_service_id]->slug;
                    $versionsByDigest[$logo->sha256][$localSlug] = true;
                    if ($importHash = $logo->provenance['input_sha256'] ?? null) {
                        $versionsByDigest[$importHash][$localSlug] = true;
                    }
                }
            }

            foreach ($input['categories'] as $entry) {
                if ($marks !== null && ! $localCategories->contains('slug', $entry['slug'])
                    && $localCategories->contains(fn (CatalogCategory $local) =>
                        strcasecmp($local->name_es, $entry['name_es']) === 0 || strcasecmp($local->name_en, $entry['name_en']) === 0)) {
                    continue;
                }
                $category = CatalogCategory::firstOrCreate(['slug' => $entry['slug']], $entry);
                $category->ensureExpenseSuggestion();
                $categories[$entry['slug']] = $category->id;
                $addedCategories += (int) $category->wasRecentlyCreated;
            }
            foreach ($input['services'] as $entry) {
                $slug = $entry['slug'];
                if (! isset($categories[$entry['category_slug']])) {
                    $conflicts[$slug] = 'category_identity_conflict';
                    continue;
                }
                if ($marks !== null && ! $localServices->contains('slug', $slug)) {
                    $knownOwners = [];
                    if (isset($marks[$slug])) {
                        $mark = $marks[$slug];
                        $inputHash = $mark['metadata']['provenance']['input_sha256'];
                        $knownOwners = ($versionsByDigest[$mark['sha256']] ?? []) + ($versionsByDigest[$inputHash] ?? []);
                        foreach (array_keys($knownOwners) as $otherSlug) {
                            if (($marks[$otherSlug]['sha256'] ?? null) === $mark['sha256']) {
                                unset($knownOwners[$otherSlug]);
                            }
                        }
                    }
                    if ($knownOwners || $localServices->contains(fn (CatalogService $local) => mb_strtolower($local->name) === mb_strtolower($entry['name']))) {
                        $conflicts[$slug] = 'service_identity_conflict';
                        continue;
                    }
                }
                $service = CatalogService::firstOrCreate(['slug' => $slug], [
                    'name' => $entry['name'],
                    'catalog_category_id' => $categories[$entry['category_slug']],
                ]);
                $ids[$slug] = $service->id;
                $addedServices += (int) $service->wasRecentlyCreated;
            }

            $result = ['categories' => $addedCategories, 'services' => $addedServices];

            return $marks === null ? $result : $result + ['ids' => $ids, 'conflicts' => $conflicts];
        }, 3);
    }
}
