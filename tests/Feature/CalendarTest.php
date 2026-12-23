<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_calendar_uses_the_same_renewals_and_never_lists_another_owner(): void
    {
        $this->travelTo(CarbonImmutable::parse('2028-02-01 00:30','Europe/Madrid'));
        $a=$this->account('es','Europe/Madrid');
        $b=$this->account('en','America/New_York');
        $own=$this->item($a,'Calendario propio');
        $other=$this->item($b,'Calendar other private');

        $this->actingAs($a)->withSession(['auth_version'=>0]);
        $this->get('/calendar?month=2028-02')
            ->assertOk()->assertSee('Febrero 2028')->assertSee('Mié')->assertSee('Calendario propio')
            ->assertSee('Renovación')->assertSee('Fin de prueba')
            ->assertDontSee('Calendar other private')->assertSee('2028-01')->assertSee('2028-03');
        $this->get('/calendar?month=2028-02&day=2028-02-29&type=renewal')->assertOk()
            ->assertSee(route('subscriptions.show',$own))->assertDontSee(route('subscriptions.show',$other));
        $this->get('/calendar?month=2028-02&day=2028-02-13&type=trial')->assertOk()->assertSee('No hay eventos');
        $this->get('/calendar?month=2028-12')->assertOk()->assertSee('2029-01');
        $this->assertSame('2028-02-29',$this->get('/dashboard')->viewData('upcoming')[0]['date']->toDateString());
        $this->patch('/subscriptions/'.$own->id.'/state',['action'=>'cancel'])->assertSessionHasNoErrors();
        $cancelled = $this->get('/calendar?month=2028-02&type=renewal')->assertOk();
        $this->assertSame([], $cancelled->viewData('events'));

        $this->actingAs($b)->withSession(['auth_version'=>0])->get('/calendar')
            ->assertOk()->assertSee('January 2028')->assertSee('Wed')
            ->assertSee('Calendar other private')->assertDontSee('Calendario propio');
        $this->get('/calendar?month=2028-02&type=trial')->assertOk()->assertSee('Trial ends');
        $this->get('/calendar?month=2028-03&type=expiry')->assertOk()->assertSee('Expiry');
        $this->get('/subscriptions/'.$own->id)->assertForbidden();
    }

    private function account(string $locale, string $zone): User
    {
        $account=User::factory()->create();
        $account->forceFill(['status'=>'active','locale'=>$locale,'timezone'=>$zone])->save();

        return $account;
    }

    private function item(User $account, string $name): Subscription
    {
        $item=new Subscription([
            'expense_category_id'=>ExpenseCategory::query()->value('id'),'name'=>$name,
            'amount_minor'=>1200,'currency'=>'EUR','start_date'=>'2028-01-01','anchor_date'=>'2028-01-31',
            'trial_end_date'=>'2028-02-15','end_date'=>'2028-02-29',
            'frequency_interval'=>1,'frequency_unit'=>'month','auto_renew'=>true,'status'=>'active',
        ]);
        // An effective end on the same day stops charges; put the expiry one day later for the renewal fixture.
        $item->end_date = '2028-03-01';
        $item->user_id=$account->id;
        $item->save();

        return $item;
    }
}
