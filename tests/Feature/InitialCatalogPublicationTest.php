<?php

namespace Tests\Feature;

use App\Models\CatalogLogo;
use App\Models\CatalogService;
use App\Models\User;
use App\Support\InitialCatalogInventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;
use Tests\TestCase;

class InitialCatalogPublicationTest extends TestCase
{
    use RefreshDatabase;

    private const CREDITS = [
        'filmin' => ['Comunidad Filmin S.L.', 'https://commons.wikimedia.org/wiki/File:Logo_Filmin_2023.png'],
        'pcloud' => ['pCloud', 'https://commons.wikimedia.org/wiki/File:PCloud.svg'],
    ];

    public function test_restricted_production_requires_and_serves_every_exact_original(): void
    {
        $this->package();
        $operator = $this->account('administrator');
        $disk = Storage::disk('local');
        $directory = InitialCatalogInventory::DIRECTORY.'/';
        $rows = json_decode($disk->get($directory.'services-150.json'), true);
        $paths = array_column($rows, 'logo', 'slug');
        $nintendo = $directory.$paths['nintendo-switch-online'];
        $input = ['--publish-initial-as' => $operator->id, '--destination' => 'production', '--json' => true];
        $original = $disk->get($nintendo);
        $disk->delete($nintendo);
        $this->artisan('zanev:catalog-import', $input)->assertFailed();
        $disk->put($nintendo, $disk->get($directory.$paths['filmin']));
        $this->artisan('zanev:catalog-import', $input)->assertFailed();
        $this->assertDatabaseCount('catalog_services', 0);

        $disk->put($nintendo, $original);
        $this->assertNotSame($original, app(\App\Support\ReadCatalogPng::class)->readBytes($original));
        $this->artisan('zanev:catalog-import', $input)->expectsOutputToContain('"published":150')->assertSuccessful();
        $this->artisan('zanev:catalog-import', $input)->expectsOutputToContain('"already_active":150')->assertSuccessful();
        $this->assertDatabaseCount('catalog_categories', 9);
        $this->assertDatabaseCount('catalog_services', 150);
        $this->assertDatabaseCount('catalog_logos', 150);
        foreach (array_keys(self::CREDITS) as $slug) {
            $this->assertVersionCredit($slug, $this->service($slug)->approvedLogo, 'catalog.logo.publish_initial');
        }
        $service = $this->service('nintendo-switch-online');
        $logo = $service->approvedLogo;
        $this->assertSame($original, $this->get(route('catalog.logo', $service))->assertOk()->getContent());
        $this->assertSame('ADR-042 / FIX-0017', $logo->provenance['publication']['owner_authorization']['reference']);
        $this->assertNull($logo->provenance['publication']['credit']);
        $this->loginAs($operator);
        $this->delete(route('admin.services.logos.withdraw', $service), ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->artisan('zanev:catalog-import', $input)->expectsOutputToContain('"local_decision":1')->assertSuccessful();
        $this->get(route('catalog.logo', $service))->assertNotFound();
        $this->post(route('admin.services.logos.restore', [$service, $logo]), $this->approval($logo) + ['status' => 'withdrawn'])
            ->assertSessionHasNoErrors();
        $this->assertSame($original, $this->get(route('catalog.logo', $service))->assertOk()->getContent());
    }

    public function test_direct_approval_withdrawal_and_restoration_share_the_credit_for_each_version(): void
    {
        $this->package();
        $operator = $this->account('administrator');
        $this->loginAs($operator);
        $this->artisan('zanev:catalog-import', ['--review-as' => $operator->id])->assertSuccessful();

        foreach (array_keys(self::CREDITS) as $slug) {
            $service = $this->service($slug);
            $logo = $service->logoVersions()->sole();
            $logo->update(['attribution' => 'Nota administrativa '.$slug]);
            $this->post(route('admin.services.logos.approve', [$service, $logo]), $this->approval($logo))->assertSessionHasNoErrors();
            $this->assertVersionCredit($slug, $logo, 'catalog.logo.approve');
            $this->delete(route('admin.services.logos.withdraw', $service), ['confirmed' => 1])->assertSessionHasNoErrors();
            $this->assertCreditUnavailable($slug);
            $this->assertSame(self::CREDITS[$slug][1], $logo->fresh()->provenance['publication']['credit']['source']);
            $this->post(route('admin.services.logos.restore', [$service, $logo]), $this->approval($logo) + ['status' => 'withdrawn'])
                ->assertSessionHasNoErrors();
            $this->assertVersionCredit($slug, $logo, 'catalog.logo.restore');
            $this->assertSame('Nota administrativa '.$slug, $logo->fresh()->attribution);
        }
    }

    public function test_both_adopted_versions_recover_credit_after_return_to_the_queue(): void
    {
        $this->package();
        $operator = $this->account('administrator');
        $this->loginAs($operator);
        $this->artisan('zanev:catalog-import', ['--review-as' => $operator->id])->assertSuccessful();
        $this->install($operator)->assertSuccessful();
        $audits = [];
        $versions = [];
        foreach (array_keys(self::CREDITS) as $slug) {
            $versions[$slug] = $this->service($slug)->logoVersions()->sole();
            $this->assertVersionCredit($slug, $versions[$slug], 'catalog.logo.publish_initial');
            $audits[] = DB::table('audit_logs')->where('action', 'catalog.logo.publish_initial')
                ->where('target_id', $versions[$slug]->id)->sole()->id;
        }
        $this->returnPublications($operator, $audits)->assertSuccessful();
        foreach ($versions as $slug => $logo) {
            $this->assertCreditUnavailable($slug);
            $this->assertSame('pending', $logo->fresh()->status);
            $this->assertArrayNotHasKey('publication', $logo->fresh()->provenance);
        }
        $this->install($operator)->expectsOutputToContain('"local_decision":2')->assertSuccessful();
        foreach ($versions as $slug => $logo) {
            $this->post(route('admin.services.logos.approve', [$logo->service, $logo]), $this->approval($logo))->assertSessionHasNoErrors();
            $this->assertVersionCredit($slug, $logo, 'catalog.logo.approve');
        }
    }

    public function test_preview_and_repair_are_scoped_to_exact_active_versions_and_lead_to_a_no_op(): void
    {
        $this->package();
        $operator = $this->account('administrator');
        $before = $this->snapshot();
        $this->artisan('zanev:catalog-import', ['--preview-initial-as' => null])->assertFailed();
        $this->artisan('zanev:catalog-import', ['--repair-initial-credits-as' => null])->assertFailed();
        $this->artisan('zanev:catalog-import', ['--preview-initial-as' => $operator->id, '--destination' => 'localhost'])
            ->expectsOutputToContain('"no_active_version":2')->expectsOutputToContain('"eligible_with_credit":2')->assertSuccessful();
        $this->artisan('zanev:catalog-import', ['--preview-initial-as' => $operator->id, '--destination' => 'production'])
            ->expectsOutputToContain('"no_active_version":150')->expectsOutputToContain('"owner_authorized_restricted":148')->assertSuccessful();
        $this->assertSame($before, $this->snapshot());

        $this->install($operator)->assertSuccessful();
        $published = [];
        foreach (array_keys(self::CREDITS) as $slug) {
            $logo = $this->service($slug)->logoVersions()->sole();
            $provenance = $logo->provenance;
            unset($provenance['publication']);
            $logo->update(['provenance' => $provenance, 'attribution' => 'Nota local '.$slug]);
            $published[$slug] = $logo;
            $this->get(route('catalog.logo', $logo->service))->assertOk();
            $this->get(route('catalog.credits'))->assertDontSee(self::CREDITS[$slug][1]);
        }
        $beforeRepair = $this->snapshot();
        $this->artisan('zanev:catalog-import', ['--preview-initial-as' => $operator->id])
            ->expectsOutputToContain('"would_repair_credit":2')->assertSuccessful();
        $this->artisan('zanev:catalog-import', ['--repair-initial-credits-as' => $this->account('user')->id])->assertFailed();
        $this->assertSame($beforeRepair, $this->snapshot());

        $filmin = $published['filmin'];
        $filmin->update(['source' => 'https://example.test/other-file']);
        $this->artisan('zanev:catalog-import', ['--repair-initial-credits-as' => $operator->id])
            ->expectsOutputToContain('"version_conflict":1')->expectsOutputToContain('"credit_repaired":1')->assertFailed();
        $this->assertArrayNotHasKey('publication', $filmin->fresh()->provenance);
        $filmin->update(['source' => $this->sourceFor('filmin')]);
        $this->artisan('zanev:catalog-import', ['--repair-initial-credits-as' => $operator->id])
            ->expectsOutputToContain('"credit_repaired":1')->assertSuccessful();
        foreach ($published as $slug => $logo) {
            $this->assertVersionCredit($slug, $logo, 'catalog.logo.repair_credit');
            $this->assertSame('Nota local '.$slug, $logo->fresh()->attribution);
            $this->assertSame(InitialCatalogInventory::BATCH, $logo->fresh()->approval_reference);
        }
        $after = $this->snapshot();
        $this->artisan('zanev:catalog-import', ['--repair-initial-credits-as' => $operator->id])
            ->expectsOutputToContain('"credit_current":2')->assertSuccessful();
        $this->assertSame($after, $this->snapshot());
    }

    public function test_installation_from_the_private_package_is_idempotent_and_exposes_only_credited_versions(): void
    {
        $this->package();
        $operator = $this->account('administrator');

        $this->install($operator)->expectsOutputToContain('"published":2')->assertSuccessful();
        $this->assertDatabaseCount('catalog_categories', 9);
        $this->assertDatabaseCount('catalog_services', 150);
        $this->assertDatabaseCount('catalog_logos', 150);
        $this->assertSame(148, CatalogLogo::where('status', 'pending')->count());

        $filmin = $this->service('filmin');
        $this->get(route('catalog.logo', $filmin))->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame($filmin->logo_sha256, hash('sha256', $this->get(route('catalog.logo', $filmin))->getContent()));
        $this->get(route('catalog.logo', $this->service('netflix')))->assertNotFound();
        $this->get(route('catalog.credits'))->assertOk()->assertSee('Comunidad Filmin S.L.')->assertSee('pCloud')
            ->assertSee('https://creativecommons.org/licenses/by-sa/4.0/')->assertDontSee('Netflix');
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $operator->id, 'action' => 'catalog.logo.publish_initial', 'target_id' => $filmin->approvedLogo->id,
        ]);

