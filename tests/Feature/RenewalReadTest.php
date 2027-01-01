<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RenewalReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_live_date_drives_detail_and_the_order_before_pagination(): void
    {
        $owner = $this->user('Europe/Madrid');
        $other = $this->user('America/New_York');
        $this->travelTo(CarbonImmutable::parse('2030-01-01 10:00:00','Europe/Madrid'));
        $this->actingAs($owner)->withSession(['auth_version'=>0])->post('/subscriptions',[
            'name'=>'Anchor first','expense_category_id'=>ExpenseCategory::value('id'),'amount'=>'12','currency'=>'EUR',
            'start_date'=>'2030-01-01','anchor_date'=>'2030-01-01','frequency_interval'=>1,'frequency_unit'=>'month','auto_renew'=>1,
        ])->assertSessionHasNoErrors();
        $month = Subscription::query()->sole();
        $this->assertSame('2030-01-01',$month->next_renewal_date->toDateString());
        $intermediate=$this->item($owner,'Intermedia','2030-01-20');
        for($index=0;$index<25;$index++){
            $this->item($owner,'After '.$index,'2030-03-01');
        }
        $none=$this->item($owner,'Sin próxima','2030-01-03',['auto_renew'=>false]);
        $this->item($other,'Ajena','2030-01-03');
        $this->travelTo(CarbonImmutable::parse('2030-01-02 00:30:00','Europe/Madrid'));

        $list=$this->get('/subscriptions?sort=renewal')->assertOk()->assertDontSee('Ajena');
        $this->assertSame($intermediate->id,$list->viewData('items')->first()->id);
        $this->assertSame($month->id,$list->viewData('items')->getCollection()[1]->id);
        // Nova muestra ocho filas. El orden debe calcularse sobre las 28 del titular.
        $items = $list->viewData('items');
        $this->assertCount(8,$items);
        $this->assertSame(28,$items->total());
        $this->assertSame('2030-02-01',$list->viewData('renewalDates')[$month->id]->toDateString());
        $last=$this->get($items->url($items->lastPage()))->assertOk();
        $this->assertSame($none->id,$last->viewData('items')->last()->id);
        $this->assertNull($last->viewData('renewalDates')[$none->id]);
        $this->get('/subscriptions/'.$month->id)->assertOk()->assertSee('2030-02-01');
        $this->assertSame('2030-01-01',$month->fresh()->next_renewal_date->toDateString());
        $this->get('/calendar?month=2030-02&day=2030-02-01')->assertOk()->assertSee('Anchor first');
        $this->travelTo(CarbonImmutable::parse('2030-01-03 00:30:00','Europe/Madrid'));
        $days=collect($this->get('/dashboard')->viewData('upcoming'))->where(fn ($row)=>$row['item']->id===$month->id)->pluck('date');
        $this->assertSame('2030-02-01',$days->first()->toDateString());
        $this->actingAs($other)->get('/subscriptions/'.$month->id)->assertForbidden();
    }

    public function test_local_day_month_end_leap_year_and_end_conditions(): void
    {
        $madrid=$this->user('Europe/Madrid');
        $ny=$this->user('America/New_York');
        $a=$this->item($madrid,'Madrid','2028-01-31');
        $b=$this->item($ny,'New York','2028-01-31');
        $ended=$this->item($madrid,'Ended','2028-01-31',['end_date'=>'2028-02-29']);
        $paused=$this->item($madrid,'Paused','2028-01-31',['status'=>'paused','state_date'=>'2028-01-31']);

        $this->travelTo(CarbonImmutable::parse('2028-02-01 00:30:00','Europe/Madrid'));
        $this->actingAs($madrid)->withSession(['auth_version'=>0]);
        $this->assertSame('2028-02-29',$this->get('/subscriptions/'.$a->id)->viewData('nextRenewal')->toDateString());
        $this->assertNull($this->get('/subscriptions/'.$ended->id)->viewData('nextRenewal'));
        $this->assertNull($this->get('/subscriptions/'.$paused->id)->viewData('nextRenewal'));
        $this->actingAs($ny);
        $this->assertSame('2028-01-31',$this->get('/subscriptions/'.$b->id)->viewData('nextRenewal')->toDateString());
    }

    public function test_paid_first_occurrence_preview_and_forward_correction(): void
    {
        $owner = $this->user('Europe/Madrid');
        $this->travelTo(CarbonImmutable::parse('2026-12-22 12:00', 'Europe/Madrid'));
        $this->actingAs($owner)->withSession(['auth_version' => 0]);
        $fields = ['name' => 'Synthetic first payment', 'expense_category_id' => ExpenseCategory::value('id'),
            'amount' => '23', 'currency' => 'EUR', 'start_date' => '2026-12-22', 'anchor_date' => '2026-12-22',
            'frequency_interval' => 1, 'frequency_unit' => 'month', 'auto_renew' => 1, 'first_payment_made' => 1];
        $this->post('/subscriptions', $fields + ['preview_renewal' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('subscriptions', 0);
        $this->post('/subscriptions', $fields)->assertSessionHasNoErrors();
        $item = Subscription::query()->sole();
        $this->assertSame('2026-12-22', $item->anchor_date->toDateString());
        $this->assertSame('2027-01-22', $item->next_renewal_date->toDateString());
        $this->get(route('subscriptions.show', $item))->assertOk()->assertViewHas('firstPaymentMade', true);
        unset($fields['first_payment_made']);
        $this->put(route('subscriptions.update', $item), $fields + ['renewal_override' => '2027-02-01'])
            ->assertSessionHasNoErrors();
        $this->assertSame('2027-02-01', $item->fresh()->next_renewal_date->toDateString());
        $february = $this->get('/calendar?month=2027-02')->viewData('events');
        $this->assertSame(['2027-02-01', '2027-02-22'], array_keys($february));
    }

    public function test_chatgpt_forecast_scenarios_at_exclusive_end_date(): void
    {
        $owner = $this->user('Europe/Madrid');
        $this->travelTo(CarbonImmutable::parse('2026-12-22 12:00', 'Europe/Madrid'));
        $this->actingAs($owner)->withSession(['auth_version' => 0]);
        $chat = $this->item($owner, 'ChatGPT synthetic', '2027-12-22', [
            'start_date' => '2026-12-22', 'amount_minor' => 2300, 'end_date' => '2027-12-22',
        ]);
        $this->item($owner, 'Netflix synthetic', '2026-12-22', ['start_date' => '2026-12-22', 'amount_minor' => 1399]);
        $this->item($owner, 'Spotify synthetic', '2026-12-15', ['start_date' => '2026-12-15', 'amount_minor' => 1199]);
        $this->item($owner, 'Dollar synthetic', '2026-12-22', ['start_date' => '2026-12-22', 'amount_minor' => 950, 'currency' => 'USD']);

        foreach ([false => 2598, true => 4898] as $control => $monthly) {
            if ($control) {
                $chat->update(['anchor_date' => '2027-01-22', 'end_date' => null]);
            }
            $data = $this->get('/dashboard?horizon=6')->assertOk()->viewData('groups');
            $this->assertSame(1399, $data['EUR']['forecast']['2026-12']);
            $this->assertSame(array_fill(0, 5, $monthly), array_values(array_slice($data['EUR']['forecast'], 1)));
            $this->assertSame(4898, $data['EUR']['month']);
            $this->assertSame(58776, $data['EUR']['year']);
            $this->assertSame(950, $data['USD']['forecast']['2027-01']);
            $january = $this->get('/calendar?month=2027-01')->assertOk()->viewData('totals');
            $this->assertSame($monthly, $january['EUR']);
            $next = $this->get(route('subscriptions.show', $chat))->viewData('nextRenewal');
            $this->assertSame($control ? '2027-01-22' : null, $next?->toDateString());
        }
    }

    private function user(string $timezone): User
    {
        $user=User::factory()->create();
        $user->forceFill(['status'=>'active','timezone'=>$timezone])->save();

        return $user;
    }

    private function item(User $user, string $name, string $anchor, array $fields=[]): Subscription
    {
        $item=new Subscription($fields+[
            'name'=>$name,'expense_category_id'=>ExpenseCategory::value('id'),'amount_minor'=>1200,'currency'=>'EUR',
            'start_date'=>'2027-01-01','anchor_date'=>$anchor,'next_renewal_date'=>$anchor,
            'frequency_interval'=>1,'frequency_unit'=>'month','status'=>'active','auto_renew'=>true,
        ]);
        $item->user_id=$user->id;
        $item->save();

        return $item;
    }
}
