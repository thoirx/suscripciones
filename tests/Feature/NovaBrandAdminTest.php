<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\CatalogService;
use App\Models\User;
use App\Services\CatalogLogos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NovaBrandAdminTest extends TestCase
{
    use RefreshDatabase;

    /** La cuadrícula y la cola conservan filtros y exigen Gestión de catálogo. */
    public function test_brand_grid_and_exact_private_review_use_the_catalog_permission(): void
    {
        Storage::fake('local');
        $category = CatalogCategory::create(['slug'=>'test-brand','name_es'=>'Marca','name_en'=>'Brand','active'=>true,'sort_order'=>1]);
        for ($i = 1; $i <= 11; $i++) {
            CatalogService::create(['slug'=>'fixture-'.$i,'name'=>sprintf('Fixture %02d', $i),'active'=>true,'catalog_category_id'=>$category->id]);
        }
        $operator = User::factory()->create(['rank'=>'administrator','status'=>'active']);
        $service = CatalogService::where('slug','fixture-1')->sole();
        $chunk = static fn (string $name, string $bytes): string => pack('N', strlen($bytes)).$name.$bytes.hash('crc32b',$name.$bytes,true);
        $bytes = "\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',16,16,8,2,0,0,0))
            .$chunk('IDAT',gzcompress(str_repeat("\0".str_repeat("\x11\x99\x88",16),16))).$chunk('IEND','');
        app(CatalogLogos::class)->submit($service,$operator,[
            'source'=>'https://example.test/qa','terms'=>'Copia sintética QA','attribution'=>'Marca sintética',
        ],$bytes);
        $version = $service->logoVersions()->sole();
        $choice = "$service->id:$version->id:$version->sha256:pending";
        $review = '/admin/catalog?review=1&q=Fixture&visibility=hidden';
        $preview = "/admin/catalog/services/$service->id/logos/$version->id";

        $member = User::factory()->create(['rank'=>'user','status'=>'active']);
        $this->actingAs($member)->withSession(['auth_version'=>0])->get($review)->assertForbidden();
        $this->get($preview)->assertForbidden();
        $this->actingAs($operator)->withSession(['auth_version'=>0])->get($review)->assertOk()
            ->assertSee($choice)->assertSee('adm-brand-batch')->assertSee('Fixture 10')->assertDontSee('Fixture 11');
        $this->get($review.'&page=2')->assertOk()->assertSee('Fixture 11');
        $this->get($preview)->assertOk()->assertHeader('Content-Type','image/png')->assertContent($bytes);
        $this->get('/admin/catalog/services/'.$service->id)->assertOk()->assertSee($version->sha256)->assertSee('Marca sintética');
        $this->get('/catalog/images/'.$service->id)->assertNotFound();
    }

    /** Dos operadores guardan cambios independientes a partir de la ficha abierta antes de la edición completa. */
    public function test_changing_only_category_keeps_the_current_name_and_availability(): void
    {
        [$source, $destination] = $this->categoriesForQuickEdit();
        $service = CatalogService::create([
            'slug'=>'qa-category', 'name'=>'QA inicial', 'active'=>true, 'catalog_category_id'=>$source->id,
        ]);
        $path = '/admin/catalog/services/'.$service->id;
        $first = User::factory()->create(['rank'=>'administrator','status'=>'active']);
        $second = User::factory()->create(['rank'=>'administrator','status'=>'active']);

        $this->actingAs($first)->withSession(['auth_version'=>0])->get('/admin/catalog?q=qa-category')
            ->assertOk()->assertSee($path.'/category')->assertDontSee('name="name" value="QA inicial"',false);
        $this->actingAs($second)->withSession(['auth_version'=>0])->patch($path, [
            'slug'=>$service->slug, 'name'=>'QA vigente', 'active'=>'0', 'catalog_category_id'=>$source->id,
        ])->assertRedirect($path)->assertSessionHasNoErrors();

        $this->actingAs($first)->withSession(['auth_version'=>0])->patch($path.'/category', [
            'catalog_category_id'=>$destination->id,
        ])->assertRedirect($path)->assertSessionHas('status', __('catalog.saved'));

        $this->assertDatabaseHas('catalog_services', [
            'id'=>$service->id, 'slug'=>'qa-category','name'=>'QA vigente','active'=>false,'catalog_category_id'=>$destination->id,
        ]);
        $events = DB::table('audit_logs')->where('target_type','catalog_service')->where('target_id',$service->id)
            ->where('action','catalog.service.save')->orderBy('id')->get();
        $this->assertCount(2, $events);
        $this->assertSame([$second->id,$first->id], $events->map(fn (object $event): int => (int) $event->actor_id)->all());
        $this->assertSame([
            'slug'=>'qa-category','active'=>false, 'previous_catalog_category_id'=>$source->id,
            'catalog_category_id'=>$destination->id,
        ],json_decode($events[1]->changes, true, flags: JSON_THROW_ON_ERROR));
    }

    /** Las categorías inexistentes y las cuentas sin el permiso dejan la fila y el historial intactos. */
    public function test_category_validation_and_permission_preserve_the_service(): void
    {
        [$source, $destination] = $this->categoriesForQuickEdit();
        $service = CatalogService::create([
            'slug'=>'qa-service','name'=>'QA estable','active'=>false,'catalog_category_id'=>$source->id,
        ]);
        $full = '/admin/catalog/services/'.$service->id;
        $path = $full.'/category';
        $original = $service->fresh()->getAttributes();
        $operator = User::factory()->create(['rank'=>'administrator','status'=>'active']);

        $this->actingAs($operator)->withSession(['auth_version'=>0])
            ->patch($path, ['catalog_category_id'=>PHP_INT_MAX])
            ->assertRedirect($full)->assertSessionHasErrors('catalog_category_id')
            ->assertSessionHas('feedback_target', ['path'=>$full, 'method'=>'PATCH'])
            ->assertSessionMissing('_old_input');
        $this->patchJson($path.'?catalog_category_id='.$destination->id)->assertUnprocessable()
            ->assertJsonValidationErrors(['catalog_category_id']);

        $member = User::factory()->create(['rank'=>'user','status'=>'active']);
        $this->actingAs($member)->withSession(['auth_version'=>0])
            ->patch($path, ['catalog_category_id'=>$destination->id])->assertForbidden();

        $this->assertSame($original,$service->fresh()->getAttributes());
        $this->assertDatabaseMissing('audit_logs',[
            'target_type'=>'catalog_service','target_id'=>$service->id,'action'=>'catalog.service.save',
        ]);
    }

    /** Dos categorías propias del ensayo eliminan cualquier dependencia del orden del catálogo instalado. */
    private function categoriesForQuickEdit(): array
    {
        return [
            CatalogCategory::create(['slug'=>'qa-source','name_es'=>'Origen QA','name_en'=>'QA source','active'=>true,'sort_order'=>20]),
            CatalogCategory::create(['slug'=>'qa-target','name_es'=>'Destino QA','name_en'=>'QA target','active'=>true,'sort_order'=>21]),
        ];
    }
}
