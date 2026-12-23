<?php

namespace Tests\Feature;

use App\Models\CatalogLogo;
use App\Models\CatalogService;
use App\Models\Subscription;
use App\Models\User;
use App\Support\InitialCatalogInventory;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BetaUiReservedCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_sealed_originals_remain_private_and_reserved_services_work_in_both_languages(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-31 12:00', 'Europe/Madrid'));
        $operator = User::factory()->create(['rank' => 'administrator', 'status' => 'active']);
        $disk = Storage::fake('local');
        $root = base_path('.ia/design/service-catalog');
        $destination = InitialCatalogInventory::DIRECTORY.'/';
        foreach (['categories.json', 'services-150.json', 'fuentes-150.csv'] as $name) {
            $disk->put($destination.$name, file_get_contents($root.'/'.$name));
        }
        $disk->put($destination.'catalog.json', file_get_contents(database_path('data/catalog.json')));
        $rows = json_decode(file_get_contents($root.'/services-150.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach ($rows as $entry) {
            $disk->put($destination.$entry['logo'], file_get_contents($root.'/'.$entry['logo']));
        }
        $this->artisan('zanev:catalog-import', ['--publish-initial-as' => $operator->id, '--destination' => 'localhost', '--json' => true])
            ->expectsOutputToContain('"private_review":148')->assertSuccessful();
        $this->assertDatabaseCount('catalog_categories', 9);
        $this->assertDatabaseCount('catalog_services', 150);
        $this->assertDatabaseCount('catalog_logos', 150);

        $services = CatalogService::with('category', 'logoVersions')->get()->keyBy('slug');
        $public = collect(\Illuminate\Support\Facades\File::allFiles(public_path()))
            ->where(fn ($file) => strtolower($file->getExtension()) === 'png')
            ->map(fn ($file) => hash_file('sha256', $file->getPathname()))->all();
        foreach ($rows as $entry) {
            $service = $services->get($entry['slug']);
            $logo = $service->logoVersions->sole();
            $this->assertSame($entry['category_slug'], $service->category->slug);
            $this->assertSame($entry['logo_sha256'], hash('sha256', $disk->get($destination.$entry['logo'])));
            $this->assertSame($entry['logo_sha256'], $logo->provenance['input_sha256']);
            $this->assertSame($entry['logo_source']['source_url'], $logo->source);
            $this->assertSame($entry['logo_source']['license_status'], $logo->terms);
            $this->assertSame($logo->sha256, hash('sha256', $disk->get($logo->path)));
            $response = $this->get(route('catalog.logo', $service));
            if (in_array($entry['slug'], ['filmin', 'pcloud'], true)) {
                $this->assertSame($logo->sha256, hash('sha256', $response->assertOk()->getContent()));
            } else {
                $this->assertSame('pending', $logo->status);
                $this->assertNotContains($entry['logo_sha256'], $public);
                $this->assertNotContains($logo->sha256, $public);
                $response->assertNotFound();
            }
        }
        $this->get(route('catalog.credits'))->assertOk()->assertSee('Comunidad Filmin S.L.')->assertSee('PCloud.svg');

        $service = $services['netflix'];
        foreach (['es' => 'Nétflix', 'en' => 'nEtFlIx'] as $locale => $query) {
            $owner = User::factory()->create(['status' => 'active', 'locale' => $locale]);
            $this->actingAs($owner)->withSession(['auth_version' => 0]);
            $this->get(route('search.index', ['q' => $query]))->assertOk()->assertSee('Netflix')->assertSee('service=netflix', false);
            $this->get(route('catalog.index', ['q' => 'Netflix']))->assertOk()->assertSee('data-service-slug="netflix"', false);
            $create = $this->get(route('subscriptions.create', ['service' => 'netflix']))->assertOk()->assertSee('Netflix');
            $create->assertDontSee(route('catalog.logo', $service), false);
            $this->post(route('subscriptions.store'), [
                'name' => 'Netflix · '.$locale, 'catalog_service_id' => $service->id, 'amount' => '23', 'currency' => 'EUR',
                'expense_category_id' => $service->category->expenseSuggestion->id, 'start_date' => '2027-01-01',
                'anchor_date' => '2027-02-01', 'frequency_unit' => 'month', 'frequency_interval' => 1,
                'first_payment_made' => false, 'auto_renew' => true,
            ])->assertSessionHasNoErrors();
            $subscription = Subscription::ownedBy($owner)->sole();
            $this->assertSame($service->id, $subscription->catalog_service_id);
            foreach ([route('subscriptions.show', $subscription), route('dashboard'), route('calendar', ['mode'=>'range'])] as $path) {
                $this->get($path)->assertOk()->assertSee('Netflix · '.$locale)
                    ->assertDontSee(route('catalog.logo', $service), false);
            }
            $other = $locale === 'es' ? 'en' : 'es';
            $this->get(route('dashboard'))->assertDontSee('Netflix · '.$other);
        }

        $snapshot = fn () => collect(['catalog_categories', 'catalog_services', 'catalog_logos', 'subscriptions', 'users'])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
        $before = $snapshot();
        $files = $disk->allFiles();
        $this->artisan('zanev:catalog-import', ['--publish-initial-as' => $operator->id, '--json' => true])
            ->expectsOutputToContain('"already_active":2')->assertSuccessful();
        $this->assertSame($before, $snapshot());
        $this->assertSame($files, $disk->allFiles());
        $this->assertSame(148, CatalogLogo::where('status', 'pending')->count());
    }
}
