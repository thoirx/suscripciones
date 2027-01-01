<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Contrasta los cuatro ciclos en unidades menores, la semana civil y el alcance del resumen. */
class NovaOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_overview_reconciles_four_cycles_and_preserves_filters_and_zero_periods(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-01-30 12:00:00', 'Europe/Madrid'));
        $a = User::factory()->create(['name'=>'Alicia de Ensayo','status'=>'active','locale'=>'es','timezone'=>'Europe/Madrid']);
        $b = User::factory()->create(['name'=>'Basil Test','status'=>'active','locale'=>'en','timezone'=>'Europe/Madrid']);
        $pending = User::factory()->create(['status'=>'pending_approval','locale'=>'en']);
        $categoryA = ExpenseCategory::create(['user_id'=>$a->id,'name'=>'Servicios']);
        $categoryB = ExpenseCategory::create(['user_id'=>$b->id,'name'=>'Servicios']);
        $this->subscription($a,$categoryA,'A semanal',137,'EUR','week',1,'2028-01-30');
        $this->subscription($a,$categoryA,'A mensual',2345,'EUR','month',1,'2028-01-31');
        $this->subscription($a,$categoryA,'A trimestral',3456,'EUR','month',3,'2028-02-05');
        $this->subscription($a,$categoryA,'A anual día ocho',7891,'EUR','year',1,'2028-02-06');
        $this->subscription($a,$categoryA,'A pausada',9000,'EUR','month',1,'2028-01-30',['status'=>'paused']);
        $this->subscription($a,$categoryA,'A manual',8500,'EUR','month',1,'2028-01-30',['auto_renew'=>false]);
        $this->subscription($a,$categoryA,'A ya terminada',8800,'EUR','month',1,'2028-01-01',['end_date'=>'2028-01-30']);
        $this->subscription($a,$categoryA,'A fuera de horizonte',101,'GBP','year',1,'2029-01-30');
        $this->subscription($a,$categoryA,'A yenes',249,'JPY','month',1,'2028-01-30');
        $own = $this->subscription($b,$categoryB,'B solo',4107,'EUR','month',1,'2028-01-30');

        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->actingAs($pending)->withSession(['auth_version'=>0])->get(route('dashboard'))->assertRedirect(route('account.status'));
        $this->actingAs($a)->withSession(['auth_version'=>0]);
        $expected = [
            3 => [2482,14240,2893],
            6 => [2482,14240,2893,3030,6349,2893],
            12 => [2482,14240,2893,3030,6349,2893,3030,6349,2893,3030,6349,3030],
        ];
        foreach ($expected as $months => $charges) {
            $page = $this->get(route('dashboard',['horizon'=>$months,'currency'=>'EUR','chart'=>'bars']))
                ->assertOk()->assertSee('Hola, Alicia')->assertSee('Próximos 7 días')->assertSee('59,38 €')
                ->assertDontSee('B solo')->assertDontSee('A yenes')->assertSee('data-dashboard-horizon="'.$months.'"',false);
            $groups = $page->viewData('groups');
            $this->assertSame(['EUR'],array_keys($groups));
            $eur = $groups['EUR'];
            // Redondear 593⅔ y 657 7/12 por separado daría un céntimo de más.
            $this->assertSame([4748,56979,5,5938],[$eur['month'],$eur['year'],$eur['active'],$eur['total7']]);
            $this->assertSame(['2028-01-30','2028-01-31','2028-02-05'],array_map(fn ($row)=>$row['date']->toDateString(),$eur['week']));
            $this->assertSame($charges,array_values($eur['forecast']));
            $this->assertSame(array_sum($charges),$eur['forecast_total']);
            foreach ($eur['forecast'] as $month => $total) {
                $this->assertSame($total,collect($eur['breakdown'][$month])->sum('item.amount_minor'));
            }
        }
        $page = $this->get(route('dashboard',['horizon'=>12]))->assertOk()->assertDontSee('B solo');
        $groups = $page->viewData('groups');
        $this->assertSame([8,101,0,0],[$groups['GBP']['month'],$groups['GBP']['year'],$groups['GBP']['total7'],$groups['GBP']['forecast_total']]);
        $this->assertSame(array_fill(0,12,0),array_values($groups['GBP']['forecast']));
        $this->assertSame([249,2988,249],[$groups['JPY']['month'],$groups['JPY']['year'],$groups['JPY']['total7']]);
        $this->getJson(route('dashboard',['horizon'=>7]))->assertUnprocessable();
        $this->getJson(route('dashboard',['currency'=>'XXX']))->assertUnprocessable();
        $this->get(route('subscriptions.show',$own))->assertForbidden();

        $this->actingAs($b)->withSession(['auth_version'=>0]);
        $page = $this->get(route('dashboard',['currency'=>'EUR']))->assertOk()
            ->assertSee('Hello, Basil')->assertSee('Next 7 days')->assertDontSee('A semanal')->assertDontSee('A anual día ocho');
        $other = $page->viewData('groups')['EUR'];
        $this->assertSame([4107,49284,4107],[$other['month'],$other['year'],$other['total7']]);
        $this->assertDatabaseCount('subscriptions',10);
        $this->assertDatabaseCount('subscription_history',0);
    }

    private function subscription(User $owner, ExpenseCategory $category, string $name, int $minor, string $currency,
        string $unit, int $interval, string $anchor, array $fields = []): Subscription
    {
        $item = new Subscription($fields + ['name'=>$name,'amount_minor'=>$minor,'currency'=>$currency,
            'expense_category_id'=>$category->id,'start_date'=>'2028-01-01','anchor_date'=>$anchor,
            'frequency_unit'=>$unit,'frequency_interval'=>$interval,'status'=>'active','auto_renew'=>true]);
        $item->user_id = $owner->id;
        $item->save();

        return $item;
    }
}
