<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\CatalogService;
use App\Models\User;
use App\Services\ImportCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_clean_import_is_idempotent_and_preserves_local_changes(): void
    {
        $full = $this->input();
        $import = app(ImportCatalog::class);
        $this->assertSame(['categories'=>9, 'services'=>150], $import->run($full));
        $this->assertDatabaseCount('catalog_categories', 9);
        $this->assertDatabaseCount('catalog_services', 150);
        $this->assertSame([
            'ai'=>20, 'development'=>20, 'entertainment'=>20, 'gaming'=>14, 'hosting'=>14,
            'lifestyle'=>12, 'music'=>13, 'productivity'=>22, 'storage-vpn'=>15,
        ], CatalogService::with('category')->get()->countBy(fn ($service) => $service->category->slug)->sortKeys()->all());

        $one = CatalogService::where('slug', 'chatgpt')->sole();
        $one->forceFill(['name'=>'Locally edited', 'active'=>false, 'logo_path'=>'synthetic.png',
            'logo_sha256'=>str_repeat('a',64), 'logo_approved_at'=>now()])->save();
        CatalogService::create(['slug'=>'admin-synthetic', 'name'=>'Admin addition', 'catalog_category_id'=>$one->catalog_category_id]);
        $before = CatalogService::orderBy('id')->get()->toArray();

        $this->assertSame(['categories'=>0, 'services'=>0], $import->run($full));
        $this->assertSame($before, CatalogService::orderBy('id')->get()->toArray());
    }

    public function test_upgrade_from_100_and_invalid_input_are_atomic(): void
    {
        $full = $this->input();
        $legacy = [
            'categories'=>array_values(array_filter($full['categories'], fn ($category) => $category['slug'] !== 'lifestyle')),
            'services'=>array_slice($full['services'],0,100),
        ];
        $import = app(ImportCatalog::class);
        $this->assertSame(['categories'=>8, 'services'=>100], $import->run($legacy));
        $before = CatalogService::orderBy('id')->get()->keyBy('slug')->map->catalog_category_id->all();
        $ids = CatalogService::orderBy('id')->pluck('id','slug')->all();
        $this->assertSame(['categories'=>1,'services'=>50], $import->run($full));
        $this->assertSame($before, CatalogService::whereIn('slug',array_keys($before))->orderBy('id')->get()->keyBy('slug')->map->catalog_category_id->all());
        $this->assertSame($ids, CatalogService::whereIn('slug',array_keys($ids))->orderBy('id')->pluck('id','slug')->all());

        $full['services'][] = $full['services'][0];
        $full['categories'][] = ['slug'=>'invalid-probe','name_es'=>'Prueba','name_en'=>'Probe','sort_order'=>10];
        try {
            $import->run($full);
            $this->fail('Invalid duplicate accepted.');
        } catch (ValidationException) {
            $this->assertDatabaseMissing('catalog_categories', ['slug'=>'invalid-probe']);
            $this->assertDatabaseCount('catalog_services', 150);
        }
    }

    public function test_private_filter_labels_and_local_initials(): void
    {
        app(ImportCatalog::class)->run($this->input());
        if (! Route::has('subscriptions.create')) {
            Route::get('/test-subscription-choice', fn () => 'selector')->name('subscriptions.create');
            Route::getRoutes()->refreshNameLookups();
        }
        $this->get('/catalog')->assertRedirect('/login');
        $account = User::factory()->create();
        $account->forceFill(['status'=>'active', 'locale'=>'en'])->save();
        $this->actingAs($account)->withSession(['auth_version'=>0])
            ->get('/catalog?q=chatgpt&category=ai')->assertOk()->assertSee('Artificial intelligence')
            ->assertSee('Choose ChatGPT')->assertSee('Custom service')->assertSee('CH')
            ->assertDontSee('logos/ai/chatgpt.png')->assertDontSee('https://chatgpt.com');
        $this->post('/locale', ['locale'=>'es'])->assertRedirect();
        $this->get('/catalog?q=chatgpt&category=gaming')->assertOk()->assertSee('No hay servicios que coincidan.');
        $this->get('/catalog?q=%25')->assertOk()->assertSee('No hay servicios que coincidan.');
        $this->assertDatabaseCount('catalog_categories', 9);
    }

    private function input(): array
    {
        return json_decode(file_get_contents(database_path('data/catalog.json')), true, flags: JSON_THROW_ON_ERROR);
    }
}
