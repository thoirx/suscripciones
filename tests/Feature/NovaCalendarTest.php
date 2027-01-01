<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Comprueba las fechas civiles en los dos motores y la separación de pagos, previsiones y titulares. */
class NovaCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_month_and_list_share_leap_dates_and_the_original_billing_day(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-01-30 12:00 Europe/Madrid'));
        $owner = $this->account('es', 'Europe/Madrid');
        $this->item($owner, 'Día 30', '2028-01-30');
        $this->item($owner, 'Día 31', '2028-01-31');
        $this->item($owner, 'Bisiesto anual', '2024-02-29', 'year');
        $this->actingAs($owner)->withSession(['auth_version' => 0]);

        foreach (['month', 'list'] as $mode) {
            $view = $this->get("/calendar?month=2028-02&currency=EUR&mode=$mode")->assertOk()
                ->assertSee('Febrero 2028')->assertSee('Bisiesto anual');
            $this->assertSame(['2028-02-29'], array_keys($view->viewData('events')));
            $this->assertSame(3, $view->viewData('renewalCount'));
            $this->assertSame(['EUR' => 369], $view->viewData('totals'));
        }

        $march = $this->get('/calendar?month=2028-03')->assertOk()->viewData('events');
        $this->assertSame(['2028-03-30', '2028-03-31'], array_keys($march));
        $nextYear = $this->get('/calendar?month=2029-02')->assertOk()->viewData('events');
        $this->assertSame(['2029-02-28'], array_keys($nextYear));
        $this->assertCount(3, $nextYear['2029-02-28']);
        $this->getJson('/calendar?month=2028-02&day=2028-02-30')->assertUnprocessable();
        $this->getJson('/calendar?month=2028-02&day=2028-03-01')->assertUnprocessable();
    }

    public function test_thirty_day_window_and_currency_filters_use_each_owners_date_across_dst(): void
    {
        // El mismo instante es 27 de marzo en Madrid y aún 26 en Nueva York.
        $this->travelTo(CarbonImmutable::parse('2028-03-26 22:30 UTC'));
        $a = $this->account('es', 'Europe/Madrid');
        $b = $this->account('en', 'America/New_York');
        $daily = $this->item($a, 'A diario', '2028-03-25', 'day');
        $this->item($a, 'A en libras', '2028-04-25', 'year', 'GBP');
        $foreign = $this->item($b, 'B private', '2028-03-25', 'day');
        $this->get('/calendar')->assertRedirect(route('login'));
        $pending = User::factory()->create(['status' => 'pending_approval']);
        $this->actingAs($pending)->withSession(['auth_version' => 0])
            ->get('/calendar')->assertRedirect(route('account.status'));

        $this->actingAs($a)->withSession(['auth_version' => 0]);
        $this->getJson('/calendar?currency=XYZ')->assertUnprocessable();
        $this->getJson('/calendar?history=maybe')->assertUnprocessable();
        $this->getJson('/calendar?service=foreign:1')->assertUnprocessable();

        $range = $this->get('/calendar?mode=range&month=2028-12')->assertOk()->assertDontSee('B private');
        $this->assertSame('2028-03-27', $range->viewData('today')->toDateString());
        $this->assertSame('2028-04-25', $range->viewData('end')->toDateString());
        $this->assertSame(['EUR' => 3690, 'GBP' => 123], $range->viewData('totals'));
        $filter = '/calendar?mode=range&currency=EUR&service=custom:';
        $only = $this->get($filter.$daily->id)->assertOk()->viewData('events');
        $this->assertCount(30, $only);
        $this->assertSame([$daily->id], collect($only)->flatten(1)->pluck('item.id')->unique()->values()->all());
        $this->assertSame('2028-03-27', array_key_first($only));
        $this->assertSame('2028-04-25', array_key_last($only));
        $this->assertSame([], $this->get($filter.$foreign->id)->assertOk()->viewData('events'));
        $this->get(route('subscriptions.show', $foreign))->assertForbidden();

        $this->actingAs($b)->withSession(['auth_version' => 0]);
        $result = $this->get('/calendar?mode=range&currency=EUR')->assertOk()->assertSee('B private')->assertDontSee('A diario');
        $this->assertSame('2028-03-26', $result->viewData('today')->toDateString());
        $this->assertSame('2028-04-24', $result->viewData('end')->toDateString());
        $this->assertSame(['EUR' => 3690], $result->viewData('totals'));
        $this->assertDatabaseCount('subscriptions', 3);
        $this->assertDatabaseCount('subscription_history', 0);
    }

    public function test_registered_payment_keeps_creation_amount_and_is_excluded_from_the_forecast(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-02-03 12:00 Europe/Madrid'));
        $owner = $this->account('es', 'Europe/Madrid');
        $category = ExpenseCategory::create(['user_id' => $owner->id, 'name' => 'Prueba de pago']);
        $this->actingAs($owner)->withSession(['auth_version' => 0]);
        $fields = [
            'name' => 'Pago y estimaciones', 'amount' => '8.50', 'currency' => 'GBP', 'expense_category_id' => $category->id,
            'start_date' => '2028-02-01', 'anchor_date' => '2028-02-01', 'frequency_unit' => 'day',
            'frequency_interval' => 1, 'auto_renew' => 1,
        ];
        $this->post(route('subscriptions.store'), $fields + ['first_payment_made' => 1])->assertSessionHasNoErrors();
        $item = Subscription::ownedBy($owner)->sole();
        $this->put(route('subscriptions.update', $item), array_replace($fields, ['amount' => '3.50', 'currency' => 'EUR']))
            ->assertSessionHasNoErrors();
        $snapshot = DB::table('subscription_history')->orderBy('id')->get()->all();

        $base = '/calendar?month=2028-02&service=custom:'.$item->id;
        $result = $this->get($base)->assertOk()->assertSee('Pago registrado')->assertSee('Estimación anterior');
        $data = $result->viewData('events');
        $paid = $data['2028-02-01'][0];
        $this->assertCount(1, $data['2028-02-01']);
        $this->assertSame(['payment', 850, 'GBP'], [$paid['type'], $paid['amount'], $paid['currency']]);
        $this->assertSame('estimate', $data['2028-02-02'][0]['type']);
        $this->assertSame('renewal', $data['2028-02-03'][0]['type']);
        $this->assertSame(['EUR' => 27 * 350], $result->viewData('totals'));

        $this->assertSame(['2028-02-01'], array_keys($this->get($base.'&currency=GBP')->viewData('events')));
        $this->assertSame(['EUR' => 27 * 350], $this->get($base.'&currency=EUR')->viewData('totals'));
        $this->assertSame('2028-02-03', array_key_first($this->get($base.'&history=0')->viewData('events')));
        $this->get($base.'&day=2028-02-01')->assertOk()->assertSee('8,50 £');
        $this->assertEquals($snapshot, DB::table('subscription_history')->orderBy('id')->get()->all());
        $this->assertSame(350, $item->fresh()->amount_minor);
    }

    private function account(string $locale, string $timezone): User
    {
        return User::factory()->create(['status' => 'active', 'locale' => $locale, 'timezone' => $timezone]);
    }

    private function item(User $owner, string $name, string $anchor, string $unit = 'month', string $currency = 'EUR'): Subscription
    {
        $category = ExpenseCategory::firstOrCreate(['user_id' => $owner->id, 'name' => 'Nova QA']);
        $item = new Subscription([
            'expense_category_id' => $category->id, 'name' => $name, 'currency' => $currency,
            'amount_minor' => 123, 'start_date' => $anchor, 'anchor_date' => $anchor,
            'frequency_unit' => $unit, 'frequency_interval' => 1, 'auto_renew' => true, 'status' => 'active',
        ]);
        $item->user_id = $owner->id;
        $item->save();

        return $item;
    }
}
