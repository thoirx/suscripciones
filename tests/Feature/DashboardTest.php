<?php

/* Nota de aprendizaje. Comprueba las series del Resumen y las fechas que muestra la lista privada. */

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use App\Services\SubscriptionOverview;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_totals_forecasts_and_filters_are_private_and_recompute_after_updates(): void
    {
        $this->travelTo(CarbonImmutable::parse('2030-01-01 01:00:00','Europe/Madrid'));
        $a=$this->account('es');
        $b=$this->account('en');
        $month=$this->subscription($a,'A-only monthly',1200,'EUR','month','2030-01-01');
        $annual=$this->subscription($a,'A-only annual',12000,'EUR','year','2030-01-01');
        $this->subscription($a,'Dollar only',200,'USD','month','2030-01-30');
        $this->subscription($a,'Outside 30 days',100,'GBP','month','2030-01-31');
        $this->subscription($b,'B-only secret',3799,'EUR','month','2030-01-01');

        $this->actingAs($a)->withSession(['auth_version'=>0])->get('/dashboard')->assertOk()
            ->assertSee('22,00 €')->assertSee('264,00 €')->assertSee('132,00 €')
            ->assertSee('2,00 US$')->assertSee('A-only monthly')->assertDontSee('B-only secret');
        $response=$this->get('/dashboard?currency=GBP&horizon=12')->assertOk()
            ->assertSee('0,00 £')->assertSee('12 meses')->assertDontSee('Dollar only');
        $this->assertSame(0,$response->viewData('groups')['GBP']['total30']);
        $this->assertSame(200,$this->get('/dashboard?currency=USD')->viewData('groups')['USD']['total30']);

        $updated = ['name'=>$month->name,'expense_category_id'=>$month->expense_category_id,'amount'=>'24','currency'=>'EUR',
            'start_date'=>'2029-12-01','anchor_date'=>'2030-01-01','frequency_interval'=>1,'frequency_unit'=>'month','auto_renew'=>'1'];
        $this->put('/subscriptions/'.$month->id,$updated)->assertSessionHasNoErrors();
        $this->get('/dashboard?currency=EUR')->assertSee('34,00 €');
        $this->patch('/subscriptions/'.$annual->id.'/state',['action'=>'cancel'])->assertSessionHasNoErrors();
        $metrics=$this->get('/dashboard?currency=EUR')->viewData('groups')['EUR'];
        $this->assertSame(2400,$metrics['month']);
        $this->assertSame(2400,$metrics['total30']);

        $this->actingAs($b)->withSession(['auth_version'=>0])->get('/dashboard')->assertOk()
            ->assertSee('€37.99')->assertSee('B-only secret')->assertDontSee('A-only monthly');
        $this->get('/subscriptions/'.$month->id)->assertForbidden();
        $blank=$this->account('en');
        $this->actingAs($blank)->withSession(['auth_version'=>0])->get('/dashboard')->assertOk()->assertSee('There are no subscriptions to show.');
    }

    public function test_thirty_day_total_reaches_march_when_the_list_forecast_ends_in_february(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-31 12:00', 'Europe/Madrid'));
        $owner = $this->account('es');
        $this->actingAs($owner)->withSession(['auth_version' => 0]);

        $fields = [
            'expense_category_id' => ExpenseCategory::value('id'), 'amount' => '23', 'currency' => 'EUR',
            'start_date' => '2027-01-01', 'frequency_interval' => 1, 'frequency_unit' => 'month',
            'auto_renew' => 1, 'first_payment_made' => 0,
        ];
        foreach ([
            ['Último día', '2027-03-01', 'EUR'], ['Fuera del período', '2027-03-02', 'EUR'],
            ['Otra divisa', '2027-03-01', 'USD'],
        ] as [$name,$anchor,$currency]) {
            $this->post('/subscriptions', array_replace($fields, [
                'name' => $name, 'anchor_date' => $anchor, 'currency' => $currency,
            ]))->assertSessionHasNoErrors();
        }
        $this->actingAs($this->account('es'))->withSession(['auth_version' => 0])
            ->post('/subscriptions', array_replace($fields, ['name' => 'Contrato ajeno', 'anchor_date' => '2027-03-01']))
            ->assertSessionHasNoErrors();
        $this->actingAs($owner)->withSession(['auth_version' => 0]);

        $dashboard = $this->get('/dashboard?horizon=3')->assertOk()->assertDontSee('Contrato ajeno');
        $list = $this->get('/subscriptions')->assertOk()->assertDontSee('Contrato ajeno');
        $dashboardGroups = $dashboard->viewData('groups');
        // El cálculo de dos meses se prueba en su servicio. La lista conserva las fechas de sus filas.
        $shortGroups = app(SubscriptionOverview::class)->forUser($owner, CarbonImmutable::now('Europe/Madrid')->startOfDay(), 2, null)['groups'];
        $this->assertSame(2300, $dashboardGroups['EUR']['total30']);
        $this->assertSame(2300, $shortGroups['EUR']['total30']);
        $this->assertSame(2300, $dashboardGroups['USD']['total30']);
        $this->assertSame(2300, $shortGroups['USD']['total30']);
        $this->assertSame(['2027-01' => 0, '2027-02' => 0], $shortGroups['EUR']['forecast']);
        $this->assertSame(['2027-03-01','2027-03-01','2027-03-02'], $list->viewData('renewalDates')
            ->map(fn (CarbonImmutable $date) => $date->toDateString())->sort()->values()->all());
        $this->assertSame(['2027-01' => 0, '2027-02' => 0, '2027-03' => 4600], $dashboardGroups['EUR']['forecast']);
        $this->assertSame(['Último día', 'Otra divisa'], array_map(fn (array $row) => $row['item']->name, $dashboard->viewData('upcoming')));
    }

    public function test_dashboard_table_uses_the_same_renewal_and_states_as_detail_in_both_languages(): void
    {
        $this->travelTo(CarbonImmutable::parse('2030-01-31 12:00', 'Europe/Madrid'));
        $owner = $this->account('es');
        $effective = $this->subscription($owner, 'Actual', 2300, 'EUR', 'month', '2030-02-04');
        $without = $this->subscription($owner, 'Sin cargo', 2300, 'EUR', 'month', '2030-02-04');
        $without->update(['auto_renew' => false]);
        $paused = $this->subscription($owner, 'En pausa', 2300, 'EUR', 'month', '2030-02-04');
        $paused->update(['status' => 'paused', 'state_date' => '2030-01-31']);
        $this->actingAs($owner)->withSession(['auth_version' => 0]);

        foreach ([
            'es' => ['Servicio', 'Importe', 'Renovación', 'Estado', '4 de febrero de 2030',
                'La renovación automática está desactivada.', 'La suscripción está pausada.'],
            'en' => ['Service', 'Amount', 'Renewal', 'Status', 'February 4, 2030',
                'Auto-renewal is disabled.', 'The subscription is paused.'],
        ] as $locale => [$service,$amount,$renewal,$status,$date,$disabled,$pause]) {
            $this->post('/locale', ['locale' => $locale])->assertRedirect();
            $response = $this->get('/dashboard')->assertOk()->assertSeeInOrder(array_map(
                fn (string $heading) => '<th scope="col">'.$heading.'</th>',
                [$service,$amount,$renewal,$status],
            ), false)->assertSee('datetime="2030-02-04">'.$date.'</time>', false)
                ->assertSee($disabled)->assertSee($pause);
            $this->get(route('subscriptions.show', $effective))->assertOk()->assertSee($date);
            $this->assertSame([
                $effective->id => '2030-02-04', $without->id => null, $paused->id => null,
            ], $response->viewData('renewalDates')->map(fn ($next) => $next?->toDateString())->sortKeys()->all());
        }
    }

    public function test_monthly_dialog_totals_and_filtered_export_use_the_same_owner_and_order(): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse('2030-01-02 12:00:00'));
        $owner = $this->account('es');
        $this->subscription($this->account('en'), 'Fixture secret', 1111, 'EUR', 'month','2030-02-04');
        $this->subscription($owner, 'Fixture dollar', 2222, 'USD', 'month','2030-02-04');
        for ($i=1; $i<=27; $i++) {
            $this->subscription($owner, sprintf('Fixture %02d',$i), 100+$i, 'EUR','month',sprintf('2030-02-%02d',29-$i));
        }
        $this->actingAs($owner)->withSession(['auth_version'=>0]);
        foreach (['line','bars'] as $mode) {
            $page = $this->get('/dashboard?currency=EUR&chart='.$mode)->assertOk()
                ->assertDontSee('Fixture secret')->assertDontSee('Fixture dollar')
                ->assertSee('id="month-EUR-2030-01"',false)->assertSee('data-value="0"',false);
            $group = $page->viewData('groups')['EUR'];
            foreach ($group['forecast'] as $month=>$total) {
                $this->assertSame($total, collect($group['breakdown'][$month])->sum('item.amount_minor'));
            }
        }
        foreach (['name','renewal','category','status','amount'] as $sort) {
            foreach (['asc','desc'] as $dir) {
                $args = compact('dir','sort') + ['q'=>'Fixture','currency'=>'EUR','status'=>'active'];
                $rows = collect();
                // Recorre todas las páginas del listado aunque cambie la capacidad de cada una.
                $url = route('subscriptions.index', $args);
                do {
                    $list = $this->get($url)->assertOk()
                        ->assertSee('aria-sort="'.$dir.'ending"',false);
                    $items = $list->viewData('items');
                    $rows = $rows->concat($items->pluck('name'));
                    $url = $items->nextPageUrl();
                } while ($url !== null);
                $csv = $this->get(route('subscriptions.export',$args))->assertOk()->streamedContent();
                $this->assertCount(27,$rows->unique());
                $this->assertSame($rows->all(), collect(explode("\n",trim($csv)))->skip(1)->map(fn($line)=>str_getcsv($line,',','"','')[0])->values()->all());
                if (in_array($sort,['name','amount','renewal'])) {
                    $this->assertSame(($dir==='asc') !== ($sort==='renewal') ? 'Fixture 01' : 'Fixture 27',$rows->first());
                }
            }
        }
    }

    private function account(string $locale): User
    {
        $account=User::factory()->create();
        $account->forceFill(['status'=>'active','locale'=>$locale])->save();

        return $account;
    }

    private function subscription(User $account, string $name, int $amount, string $currency, string $unit, string $anchor): Subscription
    {
        $item=new Subscription([
            'expense_category_id'=>ExpenseCategory::query()->value('id'),'name'=>$name,
            'amount_minor'=>$amount,'currency'=>$currency,'start_date'=>'2029-12-01','anchor_date'=>$anchor,
            'frequency_interval'=>1,'frequency_unit'=>$unit,'auto_renew'=>true,'status'=>'active',
        ]);
        $item->user_id=$account->id;
        $item->save();

        return $item;
    }
}
