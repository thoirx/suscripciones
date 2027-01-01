<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use App\Support\MoneyAmount;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Coteja filas, categorías, meses y archivo con dos titulares y monedas independientes. */
class NovaDashboardSeriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_four_categories_reconcile_to_the_total_and_the_csv_matches_both_charts(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-01-30 12:00:00', 'Europe/Madrid'));
        $a = User::factory()->create(['status'=>'active','locale'=>'es','timezone'=>'Europe/Madrid']);
        $b = User::factory()->create(['status'=>'active','locale'=>'en','timezone'=>'Europe/Madrid']);
        $annual = null;
        foreach ([
            ['Semana',137,'week',1,'2028-01-30'],
            ['Mes; detalle',2345,'month',1,'2028-01-31'],
            ['Trimestre',3456,'month',3,'2028-02-05'],
            ['Anual',7891,'year',1,'2028-02-06'],
        ] as [$name,$amount,$unit,$interval,$anchor]) {
            $category = ExpenseCategory::create(['user_id'=>$a->id,'name'=>$name]);
            $item = $this->subscription($a,$category,$name === 'Semana' ? '=1+1; "prueba"' : 'A '.$name,$amount,'EUR',$unit,$interval,$anchor);
            if ($unit === 'year') $annual = $item;
        }
        $zero = ExpenseCategory::create(['user_id'=>$a->id,'name'=>'Fuera de horizonte']);
        $this->subscription($a,$zero,'A JPY futuro',249,'JPY','year',1,'2030-01-30');
        $foreign = ExpenseCategory::create(['user_id'=>$b->id,'name'=>'Semana']);
        $this->subscription($b,$foreign,'B privado',4107,'EUR','month',1,'2028-01-30');

        $this->get(route('dashboard.export'))->assertRedirect(route('login'));
        $pending = User::factory()->create(['status'=>'pending_approval']);
        $this->actingAs($pending)->withSession(['auth_version'=>0])->get(route('dashboard.export'))->assertRedirect(route('account.status'));
        $this->actingAs($a)->withSession(['auth_version'=>0]);
        $this->getJson(route('dashboard.export',['horizon'=>4]))->assertUnprocessable();
        $this->getJson(route('dashboard.export',['currency'=>'XXX']))->assertUnprocessable();

        foreach ([3=>19615,6=>31887,12=>56568] as $span=>$total) {
            $query = ['currency'=>'EUR','horizon'=>$span];
            $line = $this->get(route('dashboard',$query+['chart'=>'line']))->assertOk()->assertDontSee('B privado');
            $bar = $this->get(route('dashboard',$query+['chart'=>'bars']))->assertOk()->assertDontSee('B privado');
            $group = $line->viewData('groups')['EUR'];
            $this->assertSame($group['forecast'], $bar->viewData('groups')['EUR']['forecast']);
            $this->assertCount($span, $group['forecast']);
            $this->assertSame($total, $group['forecast_total']);
            $this->assertSame(4748, $group['month']);
            $this->assertSame([594,2345,1152,657], array_column($group['categories'],'amount'));
            $this->assertSame(4748, array_sum(array_column($group['categories'],'amount')));
            foreach ($group['categories'] as $row) {
                $this->assertSame($row['amount'],array_sum(array_column($row['entries'],'amount')));
            }
            $csv = $this->get(route('dashboard.export',$query))->assertOk()->assertHeader('Content-Type','text/csv; charset=UTF-8')
                ->assertHeader('Cache-Control','no-store, private')->streamedContent();
            $this->assertSame("\xEF\xBB\xBF",substr($csv,0,3));
            $rows = $this->csvRows($csv);
            $this->assertSame(['Fecha','Servicio','Categoría','Importe','Moneda'],array_shift($rows));
            $this->assertSame("'=1+1; \"prueba\"", $rows[0][1]);
            $expected = collect($group['breakdown'])->flatten(1)->map(fn ($row) => $row['date']->toDateString().':'.$row['item']->amount_minor);
            $this->assertSame($expected->all(), array_map(fn ($row) => $row[0].':'.MoneyAmount::fromInput($row[3],$row[4]),$rows));
            $this->assertSame(['EUR'],array_values(array_unique(array_column($rows,4))));
            $this->assertSame($total,array_sum(array_map(fn ($row) => MoneyAmount::fromInput($row[3],$row[4]),$rows)));
        }

        $jpy = ['currency'=>'JPY','horizon'=>12];
        $empty = $this->get(route('dashboard',$jpy))->assertOk()->assertSee('No hay renovaciones en este mes.');
        $this->assertSame(array_fill(0,12,0),array_values($empty->viewData('groups')['JPY']['forecast']));
        $this->assertCount(1,$this->csvRows($this->get(route('dashboard.export',$jpy))->assertOk()->streamedContent()));
        $this->assertSame(7891,$annual->fresh()->amount_minor);
        $this->actingAs($b)->withSession(['auth_version'=>0]);
        $rows = $this->csvRows($this->get(route('dashboard.export',['currency'=>'EUR','horizon'=>3]))->assertOk()->streamedContent());
        $this->assertSame(['Date','Service','Category','Amount','Currency'],array_shift($rows));
        $this->assertSame(['B privado','B privado','B privado'],array_column($rows,1));
        $this->get(route('subscriptions.show',$annual))->assertForbidden();
        $this->assertDatabaseCount('subscriptions',6);
        $this->assertDatabaseCount('subscription_history',0);
    }

    private function subscription(User $owner, ExpenseCategory $category, string $name, int $minor, string $currency,
        string $unit, int $interval, string $anchor): Subscription
    {
        $item = new Subscription(['name'=>$name,'amount_minor'=>$minor,'currency'=>$currency,
            'expense_category_id'=>$category->id,'start_date'=>'2028-01-01','anchor_date'=>$anchor,
            'frequency_unit'=>$unit,'frequency_interval'=>$interval,'status'=>'active','auto_renew'=>true]);
        $item->user_id = $owner->id;
        $item->save();

        return $item;
    }

    private function csvRows(string $bytes): array
    {
        $stream = fopen('php://temp','w+b');
        fwrite($stream, substr($bytes,3));
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream,0,';','"','')) !== false) {
            $rows[] = $row;
        }
        fclose($stream);

        return $rows;
    }
}
