<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\SubscriptionReminder;
use App\Services\SubscriptionAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Tests\TestCase;

/** Comprueba la cancelación persistida y el límite de un intento con resultado incierto. */
class NovaAlertDispatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_revocation_cancels_pending_and_retry_without_reopening_them_or_affecting_the_other_owner(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-02-01 10:00:00', 'Europe/Madrid'));
        config(['alerts.telegram.enabled'=>true, 'alerts.telegram.username'=>'SyntheticAlertsBot',
            'alerts.telegram.token'=>'123456:SyntheticFixture', 'alerts.telegram.webhook_secret'=>'synthetic_webhook_fixture']);
        Http::preventStrayRequests();
        Http::fake(['https://api.telegram.org/*'=>fn ($request) => (int) $request['chat_id'] === 12341
            ? Http::response(['ok'=>false],429)
            : Http::response(['ok'=>true])]);

        $a = $this->owner('a', '12341');
        $b = $this->owner('b', '12342');
        $this->subscription($a, 'A Retry');
        $this->subscription($a, 'A Pending');
        $this->subscription($b, 'B Good');
        $dispatcher = app(SubscriptionAlerts::class);
        $this->assertSame(3, $dispatcher->generate());
        $this->assertSame(0, $dispatcher->generate());
        Notification::shouldReceive('sendNow')->withArgs(fn ($to) => $to->id === $a->id)->once()
            ->andThrow(new UnexpectedResponseException('Temporary fixture response', 451));
        $this->assertSame(['retry'=>2], $dispatcher->dispatch(2));
        $this->assertSame(2, $this->external($a)->where('status', 'retry')->count());
        $this->assertSame(2, $this->external($a)->where('status', 'pending')->count());

        $this->actingAs($a)->withSession(['auth_version'=>0]);
        $this->patch(route('inbox.channel'), ['channel'=>'email','enabled'=>0])->assertRedirect();
        $this->delete(route('telegram.revoke'))->assertRedirect();
        $this->assertSame(4, $this->external($a)->where('status', 'skipped')->whereNull('next_attempt_at')->count());
        $this->assertSame(2, $this->external($b)->where('status', 'pending')->count());
        $this->assertDatabaseMissing('telegram_alert_links', ['user_id'=>$a->id]);
        $this->assertDatabaseHas('telegram_alert_links', ['user_id'=>$b->id]);
        $this->patch(route('inbox.channel'), ['channel'=>'email','enabled'=>1])->assertRedirect();
        $this->travel(6)->minutes();
        Notification::fake();
        $this->assertSame(0, $dispatcher->generate());
        $this->assertSame(['sent'=>2], $dispatcher->dispatch(100));
        $this->assertSame([], $dispatcher->dispatch(100));
        Notification::assertSentToTimes($b, SubscriptionReminder::class, 1);
        Notification::assertNotSentTo($a, SubscriptionReminder::class);
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => (int) $request['chat_id'] === 12342 && str_contains($request['text'], 'B Good'));
        $this->assertSame(4, $this->external($a)->where('status', 'skipped')->count());
        $this->assertDatabaseCount('alert_deliveries', 9);
        $this->assertDatabaseHas('alert_preferences', ['user_id'=>$a->id,'days'=>'[1]','web'=>true,'telegram'=>false]);
    }

    public function test_an_abandoned_reservation_goes_to_uncertain_on_revocation_and_is_not_retried(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-02-01 10:00:00', 'Europe/Madrid'));
        $owner = $this->owner('b',null);
        $this->subscription($owner, 'B Reserved');
        $dispatcher = app(SubscriptionAlerts::class);
        $this->assertSame(1,$dispatcher->generate());
        $this->external($owner)->update(['status'=>'sending','claimed_at'=>now(),'attempts'=>1]);
        $this->actingAs($owner)->withSession(['auth_version'=>0]);
        $this->patch(route('inbox.channel'), ['channel'=>'email','enabled'=>0])->assertRedirect();
        $this->assertSame('uncertain',$this->external($owner)->value('status'));
        $this->patch(route('inbox.channel'), ['channel'=>'email','enabled'=>1])->assertRedirect();
        $this->travel(15)->minutes();
        Notification::fake();
        $this->assertSame(0,$dispatcher->generate());
        $this->assertSame([],$dispatcher->dispatch(10));
        Notification::assertNothingSent();
        $this->assertSame(1,(int) $this->external($owner)->value('attempts'));
    }

    private function owner(string $name, ?string $chat): User
    {
        $owner = User::factory()->create(['name'=>$name,'status'=>'active','timezone'=>'Europe/Madrid']);
        DB::table('alert_preferences')->insert(['user_id'=>$owner->id,'web'=>true,'email'=>true,'telegram'=>$chat!==null,'days'=>'[1]']);
        if ($chat !== null) {
            DB::table('telegram_alert_links')->insert(['user_id'=>$owner->id,'chat'=>Crypt::encryptString($chat),
                'chat_fingerprint'=>hash_hmac('sha256',$chat,config('app.key')),'linked_at'=>now()]);
        }

        return $owner;
    }

    private function subscription(User $owner, string $name): void
    {
        $category = ExpenseCategory::create(['user_id'=>$owner->id,'name'=>'QA '.$name]);
        $item = new Subscription(['expense_category_id'=>$category->id,'name'=>$name,'currency'=>'EUR',
            'amount_minor'=>1200,'start_date'=>'2027-01-02','anchor_date'=>'2027-02-02',
            'frequency_unit'=>'month','frequency_interval'=>1,'status'=>'active','auto_renew'=>true]);
        $item->user_id = $owner->id;
        $item->save();
    }

    private function external(User $owner): \Illuminate\Database\Query\Builder
    {
        return DB::table('alert_deliveries')->where('channel','<>','web')
            ->whereIn('subscription_alert_id', DB::table('subscription_alerts')->where('user_id',$owner->id)->select('id'));
    }
}
