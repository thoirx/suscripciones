<?php

/* Nota de aprendizaje. Compara los filtros y el orden del catálogo, el listado y el CSV por titular. */

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\CatalogService;
use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Comprueba los lotes de catálogo y la misma selección privada en tabla, tarjetas y CSV. */
class NovaListingTest extends TestCase
{
    use RefreshDatabase;

    public function test_browse_keeps_three_hundred_services_behind_stable_batches_and_owner_filters(): void
    {
        $category = CatalogCategory::create(['slug'=>'fixture','name_es'=>'Prueba','name_en'=>'Fixture','sort_order'=>1,'active'=>true]);
        $featured = CatalogService::create(['slug'=>'netflix','name'=>'Netflix','catalog_category_id'=>$category->id]);
        $rows = array_map(fn (int $number) => ['slug'=>'fixture-'.$number,'name'=>'Fixture '.$number,
            'catalog_category_id'=>$category->id], range(1,299));
        CatalogService::insert($rows);
        $featured->forceFill(['aliases'=>['Alias específico']])->save();
        $owner = User::factory()->create(['status'=>'active']);
        $other = User::factory()->create(['status'=>'active']);
        $private = ExpenseCategory::create(['user_id'=>$owner->id,'name'=>'Privada']);
        $this->subscription($owner, $private, ['catalog_service_id'=>$featured->id]);

        $this->get('/catalog')->assertRedirect('/login');
        $this->actingAs($owner)->withSession(['auth_version'=>0]);
        $seen = [];
        foreach (range(1,10) as $page) {
            $html = $this->get('/catalog?page='.$page)->assertOk()->getContent();
            preg_match_all('/data-service-slug="([^"]+)"/', $html, $matches);
            $this->assertCount($page * 30, $matches[1]);
            $this->assertSame($seen, array_slice($matches[1], 0, count($seen)));
            $this->assertCount($page * 30, array_unique($matches[1]));
            $seen = $matches[1];
        }
        $this->assertSame('netflix', $seen[0]);
        $this->get('/catalog?order=az')->assertOk()->assertDontSee('data-service-slug="netflix"', false);
        $this->get('/catalog?category=fixture&q=alias+especifico')->assertOk()->assertSee('data-service-slug="netflix"', false);
        $this->get('/catalog?category=fixture&q=alias+especifico&fresh=1')->assertOk()->assertDontSee('data-service-slug="netflix"', false);
        $this->actingAs($other)->get('/catalog?q=alias+especifico&fresh=1')->assertOk()->assertSee('data-service-slug="netflix"', false);
        $this->assertDatabaseCount('subscriptions', 1);
    }

    public function test_cards_and_table_share_pages_and_export_keeps_every_matching_row(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-31T12:00:00Z'));
        $owner = User::factory()->create(['status'=>'active']);
        $other = User::factory()->create(['status'=>'active']);
        $private = ExpenseCategory::create(['user_id'=>$owner->id,'name'=>'Música']);
        $foreign = ExpenseCategory::create(['user_id'=>$other->id,'name'=>'Música']);
        $ids = [];
        for ($number=1; $number<=10; $number++) {
            $ids[] = $this->subscription($owner, $private, ['name'=>'Plan '.$number,'amount_minor'=>100*$number])->id;
        }
        $this->subscription($owner, $private, ['name'=>'Otra moneda', 'currency'=>'USD']);
        $this->subscription($owner, $private, ['name'=>'Otra frecuencia', 'frequency_unit'=>'week']);
        $this->subscription($other, $foreign, ['name'=>'Titular ajeno']);
        $this->actingAs($owner)->withSession(['auth_version'=>0]);
        $this->withoutExceptionHandling();
        $query = ['q'=>'musica','status'=>'active','currency'=>'EUR','category'=>$private->id,'cycle'=>'monthly','month'=>'2027-03','sort'=>'amount','dir'=>'desc'];
        foreach (['list','grid'] as $view) {
            foreach ([1,2] as $page) {
                $response = $this->get(route('subscriptions.index', $query + compact('page','view')))->assertOk();
                preg_match_all('/data-subscription="(\d+)"/', $response->getContent(), $found);
                $expected = array_slice(array_reverse($ids),($page-1)*8,8);
                $this->assertSame($expected, array_map('intval',$found[1]));
            }
        }
        $bytes = $this->get(route('subscriptions.export', $query + ['page'=>2,'view'=>'grid']))->assertOk()
            ->assertHeader('Content-Type','text/csv; charset=UTF-8')->streamedContent();
        $lines = array_slice(explode("\n", trim($bytes)),1);
        $rows = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), $lines);
        $this->assertCount(10, $rows);
        $this->assertSame(array_map(fn ($number) => 'Plan '.$number, range(10,1)), array_column($rows,0));
        $this->assertSame(array_fill(0,10,'EUR'), array_column($rows,4));
        $this->assertSame(array_fill(0,10,'2027-03-31'), array_column($rows,5));
    }

    public function test_recent_listing_keeps_id_as_tiebreaker_and_clamps_to_the_last_owned_page(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-31T12:00:00Z'));
        $owner = User::factory()->create(['status'=>'active']);
        $other = User::factory()->create(['status'=>'active']);
        $category = ExpenseCategory::create(['user_id'=>$owner->id,'name'=>'Ensayo privado']);
        $another = ExpenseCategory::create(['user_id'=>$other->id,'name'=>'Otro titular']);
        $ids = [];
        // Todas las filas tienen el mismo instante. Los identificadores deben deshacer el empate.
        foreach (range(1,19) as $number) {
            $ids[] = $this->subscription($owner, $category, ['name'=>'Plan '.$number])->id;
        }
        $this->subscription($other, $another, ['name'=>'Ajena al listado']);
        $this->actingAs($owner)->withSession(['auth_version'=>0]);

        foreach (['desc'=>array_reverse($ids), 'asc'=>$ids] as $direction => $ordered) {
            $first = $this->get(route('subscriptions.index', ['dir'=>$direction]))->assertOk()->viewData('items');
            $last = $this->get(route('subscriptions.index', ['dir'=>$direction,'page'=>1000]))->assertOk()
                ->assertDontSee('Ajena al listado')->viewData('items');
            $this->assertSame(array_slice($ordered,0,8), $first->getCollection()->pluck('id')->all());
            $this->assertSame(array_slice($ordered,16), $last->getCollection()->pluck('id')->all());
            $this->assertSame(19, $last->total());
            $this->assertSame(3, $last->currentPage());
        }
    }

    private function subscription(User $owner, ExpenseCategory $category, array $fields): Subscription
    {
        $item = new Subscription($fields + ['name'=>'Nota de ensayo','amount_minor'=>1000,'currency'=>'EUR',
            'expense_category_id'=>$category->id,'start_date'=>'2027-01-01','anchor_date'=>'2027-01-31',
            'frequency_unit'=>'month','frequency_interval'=>1,'status'=>'active','auto_renew'=>true]);
        $item->user_id = $owner->id;
        $item->save();

        return $item;
    }
}
