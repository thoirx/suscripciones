<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\CatalogLogo;
use App\Models\CatalogService;
use App\Models\User;
use App\Services\ImportCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CatalogAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_upload_exact_approval_replacement_and_withdrawal(): void
    {
        $disk = Storage::build(['driver'=>'local','root'=>sys_get_temp_dir().'/catalog-test-'.Str::uuid()]);
        Storage::set('local',$disk);
        try {
            $operator = $this->user('administrator');
            $member = $this->user('user');
            $this->loginAs($member)->get('/admin/catalog')->assertForbidden();
            $this->loginAs($operator)->get('/admin/catalog')->assertOk();
            $this->post('/admin/catalog/categories', [
                'slug'=>'synthetic-group','name_es'=>'Grupo sintético','name_en'=>'Synthetic group','active'=>'1','sort_order'=>42,
            ])->assertSessionHasNoErrors();
            $category = CatalogCategory::where('slug','synthetic-group')->sole();
            $this->post('/admin/catalog/services', [
                'slug'=>'synthetic-service','name'=>'Synthetic service','catalog_category_id'=>$category->id,'active'=>'1',
            ])->assertSessionHasNoErrors();
            $item = CatalogService::where('slug','synthetic-service')->sole();
            $route = '/admin/catalog/services/'.$item->id.'/logos';
            $public = '/catalog/images/'.$item->id;

            $this->post($route, $this->upload('invalid png'))->assertSessionHasErrors('logo');
            $this->assertDatabaseCount('catalog_logos',0);
            $candidate = $this->png(25);
            $this->post($route,$this->upload($candidate))->assertSessionHasNoErrors();
            $first = CatalogLogo::query()->sole();
            $disk->assertExists($first->path);
            $this->get($public)->assertNotFound();
            $this->get($route.'/'.$first->id)->assertOk()->assertHeader('content-type','image/png');
            $this->loginAs($member)->get($route.'/'.$first->id)->assertForbidden();
            $this->post($route.'/'.$first->id.'/approval',$this->approval($first->sha256))->assertForbidden();

            $this->loginAs($operator)->post($route.'/'.$first->id.'/approval',$this->approval(str_repeat('a',64)))
                ->assertSessionHasErrors('logo');
            $this->post($route.'/'.$first->id.'/approval',$this->approval($first->sha256))->assertSessionHasNoErrors();
            $published = $this->get($public)->assertOk()->assertHeader('X-Content-Type-Options','nosniff')->getContent();
            $this->assertSame(hash('sha256',$candidate),hash('sha256',$published));

            $replacement = $this->png(99);
            $this->post($route,$this->upload($replacement))->assertSessionHasNoErrors();
            $second = CatalogLogo::where('status','pending')->sole();
            $this->assertSame($published,$this->get($public)->getContent());
            $this->post($route.'/'.$second->id.'/approval',$this->approval($second->sha256))->assertSessionHasNoErrors();
            $this->assertSame($replacement,$this->get($public)->getContent());
            $this->assertSame('superseded',$first->fresh()->status);

            $this->patch('/admin/catalog/categories/'.$category->id,[
                'slug'=>$category->slug,'name_es'=>'Editada','name_en'=>'Edited','active'=>'0','sort_order'=>42,
            ])->assertSessionHasNoErrors();
            $this->get($public)->assertNotFound();
            $this->assertSame('Edited',$category->fresh()->name_en);
            $this->patch('/admin/catalog/categories/'.$category->id,[
                'slug'=>$category->slug,'name_es'=>'Editada','name_en'=>'Edited','active'=>'1','sort_order'=>42,
            ])->assertSessionHasNoErrors();
            $this->patch('/admin/catalog/services/'.$item->id,[
                'slug'=>$item->slug,'name'=>'Edited service','catalog_category_id'=>$category->id,'active'=>'0',
            ])->assertSessionHasNoErrors();
            $this->get($public)->assertNotFound();
            $this->patch('/admin/catalog/services/'.$item->id,[
                'slug'=>$item->slug,'name'=>'Edited service','catalog_category_id'=>$category->id,'active'=>'1',
            ])->assertSessionHasNoErrors();
            app(ImportCatalog::class)->run(json_decode(file_get_contents(database_path('data/catalog.json')),true));
            $this->assertSame('Edited service',$item->fresh()->name);
            $this->assertSame($replacement,$this->get($public)->getContent());
            $disk->delete($item->fresh()->logo_path);
            $this->get($public)->assertNotFound();
            $this->get('/catalog?q=Edited+service')->assertOk()->assertDontSee($public);
            $this->delete('/admin/catalog/services/'.$item->id.'/logo',['confirmed'=>'1'])->assertSessionHasNoErrors();
            $this->assertNull($item->fresh()->logo_path);
            $this->assertDatabaseHas('audit_logs',['action'=>'catalog.logo.withdraw','target_id'=>$second->id]);
        } finally {
            $disk->deleteDirectory('catalog-logos');
        }
    }

    public function test_private_inventory_import_is_idempotent_and_preserves_a_rejection(): void
    {
        Storage::fake('local');
        $operator = $this->user('administrator');
        $reader = $this->user('user');
        $this->artisan('zanev:catalog-import', ['--review-as' => $reader->id])->assertFailed();
        $this->artisan('zanev:catalog-import', ['--review-as' => $operator->id])
            ->expectsOutput('Added private mark versions: 150.')->assertSuccessful();
        $service = CatalogService::where('slug', 'chatgpt')->sole();
        $version = CatalogLogo::where('catalog_service_id', $service->id)->sole();
        $this->get(route('catalog.logo', $service))->assertNotFound();
        $this->loginAs($operator)->get('/admin/catalog?pending=1')->assertOk();
        $this->post(route('admin.services.logos.reject', [$service, $version]), [
            'sha256' => $version->sha256, 'reference' => 'Fixture review rejected',
        ])->assertSessionHasNoErrors();
        $this->artisan('zanev:catalog-import', ['--review-as' => $operator->id])
            ->expectsOutput('Added private mark versions: 0.')->assertSuccessful();
        $this->assertSame('rejected', $version->fresh()->status);
        $this->assertDatabaseCount('catalog_logos', 150);
        $this->assertDatabaseCount('catalog_services', 150);
        $this->assertDatabaseCount('catalog_categories', 9);
        $this->assertCount(150, Storage::disk('local')->files('catalog-logos/quarantine'));
    }

    private function upload(string $bytes): array
    {
        return ['logo'=>UploadedFile::fake()->createWithContent('fixture.png',$bytes),
            'source'=>'https://example.test/approval-fixture','terms'=>'Synthetic fixture only','attribution'=>'Synthetic'];
    }

    private function approval(string $sha): array
    {
        return ['sha256'=>$sha,'reference'=>'Synthetic QA authorization','confirmed'=>'1'];
    }

    private function png(int $color): string
    {
        $chunk = fn (string $name,string $bytes): string => pack('N',strlen($bytes)).$name.$bytes.hash('crc32b',$name.$bytes,true);
        $raw = str_repeat("\0".str_repeat(chr($color)."\x99\x88",16),16);

        return "\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',16,16,8,2,0,0,0)).
            $chunk('IDAT',gzcompress($raw)).$chunk('IEND','');
    }

    private function user(string $rank): User
    {
        $user=User::factory()->create();
        $user->forceFill(['status'=>'active','rank'=>$rank])->save();

        return $user;
    }

    private function loginAs(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth_version'=>0]);
    }
}
