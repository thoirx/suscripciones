<?php

namespace Tests\Feature;

use App\Models\CatalogLogo;
use App\Models\CatalogService;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Services\CatalogLogos;
use App\Services\ImportCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class BetaIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_canonical_upgrade_preserves_two_private_owners_and_approved_catalog_version(): void
    {
        $full = json_decode(file_get_contents(database_path('data/catalog.json')), true, flags: JSON_THROW_ON_ERROR);
        $old = ['categories'=>array_slice($full['categories'],0,8),'services'=>array_slice($full['services'],0,100)];
        $import=app(ImportCatalog::class);
        $this->assertSame(['categories'=>8,'services'=>100],$import->run($old));
        $ids=CatalogService::orderBy('id')->pluck('id','slug')->all();
        $operator = $this->user('operator-beta@example.test','administrator');
        $a = $this->user('owner-a-beta@example.test','user');
        $b = $this->user('owner-b-beta@example.test','user');
        $global=CatalogService::firstOrFail();
        $global->update(['name'=>'Edited Global Service']);
        $extra=CatalogService::create(['slug'=>'outside-batch','name'=>'Private QA global entry','catalog_category_id'=>$global->catalog_category_id]);
        $disk=Storage::build(['driver'=>'local','root'=>sys_get_temp_dir().'/beta-integration-'.Str::uuid()]);
        Storage::set('local',$disk);
        try {
            $chunk=fn (string $kind,string $bytes): string=>pack('N',strlen($bytes)).$kind.$bytes.hash('crc32b',$kind.$bytes,true);
            $png="\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',16,16,8,2,0,0,0)).
                $chunk('IDAT',gzcompress(str_repeat("\0".str_repeat("\x1d\x39\x64",16),16))).$chunk('IEND','');
            $logos=app(CatalogLogos::class);
            $logos->submit($global,$operator,['source'=>'https://example.test/qa','terms'=>'Synthetic fixture'],$png);
            $logo=CatalogLogo::where('catalog_service_id',$global->id)->sole();
            $logos->approve($global,$logo,$operator,hash('sha256',$png),'Synthetic test approval');

            foreach ([$a,$b] as $user) {
                $category=ExpenseCategory::create(['user_id'=>$user->id,'name'=>'Private group '.$user->id]);
                $this->actingAs($user)->withSession(['auth_version'=>0])->post('/subscriptions',[
                    'name'=>'Custom private subscription '.$user->id,'amount'=>'18.50','currency'=>'EUR',
                    'expense_category_id'=>$category->id,'start_date'=>'2030-01-01','anchor_date'=>'2030-01-31',
                    'frequency_unit'=>'month','frequency_interval'=>1,'auto_renew'=>'1',
                ])->assertSessionHasNoErrors();
            }

            $snapshot=DB::table('subscriptions')->orderBy('id')->get()->toArray();
            $this->assertSame(['categories'=>1,'services'=>50],$import->run($full));
            $this->assertSame(['categories'=>0,'services'=>0],$import->run($full));
            $this->assertEquals($snapshot,DB::table('subscriptions')->orderBy('id')->get()->toArray());
            $this->assertSame($ids,CatalogService::whereIn('slug',array_keys($ids))->orderBy('id')->pluck('id','slug')->all());
            $this->assertDatabaseHas('catalog_services',['id'=>$global->id,'name'=>'Edited Global Service','logo_sha256'=>hash('sha256',$png)]);
            $this->assertModelExists($extra);
            $this->assertDatabaseCount('catalog_services',151);
            $this->assertDatabaseCount('catalog_categories',9);
            $this->assertSame($png,$this->get(route('catalog.logo',$global))->assertOk()->getContent());
            $this->actingAs($a)->withSession(['auth_version'=>0])->get('/subscriptions')->assertOk()
                ->assertSee('Custom private subscription '.$a->id)->assertDontSee('Custom private subscription '.$b->id);
        } finally {
            $disk->deleteDirectory('catalog-logos');
        }
    }

    private function user(string $email,string $rank): User
    {
        $user=User::factory()->create(['email'=>$email]);
        $user->forceFill(['status'=>'active','rank'=>$rank])->save();

        return $user;
    }
}
