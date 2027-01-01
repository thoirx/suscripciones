<?php

namespace Tests\Feature;

use App\Models\CatalogCategory;
use App\Models\CatalogService;
use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use App\Support\MoneyAmount;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Contrasta el mapa y la hipótesis anual con una suma independiente y los eventos reales. */
class NovaAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_map_scenario_and_csv_share_the_owners_amounts_without_writing(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-01-30 12:00 Europe/Madrid'));
        $a = $this->owner('es');
        $b = $this->owner('en');
        $category = CatalogCategory::create(['slug'=>'qa-mapa','name_es'=>'Mapa QA','name_en'=>'QA map','active'=>true,'sort_order'=>0]);
        $service = CatalogService::create(['catalog_category_id'=>$category->id,'slug'=>'qa-video','name'=>'Vídeo QA','active'=>true]);

        $weekly = $this->subscription($a, '=1+1; "semana"', 137, 'EUR', 'week', 1, '2028-01-30', $service);
        $monthly = $this->subscription($a, 'A mensual', 2345, 'EUR', 'month', 1, '2028-01-31', $service);
        $this->subscription($a, 'A trimestral', 3456, 'EUR', 'month', 3, '2028-02-05');
        $this->subscription($a, 'A anual', 7891, 'EUR', 'year', 1, '2028-02-06');
        $this->subscription($a, 'A GBP', 1000, 'GBP', 'month', 1, '2028-01-30');
        $foreign = $this->subscription($b, 'B privado', 1207, 'EUR', 'month', 1, '2028-01-30', $service);
        DB::table('budgets')->insert(['user_id'=>$a->id, 'period'=>'2028-01-01', 'currency'=>'EUR', 'amount_minor'=>5000]);
        $before = $this->state();

        $this->actingAs($a)->withSession(['auth_version'=>0]);
        $params = ['currency'=>'EUR', 'horizon'=>6, 'chart'=>'bars', 'saving'=>25];
        $analytics = $this->get(route('analytics', $params))->assertOk()->assertSee('Mapa de gastos')->assertDontSee('B privado');
        $annual = 137 * 52 + 2345 * 12 + 3456 * 4 + 7891;
        $this->assertSame(56979, $annual);
        $this->assertSame($annual, $analytics->viewData('metrics')['year']);
        $this->assertSame(14245, $analytics->viewData('scenarios')[25]['minor']);
        $this->assertSeeSavings($analytics->getContent(),14245);
        $this->assertSame(0, $analytics->viewData('scenarios')[0]['minor']);
        $this->assertSame($annual, $analytics->viewData('scenarios')[100]['minor']);
        $this->assertSame(4748, $analytics->viewData('budget')['spent']);
        $this->assertSame(5000, $analytics->viewData('budget')['limit']);

        $map = $analytics->viewData('spendingMap')['items'];
        $this->assertSame([2939, 1152, 657], array_column($map,'amount'));
        $this->assertSame('catalog-'.$service->id, $map[0]['key']);
        $this->assertSame([$weekly->id,$monthly->id], collect($map[0]['entries'])->pluck('item.id')->all());
        $this->assertGreaterThan($map[1]['width'], $map[0]['width']);
        $this->assertGreaterThan($map[2]['width'], $map[1]['width']);
        $analytics->assertSee(route('subscriptions.show', $weekly),false)->assertSee(route('subscriptions.show', $monthly),false);
        $this->get(route('subscriptions.show', $foreign))->assertForbidden();

        $export = route('dashboard.export',['currency'=>'EUR','horizon'=>6]);
        $analytics->assertSee(e($export),false);
        $csv = $this->get($export)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->streamedContent();
        $rows = $this->csvRows($csv);
        $this->assertSame(['Fecha','Servicio','Categoría','Importe','Moneda'],array_shift($rows));
        $this->assertSame(['EUR'],array_values(array_unique(array_column($rows,4))));
        $this->assertContains("'=1+1; \"semana\"",array_column($rows,1));
        $this->assertSame(31887, array_sum(array_map(fn ($row) => MoneyAmount::fromInput($row[3],$row[4]),$rows)));
        $dashboard = $this->get(route('dashboard',$params))->assertOk()->viewData('groups')['EUR'];
        $this->assertSame($dashboard['forecast'],$analytics->viewData('metrics')['forecast']);

        $this->actingAs($b)->withSession(['auth_version'=>0]);
        $other=$this->get(route('analytics',['currency'=>'EUR','saving'=>0]))->assertOk()->assertSee('Spending map')->assertDontSee('A mensual');
        $this->assertSame([1207],array_column($other->viewData('spendingMap')['items'],'amount'));
        $this->assertSeeSavings($other->getContent(),0);
        $this->assertSame($before, $this->state());
    }

    public function test_range_validation_empty_state_and_permissions_on_normal_routes(): void
    {
        $this->get(route('analytics'))->assertRedirect(route('login'));
        $this->get(route('dashboard.export'))->assertRedirect(route('login'));
        $pending=User::factory()->create(['status'=>'pending_approval']);
        $this->actingAs($pending)->withSession(['auth_version'=>0]);
        $this->get(route('analytics'))->assertRedirect(route('account.status'));
        $this->get(route('dashboard.export'))->assertRedirect(route('account.status'));

        $this->actingAs($this->owner('en'))->withSession(['auth_version'=>0]);
        foreach ([['saving'=>-5], ['saving'=>12], ['saving'=>105], ['saving'=>11.5], ['currency'=>'XXX'], ['horizon'=>4], ['chart'=>'mix']] as $query) {
            $this->getJson(route('analytics',$query))->assertUnprocessable();
        }
        $empty=$this->get(route('analytics',['currency'=>'JPY','horizon'=>12,'saving'=>100]))->assertOk();
        $this->assertSame([], $empty->viewData('spendingMap')['items']);
        $this->assertSame(array_fill(0,12,0),array_values($empty->viewData('metrics')['forecast']));
        $this->assertSeeSavings($empty->getContent(),0);
        $this->assertCount(1,$this->csvRows($this->get(route('dashboard.export',['currency'=>'JPY','horizon'=>12]))
            ->assertOk()->streamedContent()));
        $this->assertDatabaseCount('subscriptions',0);
        $this->assertDatabaseCount('budgets',0);
    }

    private function assertSeeSavings(string $html, int $minor): void
    {
        $this->assertMatchesRegularExpression('/<output\b[^>]*id="h-save"[^>]*data-minor-value="'.$minor.'"/s',$html);
    }

    private function owner(string $locale): User
    {
        return User::factory()->create(['status'=>'active','locale'=>$locale,'timezone'=>'Europe/Madrid','currency'=>'EUR']);
    }

    private function subscription(User $owner, string $name, int $amount, string $currency, string $unit, int $interval,
        string $anchor, ?CatalogService $service = null): Subscription
    {
        $category=ExpenseCategory::create(['user_id'=>$owner->id,'name'=>$name]);
        $item=new Subscription(['expense_category_id'=>$category->id,'catalog_service_id'=>$service?->id,
            'name'=>$name,'amount_minor'=>$amount,'currency'=>$currency,'start_date'=>'2028-01-01','anchor_date'=>$anchor,
            'frequency_unit'=>$unit,'frequency_interval'=>$interval,'status'=>'active','auto_renew'=>true]);
        $item->user_id=$owner->id;
        $item->save();

        return $item;
    }

    /** El estado de dominio incluye los importes, el historial y los límites preexistentes. */
    private function state(): array
    {
        return array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->map(fn ($row)=>(array) $row)->all(),
            ['subscriptions','subscription_history','budgets']);
    }

    private function csvRows(string $bytes): array
    {
        $stream=fopen('php://temp','w+b');
        fwrite($stream, substr($bytes,3));
        rewind($stream);
        $rows=[];
        while (($row=fgetcsv($stream,0,';','"',''))!==false) {
            $rows[]=$row;
        }
        fclose($stream);

        return $rows;
    }
}