        $before = $this->snapshot();
        $this->install($operator)->expectsOutputToContain('"already_active":2')->assertSuccessful();
        $this->assertSame($before, $this->snapshot());

        $audit = DB::table('audit_logs')->where('action', 'catalog.logo.publish_initial')->where('target_id', $filmin->approvedLogo->id)->sole();
        $this->returnPublications($operator, [$audit->id])->expectsOutputToContain('"result":"rolled_back"')->assertSuccessful();
        $this->assertSame('withdrawn', $filmin->logoVersions()->sole()->status);
        $this->get(route('catalog.logo', $filmin))->assertNotFound();
        $this->install($operator)->expectsOutputToContain('"local_decision":1')->assertSuccessful();
        $this->assertDatabaseCount('catalog_logos', 150);
    }

    public function test_rollback_restores_an_adopted_version_and_preserves_a_later_decision(): void
    {
        $this->package();
        $operator = $this->account('administrator');
        $this->artisan('zanev:catalog-import', ['--review-as' => $operator->id])->assertSuccessful();
        $filmin = $this->service('filmin');
        $previous = $filmin->logoVersions()->sole();
        $before = $previous->getAttributes();
        $pcloud = $this->service('pcloud');
        $this->install($operator)->assertSuccessful();
        $audits = DB::table('audit_logs')->where('action', 'catalog.logo.publish_initial')->pluck('id', 'target_id');

        $pcloudVersion = $pcloud->logoVersions()->sole();
        $this->loginAs($operator)->delete(route('admin.services.logos.withdraw', $pcloud), ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->post(route('admin.services.logos.restore', [$pcloud, $pcloudVersion]), $this->approval($pcloudVersion) + ['status' => 'withdrawn'])
            ->assertSessionHasNoErrors();
        $this->returnPublications($this->account('user'), [$audits[$previous->id]])->assertFailed();
        $this->returnPublications($operator, [$audits[$previous->id], $audits[$pcloudVersion->id]])
            ->expectsOutputToContain('"result":"rolled_back"')->expectsOutputToContain('"result":"changed_since_publication"')->assertFailed();
        $after = $previous->fresh()->getAttributes();
        unset($before['updated_at'], $after['updated_at']);
        $this->assertEquals($before, $after);
        $this->get(route('catalog.logo', $filmin))->assertNotFound();
        $this->get(route('catalog.logo', $pcloud))->assertOk();
        $this->returnPublications($operator, [$audits[$previous->id]])->expectsOutputToContain('"result":"already_rolled_back"')->assertSuccessful();
        $this->install($operator)->expectsOutputToContain('"local_decision":1')->assertSuccessful();
        $this->assertDatabaseCount('catalog_logos', 150);
    }

    public function test_update_adopts_exact_pending_versions_without_new_quarantine_files(): void
    {
        $this->package();
        $operator = $this->account('administrator');
        $this->artisan('zanev:catalog-import', ['--review-as' => $operator->id])->assertSuccessful();
        $version = $this->service('filmin')->logoVersions()->sole();
        $version->update(['attribution' => 'Nota adicional revisada por el administrador']);
        $paths = Storage::disk('local')->files('catalog-logos/quarantine');

        $this->install($operator)->expectsOutputToContain('"added_versions":0')->assertSuccessful();
        $this->assertSame($paths, Storage::disk('local')->files('catalog-logos/quarantine'));
        $this->assertSame('approved', $version->fresh()->status);
        $this->assertSame('Nota adicional revisada por el administrador', $version->fresh()->attribution);
        $this->get(route('catalog.credits'))->assertSee('Comunidad Filmin S.L.');
    }

    public function test_update_preserves_changed_identity_rejection_replacement_and_withdrawal(): void
    {
        $this->package();
        $operator = $this->account('administrator');
        $this->loginAs($operator);
        $this->artisan('zanev:catalog-import', ['--review-as' => $operator->id])->assertSuccessful();

        $renamed = $this->service('kimi');
        $renamed->update(['slug' => 'local-kimi', 'name' => 'Nombre local']);
        $disabled = $this->service('netflix');
        $disabled->update(['active' => false, 'catalog_category_id' => $renamed->catalog_category_id]);

        $filmin = $this->service('filmin');
        $rejected = $filmin->logoVersions()->sole();
        $this->post(route('admin.services.logos.reject', [$filmin, $rejected]), [
            'sha256' => $rejected->sha256, 'reference' => 'Decisión previa de pruebas',
        ])->assertSessionHasNoErrors();

        $pcloud = $this->service('pcloud');
        $this->post(route('admin.services.logos.upload', $pcloud), [
            'logo' => UploadedFile::fake()->createWithContent('fixture.png', $this->png()),
            'source' => 'https://example.test/fixture', 'terms' => 'Synthetic fixture only',
        ])->assertSessionHasNoErrors();
        $replacement = $pcloud->logoVersions()->latest('id')->firstOrFail();
        $this->post(route('admin.services.logos.approve', [$pcloud, $replacement]), $this->approval($replacement))
            ->assertSessionHasNoErrors();

        $before = $this->snapshot();
        $this->install($operator)->expectsOutputToContain('"service_identity_conflict":')->assertSuccessful();
        $this->assertSame($before, $this->snapshot());
        $this->assertDatabaseMissing('catalog_services', ['slug' => 'kimi']);
        $this->assertSame('Nombre local', $renamed->fresh()->name);
        $this->assertFalse($disabled->fresh()->active);
        $this->assertSame($renamed->catalog_category_id, $disabled->fresh()->catalog_category_id);
        $this->assertSame('rejected', $rejected->fresh()->status);
        $this->assertSame($replacement->sha256, $pcloud->fresh()->logo_sha256);
        $this->delete(route('admin.services.logos.withdraw', $pcloud), ['confirmed' => 1])->assertSessionHasNoErrors();
        $this->install($operator)->assertSuccessful();
        $this->assertSame('withdrawn', $replacement->fresh()->status);
        $this->get(route('catalog.logo', $pcloud))->assertNotFound();

        $this->post(route('admin.services.logos.restore', [$pcloud, $replacement]), $this->approval($replacement) + ['status' => 'withdrawn'])
            ->assertSessionHasNoErrors();
        $this->assertSame($this->png(), $this->get(route('catalog.logo', $pcloud))->assertOk()->getContent());
    }

    public function test_interruption_reports_unprocessed_rows_and_resumes_with_stable_storage_paths(): void
    {
        $this->package();
        $operator = $this->account('administrator');
        $this->artisan('zanev:catalog-import')->assertSuccessful();
        $filmin = $this->service('filmin');
        $row = app(\App\Support\ReadCatalogPng::class)->readBytes($this->mark('filmin'));
        $sha = hash('sha256', $row);
        $id = Uuid::uuid5(Uuid::NAMESPACE_OID, "zanevspace/catalog/approved/{$filmin->id}/{$sha}");
        $path = "catalog-logos/approved/{$id}.png";
        $disk = Storage::disk('local');
        $disk->makeDirectory($path.'.part');

        $this->install($operator)->expectsOutputToContain('"interrupted":1')->assertFailed();
        $this->assertSame(0, $filmin->logoVersions()->count());
        $this->assertNull($filmin->fresh()->logo_path);
        $this->get(route('catalog.logo', $filmin))->assertNotFound();
        $this->assertGreaterThan(0, CatalogLogo::count());
        $this->assertLessThan(150, CatalogLogo::count());

        $disk->deleteDirectory($path.'.part');
        $disk->put($path, $row);
        $this->install($operator)->assertSuccessful();
        $this->assertSame($path, $filmin->fresh()->logo_path);
        $this->assertCount(2, $disk->files('catalog-logos/approved'));
        $this->assertCount(150, $disk->files('catalog-logos/quarantine'));
        $this->assertDatabaseCount('catalog_logos', 150);
    }

    public function test_manifest_and_png_mismatches_and_invalid_operator_stop_before_installing(): void
    {
        $this->package();
        $operator = $this->account('administrator');
        $this->install($this->account('user'))->assertFailed();
        $this->install($this->account('administrator', false))->assertFailed();
        $this->artisan('zanev:catalog-import', ['--review-as' => $operator->id, '--publish-initial-as' => $operator->id])
            ->assertFailed();

        $disk = Storage::disk('local');
        $csv = InitialCatalogInventory::DIRECTORY.'/fuentes-150.csv';
        $original = $disk->get($csv);
        $disk->put($csv, $original."\n");
        $this->install($operator)->expectsOutputToContain('Sealed catalog input does not match')->assertFailed();
        $disk->put($csv, $original);
        $disk->put(InitialCatalogInventory::DIRECTORY.'/logos/entertainment/filmin.png', 'invalid PNG');
        $this->install($operator)->expectsOutputToContain('Private PNG digest mismatch for filmin')->assertFailed();
        $this->assertDatabaseCount('catalog_services', 0);
        $this->assertDatabaseCount('catalog_logos', 0);
        $this->assertCount(0, $disk->allFiles('catalog-logos'));
    }

    public function test_bulk_selection_checks_membership_and_state_before_writing_and_restores_only_selected_versions(): void
    {
        $this->package();
        $operator = $this->account('administrator');
        $this->artisan('zanev:catalog-import', ['--review-as' => $operator->id])->assertSuccessful();
        $first = $this->service('filmin')->logoVersions()->sole();
        $second = $this->service('pcloud')->logoVersions()->sole();
        $untouched = $this->service('spotify')->logoVersions()->sole();
        $url = route('admin.services.logos.batch');
        $selection = [$this->choice($first), $this->choice($second)];
        $data = ['operation' => 'approve', 'selection' => $selection, 'reference' => 'Autorización sintética', 'confirmed' => 1];

        $this->loginAs($this->account('user'))->post($url, $data)->assertForbidden();
        $this->loginAs($operator)->get('/admin/catalog?logo_status=pending&q=filmin')->assertOk()->assertSee($selection[0], false)
            ->assertDontSee($selection[1], false);
        $this->post($url, array_replace($data, ['selection' => [$selection[0], $this->choice($second, $untouched->catalog_service_id)]]))
            ->assertSessionHasErrors('logo');
        $this->assertSame('pending', $first->fresh()->status);
        $this->assertCount(0, Storage::disk('local')->files('catalog-logos/approved'));
        $this->post($url, array_replace($data, ['selection' => [$selection[0], $this->choice($untouched)]]))
            ->assertSessionHasErrors('logo');
        $this->assertSame('pending', $first->fresh()->status);
        $this->assertSame('pending', $untouched->fresh()->status);
        $this->post($url, $data)->assertSessionHasNoErrors();
        $this->assertSame('approved', $first->fresh()->status);
        $this->assertSame('approved', $second->fresh()->status);
        $this->assertVersionCredit('filmin', $first, 'catalog.logo.approve');
        $this->assertVersionCredit('pcloud', $second, 'catalog.logo.approve');
        $this->assertSame('pending', $untouched->fresh()->status);
        $this->post($url, $data)->assertSessionHasErrors('logo');

        $withdraw = array_replace($data, ['operation' => 'withdraw', 'selection' => [$this->choice($first->fresh()), $this->choice($second->fresh())]]);
        $this->post($url, $withdraw)->assertSessionHasNoErrors();
        $this->get(route('catalog.logo', $first->service))->assertNotFound();
        $this->get('/admin/catalog?logo_status=withdrawn&q=filmin')->assertOk();
        $this->post($url, array_replace($data, ['operation' => 'restore', 'selection' => [$this->choice($first->fresh())]]))
            ->assertSessionHasNoErrors();
        $this->get(route('catalog.logo', $first->service))->assertOk();
        $this->get(route('catalog.logo', $second->service))->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['action' => 'catalog.logo.restore', 'target_id' => $first->id]);
    }

    private function install(User $operator)
    {
        return $this->artisan('zanev:catalog-import', ['--publish-initial-as' => $operator->id, '--json' => true]);
    }

    private function returnPublications(User $operator, array $auditIds)
    {
        return $this->artisan('zanev:catalog-import', ['--rollback-initial-as' => $operator->id, '--publication-audit' => $auditIds]);
    }

    private function package(): void
    {
        $disk = Storage::fake('local');
        $dir = InitialCatalogInventory::DIRECTORY.'/';
        $root = base_path('.ia/design/service-catalog');
        foreach (['categories.json', 'services-150.json', 'fuentes-150.csv'] as $name) {
            $disk->put($dir.$name, file_get_contents($root.'/'.$name));
        }
        $disk->put($dir.'catalog.json', file_get_contents(database_path('data/catalog.json')));
        foreach (json_decode(file_get_contents($root.'/services-150.json'), true) as $entry) {
            $disk->put($dir.$entry['logo'], file_get_contents($root.'/'.$entry['logo']));
        }
    }

    private function mark(string $slug): string
    {
        $rows = json_decode(Storage::disk('local')->get(InitialCatalogInventory::DIRECTORY.'/services-150.json'), true);
        $path = array_column($rows, 'logo', 'slug')[$slug];

        return Storage::disk('local')->get(InitialCatalogInventory::DIRECTORY.'/'.$path);
    }

    private function sourceFor(string $slug): string
    {
        $rows = json_decode(Storage::disk('local')->get(InitialCatalogInventory::DIRECTORY.'/services-150.json'), true);

        return array_column($rows, 'logo_source', 'slug')[$slug]['source_url'];
    }

    private function assertVersionCredit(string $slug, CatalogLogo $version, string $action): void
    {
        [$author, $source] = self::CREDITS[$slug];
        $logo = $version->fresh();
        $service = $logo->service;
        $sha = hash('sha256', $this->mark($slug));
        $publication = $logo->provenance['publication'];
        $this->assertSame('approved', $logo->status);
        $this->assertSame($logo->id, $service->approvedLogo->id);
        $this->assertSame($sha, $publication['input_sha256']);
        $this->assertSame($service->logo_sha256, $publication['output_sha256']);
        $this->assertSame($this->sourceFor($slug), $publication['source']);
        $this->assertSame($logo->terms, $publication['terms']);
        $this->assertStringContainsString('PNG RGBA', $publication['transformation']);
        $this->assertSame($author, $publication['credit']['author']);
        $this->assertSame($source, $publication['credit']['source']);
        $this->assertSame('https://creativecommons.org/licenses/by-sa/4.0/', $publication['credit']['license']);
        $this->assertSame($publication['output_sha256'], hash('sha256', $this->get(route('catalog.logo', $service))
            ->assertOk()->assertHeader('Content-Type', 'image/png')->getContent()));
        foreach (['es' => 'Ficha del original', 'en' => 'Original file record'] as $locale => $label) {
            $this->post('/locale', ['locale' => $locale])->assertRedirect();
            $this->get(route('catalog.credits'))->assertOk()->assertSee($author)->assertSee($label)
                ->assertSee($source)->assertSee($publication['credit']['license'])->assertSee(route('catalog.logo', $service));
        }
        $event = DB::table('audit_logs')->where('action', $action)->where('target_id', $logo->id)->latest('id')->first();
        $this->assertSame($publication['credit'], json_decode($event->changes, true)['credit']);
    }

    private function assertCreditUnavailable(string $slug): void
    {
        $this->get(route('catalog.logo', $this->service($slug)))->assertNotFound();
        $this->get(route('catalog.credits'))->assertOk()->assertDontSee(self::CREDITS[$slug][1]);
    }

    private function snapshot(): array
    {
        return [
            DB::table('catalog_services')->orderBy('id')->get()->toJson(),
            DB::table('catalog_logos')->orderBy('id')->get()->toJson(),
            DB::table('audit_logs')->orderBy('id')->get()->toJson(),
            Storage::disk('local')->allFiles('catalog-logos'),
        ];
    }

    private function service(string $slug): CatalogService
    {
        return CatalogService::where('slug', $slug)->sole();
    }

    private function account(string $rank, bool $verified = true): User
    {
        return User::factory()->create(['rank' => $rank, 'status' => 'active', 'email_verified_at' => $verified ? now() : null]);
    }

    private function loginAs(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth_version' => 0]);
    }

    private function approval(CatalogLogo $logo): array
    {
        return ['sha256' => $logo->sha256, 'reference' => 'Autorización sintética', 'confirmed' => 1];
    }

    private function choice(CatalogLogo $logo, ?int $service = null): string
    {
        return implode(':', [$service ?? $logo->catalog_service_id, $logo->id, $logo->sha256, $logo->status]);
    }

    private function png(): string
    {
        $chunk = fn (string $name, string $bytes): string => pack('N', strlen($bytes)).$name.$bytes.hash('crc32b', $name.$bytes, true);
        $scanlines = str_repeat("\0".str_repeat("\x11\x33\x55", 16), 16);

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 16, 16, 8, 2, 0, 0, 0)).
            $chunk('IDAT', gzcompress($scanlines)).$chunk('IEND', '');
    }
}
