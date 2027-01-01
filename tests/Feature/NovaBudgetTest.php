<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Coteja la persistencia mensual, el total del resumen y el aislamiento de escritura. */
class NovaBudgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_limits_reconcile_with_the_summary_and_are_independent_by_month_and_currency(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-02-04 12:00 Europe/Madrid'));
        $a = $this->owner('es', 'Europe/Madrid');
        $b = $this->owner('en', 'America/New_York');
        foreach ([[137,'week',1],[2345,'month',1],[3456,'month',3],[7891,'year',1]] as $i => [$minor,$unit,$interval]) {
            $this->subscription($a, "Muestra A $i", $minor, 'EUR', $unit, $interval);
        }
        $this->subscription($a, 'A GBP', 1000, 'GBP');
        $this->subscription($b, 'B privado', 5000, 'EUR');

        $this->actingAs($a)->withSession(['auth_version' => 0]);
        $empty = $this->get(route('analytics', ['currency' => 'EUR']))->assertOk()->viewData('budget');
        $this->assertSame(4748, $empty['spent']);
        $this->assertNull($empty['limit']);

        $fields = ['source'=>'analytics', 'period'=>'2028-02', 'currency'=>'EUR',
            'limits'=>['EUR'=>'50,00', 'GBP'=>'0', 'JPY'=>'0'],'baseline'=>['EUR'=>null,'GBP'=>null,'JPY'=>null]];
        $this->put(route('budgets.update'), $fields)->assertRedirect(route('analytics', ['currency'=>'EUR']));
        $this->put(route('budgets.update'), $fields)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('budgets', 3);
        $dashboard = $this->get(route('dashboard'))->assertOk();
        $this->assertSame(4748, $dashboard->viewData('groups')['EUR']['month']);
        $budget = $dashboard->viewData('budgets')['EUR'];
        $this->assertSame([4748,5000,252,0,'95',95], array_values($budget));
        $profile = $this->get(route('profile.budgets'))->assertOk()->viewData('summaries');
        $this->assertSame($budget, $profile['EUR']);
        $this->assertSame([1000,0,0,1000,null,100], array_values($profile['GBP']));
        $this->assertSame([0,0,0,0,'0',0], array_values($profile['JPY']));
        $this->get(route('analytics', ['currency'=>'GBP']))->assertSee('Sin porcentaje');

        $this->put(route('budgets.update'), array_replace($fields, ['limits'=>['EUR'=>'40'],'baseline'=>['EUR'=>5000]]))->assertSessionHasNoErrors();
        $excess = $this->get(route('analytics', ['currency'=>'EUR']))->assertOk()->viewData('budget');
        $this->assertSame([4748,4000,0,748,'119',100], array_values($excess));

        $this->actingAs($b)->withSession(['auth_version' => 0]);
        $this->get(route('profile.budgets'))->assertOk()->assertDontSee('Muestra A');
        $this->assertNull($this->get(route('analytics', ['currency'=>'EUR']))->viewData('budget')['limit']);
        $this->put(route('budgets.update'), array_replace($fields, ['limits'=>['EUR'=>'75.00']]))->assertSessionHasNoErrors();
        $this->assertSame(7500, Budget::ownedBy($b)->sole()->amount_minor);
        $this->assertSame(4000, Budget::ownedBy($a)->where('currency', 'EUR')->sole()->amount_minor);

        $this->travelTo(CarbonImmutable::parse('2028-02-29 23:30 UTC'));
        $this->actingAs($a)->withSession(['auth_version' => 0]);
        $this->putJson(route('budgets.update'), $fields)->assertUnprocessable()->assertJsonValidationErrors('period');
        $this->assertNull($this->get(route('analytics', ['currency'=>'EUR']))->viewData('budget')['limit']);
        $this->put(route('budgets.update'), array_replace($fields, ['period'=>'2028-03','limits'=>['EUR'=>'12']]))
            ->assertSessionHasNoErrors();
        $this->assertSame(['2028-02-01'=>4000,'2028-03-01'=>1200], Budget::ownedBy($a)->where('currency','EUR')
            ->orderBy('period')->get()->mapWithKeys(fn (Budget $row) => [$row->period->toDateString() => $row->amount_minor])->all());
        $this->actingAs($b)->withSession(['auth_version' => 0]);
        $this->assertSame(7500, $this->get(route('analytics', ['currency'=>'EUR']))->viewData('budget')['limit']);
        $this->assertDatabaseCount('budgets', 5);
        $this->assertDatabaseCount('subscriptions', 6);
    }

    public function test_invalid_writes_are_atomic_and_unauthorized_sessions_cannot_write(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-02-04 12:00 UTC'));
        $a = $this->owner('en', 'UTC');
        $b = $this->owner('es', 'UTC');
        $fields = ['source'=>'profile', 'period'=>'2028-02', 'limits'=>['EUR'=>'12.30'],'baseline'=>['EUR'=>null]];
        $this->get(route('profile.budgets'))->assertRedirect(route('login'));
        $this->put(route('budgets.update'), $fields)->assertRedirect(route('login'));

        $pending = User::factory()->create(['status'=>'pending_approval']);
        $this->actingAs($pending)->withSession(['auth_version' => 0]);
        $this->put(route('budgets.update'), $fields)->assertRedirect(route('account.status'));
        $this->assertDatabaseCount('budgets', 0);

        $this->actingAs($a)->withSession(['auth_version'=>0]);
        $this->put(route('budgets.update'), $fields)->assertRedirect(route('profile.budgets'));
        $checks = [
            [['limits'=>['EUR'=>'15','JPY'=>'0.25'],'baseline'=>['EUR'=>1230,'JPY'=>null]], 'limits.JPY'],
            [['limits'=>['EUR'=>'-1']], 'limits.EUR'],
            [['limits'=>['EUR'=>'1e2']], 'limits.EUR'],
            [['limits'=>['EUR'=>'10000000']], 'limits.EUR'],
            [['limits'=>['XXX'=>'15']], 'limits'],
            [['limits'=>['EUR'=>['10']]], 'limits.EUR'],
            [['user_id'=>$b->id], 'user_id'],
            [['source'=>'//example.test'], 'source'],
            [['baseline'=>['GBP'=>null]], 'baseline'],
        ];
        foreach ($checks as [$change,$field]) {
            $this->putJson(route('budgets.update'), array_replace($fields, $change))
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->put(route('budgets.update'), array_replace($fields, ['source'=>'analytics','currency'=>'EUR','limits'=>['EUR'=>'-1']]))
            ->assertRedirect(route('analytics', ['currency'=>'EUR']))->assertSessionHasErrors('limits.EUR');
        $this->get(route('analytics', ['currency'=>'EUR']))->assertSee('data-budget-reopen', false);
        $this->assertDatabaseCount('budgets', 1);
        $this->assertSame(1230, Budget::ownedBy($a)->sole()->amount_minor);
    }

    public function test_database_enforces_foreign_key_and_unique_month_currency(): void
    {
        $owner = $this->owner('es', 'UTC');
        $row = ['user_id'=>$owner->id, 'period'=>'2028-02-01', 'currency'=>'EUR','amount_minor'=>0];
        DB::table('budgets')->insert($row);
        $this->assertThrows(fn () => DB::table('budgets')->insert($row), QueryException::class);
        $this->assertThrows(fn () => DB::table('budgets')->insert(array_replace($row, ['user_id'=>999999999])), QueryException::class);
        $this->assertDatabaseCount('budgets', 1);
        $owner->delete();
        $this->assertDatabaseCount('budgets', 0);
    }


    public function test_two_tabs_merge_only_changed_currencies_and_conflicts_are_atomic(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-02-04 12:00 UTC'));
        $a = $this->owner('es', 'UTC');
        $b = $this->owner('en', 'UTC');
        $initial = ['source'=>'profile', 'period'=>'2028-02', 'limits'=>['EUR'=>'50','GBP'=>'50'],
            'baseline'=>['EUR'=>null,'GBP'=>null]];
        $this->actingAs($b)->withSession(['auth_version'=>0]);
        $this->put(route('budgets.update'), array_replace($initial,['limits'=>['EUR'=>'75']]))->assertSessionHasNoErrors();

        $this->actingAs($a)->withSession(['auth_version'=>0]);
        $this->put(route('budgets.update'), $initial)->assertSessionHasNoErrors();
        $opened = ['EUR'=>5000,'GBP'=>5000];
        $this->get(route('profile.budgets'))->assertOk()
            ->assertSee('name="baseline[EUR]" value="5000"',false)
            ->assertSee('name="baseline[GBP]" value="5000"',false);
        $recent = array_replace($initial,['source'=>'analytics','currency'=>'GBP',
            'limits'=>['GBP'=>'70'],'baseline'=>['GBP'=>5000]]);
        $this->put(route('budgets.update'), $recent)->assertSessionHasNoErrors();

        $ids = Budget::ownedBy($a)->orderBy('id')->pluck('id','currency')->all();
        $oldProfile = array_replace($initial,['limits'=>['EUR'=>'40','GBP'=>'50.0'],'baseline'=>$opened]);
        for ($i=0; $i<2; $i++) {
            $this->put(route('budgets.update'), $oldProfile)->assertSessionHasNoErrors();
            $this->assertSame(['EUR'=>4000,'GBP'=>7000], $this->amounts($a));
        }
        $this->assertSame($ids,Budget::ownedBy($a)->orderBy('id')->pluck('id','currency')->all());
        $this->assertSame(['EUR'=>7500], $this->amounts($b));

        // Un cambio deliberado en dos campos persiste. Cualquier conflicto posterior invalida todo el lote.
        $multi = array_replace($initial,['limits'=>['EUR'=>'42','GBP'=>'71'],'baseline'=>['EUR'=>4000,'GBP'=>7000]]);
        $this->put(route('budgets.update'), $multi)->assertSessionHasNoErrors();
        $this->assertSame(['EUR'=>4200,'GBP'=>7100], $this->amounts($a));
        $invalid = array_replace($multi,['limits'=>['EUR'=>'45','GBP'=>'-1'],'baseline'=>['EUR'=>4200,'GBP'=>7100]]);
        $this->putJson(route('budgets.update'),$invalid)->assertUnprocessable()->assertJsonValidationErrors('limits.GBP');
        $this->assertSame(['EUR'=>4200,'GBP'=>7100], $this->amounts($a));
        $stale = array_replace($multi,['limits'=>['EUR'=>'45','GBP'=>'75'],'baseline'=>['EUR'=>4200,'GBP'=>7000]]);
        $this->put(route('budgets.update'),$stale)->assertRedirect(route('profile.budgets'))->assertSessionHasErrors('conflict');
        $this->get(route('profile.budgets'))->assertOk()->assertSee('Otro guardado cambió el límite')
            ->assertSee('name="baseline[GBP]" value="7100"',false)->assertSee('value="71.00"',false);
        $this->assertSame(['EUR'=>4200,'GBP'=>7100], $this->amounts($a));
        $this->assertSame(['EUR'=>7500], $this->amounts($b));
        $this->assertDatabaseCount('budgets',3);

        $this->actingAs($b)->withSession(['auth_version'=>0]);
        $this->putJson(route('budgets.update'), array_replace($initial,['limits'=>['EUR'=>'65'],'baseline'=>['EUR'=>5000]]))
            ->assertUnprocessable()->assertJsonValidationErrors('conflict')->assertSee('Another save changed the limit');
        $this->assertSame(['EUR'=>7500], $this->amounts($b));
    }

    public function test_dashboard_renders_and_updates_saved_limits_without_fake_forecast_groups(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-02-04 12:00 UTC'));
        $a = $this->owner('es', 'UTC');
        $b = $this->owner('en', 'UTC');
        $this->subscription($a, 'A EUR', 1200, 'EUR');
        $this->subscription($a, 'A GBP', 1000, 'GBP');

        foreach ([[$a,'JPY','1000',1000],[$b,'EUR','50',5000]] as [$owner,$unit,$literal,$minor]) {
            $this->actingAs($owner)->withSession(['auth_version'=>0]);
            $params=['currency'=>$unit];
            $fields=['source'=>'analytics','period'=>'2028-02','currency'=>$unit,
                'limits'=>[$unit=>$literal],'baseline'=>[$unit=>null]];
            $this->put(route('budgets.update'),$fields)->assertSessionHasNoErrors();
            $analytics=$this->get(route('analytics',$params))->assertOk()->viewData('budget');
            $profile=$this->get(route('profile.budgets'))->assertOk()->viewData('summaries')[$unit];
            $summary=$this->get(route('dashboard',$params))->assertOk()->assertSee('data-metric="month"',false)
                ->assertSee('data-currency="'.$unit.'" data-minor-value="0"',false)
                ->assertSee('id="budget-'.$unit.'"',false)->assertSee('data-budget-percent="0"',false)
                ->assertDontSee('data-forecast-plot',false);
            $this->assertSame([], $summary->viewData('groups'));
            $this->assertSame([0,$minor,$minor,0,'0',0], array_values($analytics));
            $this->assertSame($analytics, $profile);
            $this->assertSame($analytics, $summary->viewData('standaloneBudgets')[$unit]);

            $this->put(route('budgets.update'), array_replace($fields,['source'=>'dashboard','limits'=>[$unit=>'0'],
                'baseline'=>[$unit=>$minor],'horizon'=>'12','chart'=>'bars']))
                ->assertRedirect(route('dashboard',$params+['horizon'=>'12','chart'=>'bars']));
            $zero=$this->get(route('dashboard',$params))->assertOk()->viewData('standaloneBudgets')[$unit];
            $this->assertSame([0,0,0,0,'0',0], array_values($zero));
            $this->assertSame($zero,$this->get(route('analytics',$params))->viewData('budget'));
            $this->assertSame($zero,$this->get(route('profile.budgets'))->viewData('summaries')[$unit]);
            $this->get(route('dashboard',['currency'=>'CHF']))->assertOk()->assertDontSee('data-metric="month"',false);
        }

        $this->actingAs($a)->withSession(['auth_version'=>0]);
        $overview=$this->get(route('dashboard'))->assertOk();
        $this->assertSame(['EUR','GBP'], array_keys($overview->viewData('groups')));
        $this->assertSame(1200,$overview->viewData('groups')['EUR']['month']);
        $this->assertSame(1000,$overview->viewData('groups')['GBP']['month']);
        $this->assertSame(['JPY'=>0], $this->amounts($a));
        $this->assertSame(['EUR'=>0], $this->amounts($b));
    }

    private function amounts(User $owner): array
    {
        return Budget::ownedBy($owner)->orderBy('currency')->pluck('amount_minor','currency')->map(fn ($minor) => (int) $minor)->all();
    }


    private function owner(string $locale, string $timezone): User
    {
        return User::factory()->create(['status'=>'active', 'locale'=>$locale, 'timezone'=>$timezone, 'currency'=>'EUR']);
    }

    private function subscription(User $owner, string $name, int $minor, string $currency, string $unit = 'month', int $interval = 1): void
    {
        $category = ExpenseCategory::create(['user_id'=>$owner->id, 'name'=>$name]);
        $item = new Subscription(['expense_category_id'=>$category->id, 'name'=>$name, 'amount_minor'=>$minor,
            'currency'=>$currency, 'start_date'=>'2028-01-01', 'anchor_date'=>'2028-01-01',
            'frequency_unit'=>$unit, 'frequency_interval'=>$interval, 'status'=>'active', 'auto_renew'=>true]);
        $item->user_id = $owner->id;
        $item->save();
    }
}
