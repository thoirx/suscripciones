<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Recorre el ciclo de vida y comprueba la separación entre previsión, historial y otro titular. */
class NovaLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_lifecycle_and_confirmation_keep_the_other_owner_unchanged(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-31 12:00:00 UTC'));
        $a = User::factory()->create(['status'=>'active','locale'=>'es','timezone'=>'UTC']);
        $b = User::factory()->create(['status'=>'active','locale'=>'en','timezone'=>'UTC']);
        $categoryA = ExpenseCategory::create(['user_id'=>$a->id,'name'=>'Servicios A']);
        $categoryB = ExpenseCategory::create(['user_id'=>$b->id,'name'=>'Services B']);
        $fields = ['name'=>'Plan A','amount'=>'12,34','currency'=>'GBP','expense_category_id'=>$categoryA->id,
            'start_date'=>'2027-01-01','anchor_date'=>'2027-01-31','frequency_unit'=>'month','frequency_interval'=>1,
            'auto_renew'=>'1','notes'=>'<b>Texto privado</b>'];

        $this->actingAs($b)->withSession(['auth_version'=>0]);
        $this->post(route('subscriptions.store'),array_replace($fields,[
            'name'=>'Plan B','currency'=>'USD','amount'=>'20.10','expense_category_id'=>$categoryB->id,
        ]))->assertRedirect();
        $other = Subscription::ownedBy($b)->sole();
        $protected = $other->getRawOriginal();
        $history = DB::table('subscription_history')->where('subscription_id',$other->id)->get()->all();

        $this->actingAs($a)->withSession(['auth_version'=>0]);
        $this->postJson(route('subscriptions.store'),$fields+['preview_renewal'=>'1'])->assertOk()
            ->assertJsonPath('forecast.months.0.minor',1234)
            ->assertJsonPath('forecast.months.1.minor',1234)
            ->assertJsonPath('forecast.months.11.minor',1234)
            ->assertJsonPath('forecast.total','148,08 £');
        $this->assertDatabaseCount('subscriptions',1);
        $this->assertDatabaseCount('subscription_history',1);
        $this->post(route('subscriptions.store'),$fields)->assertRedirect();
        $item = Subscription::ownedBy($a)->sole();
        $this->get(route('subscriptions.show',$item))->assertOk()->assertSee('&lt;b&gt;Texto privado&lt;/b&gt;',false)
            ->assertSee('datetime="2027-02-28"',false)->assertSee('datetime="2027-03-31"',false);

        $updated = array_replace($fields, ['amount'=>'19.50','currency'=>'EUR','frequency_interval'=>'3']);
        $this->put(route('subscriptions.update',$item),$updated)->assertRedirect();
        $this->assertSame(1950,$item->fresh()->amount_minor);
        $this->assertSame('EUR',$item->fresh()->currency);
        $this->assertSame(3,$item->fresh()->frequency_interval);
        $this->patch(route('subscriptions.change',$item),['action'=>'pause'])->assertRedirect();
        $this->assertNull($item->fresh()->next_renewal_date);
        $this->patch(route('subscriptions.change',$item),['action'=>'resume','resume_date'=>'2027-01-30'])
            ->assertSessionHasErrors('resume_date');
        $this->patch(route('subscriptions.change',$item),['action'=>'resume','resume_date'=>'2027-02-04'])->assertSessionHasNoErrors();
        $this->assertSame('2027-02-04',$item->fresh()->next_renewal_date?->toDateString());
        $this->patch(route('subscriptions.change',$item),['action'=>'cancel'])->assertRedirect();
        $this->assertSame('cancelled',$item->fresh()->status);
        $this->assertNull($item->fresh()->next_renewal_date);
        $this->assertSame(['created','edited','pause','resume','cancel'],
            DB::table('subscription_history')->where('subscription_id',$item->id)->orderBy('id')->pluck('event_type')->all());

        $this->actingAs($b)->withSession(['auth_version'=>0])->get(route('subscriptions.edit',$item))->assertForbidden();
        $this->delete(route('subscriptions.destroy',$item),['confirm'=>'1'])->assertForbidden();
        $this->actingAs($a)->withSession(['auth_version'=>0])->delete(route('subscriptions.destroy',$item))
            ->assertSessionHasErrors('confirm');
        $this->assertModelExists($item);
        $this->delete(route('subscriptions.destroy',$item),['confirm'=>'1'])->assertRedirect(route('subscriptions.index'));
        $this->assertModelMissing($item);
        $this->assertDatabaseMissing('subscription_history',['subscription_id'=>$item->id]);
        $this->assertSame($protected,$other->fresh()->getRawOriginal());
        $this->assertEquals($history,DB::table('subscription_history')->where('subscription_id',$other->id)->get()->all());
    }
}
