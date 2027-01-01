<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\SubscriptionReminder;
use App\Services\SubscriptionAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Tests\TestCase;

class BetaUiAlertsTest extends TestCase
{
    use RefreshDatabase;

    public function test_reminders_are_deduplicated_in_local_time_and_inbox_is_private(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-31 23:30:00', 'UTC'));
        Notification::fake();
        $owner = User::factory()->create(['status' => 'active', 'timezone' => 'Europe/Madrid']);
        $other = User::factory()->create(['status' => 'active', 'timezone' => 'America/New_York']);
        $enabled = $this->subscription($owner, 'Owner renewal', '2027-02-02');
        $silent = $this->subscription($owner, 'Silent renewal', '2027-02-02');
        $this->subscription($other, 'Other date', '2027-02-02');
        $this->actingAs($owner)->withSession(['auth_version' => 0]);
        $this->put(route('inbox.settings.save'), ['web' => 1, 'email' => 1, 'days' => [1]])->assertRedirect();
        $this->put(route('inbox.subscription.save', $silent), ['enabled' => 0])->assertRedirect();
        $service = app(SubscriptionAlerts::class);
        $this->assertSame(1, $service->generate());
        $this->assertSame(0, $service->generate());
        $alert = DB::table('subscription_alerts')->sole();
        $this->assertSame('2027-02-01', $alert->scheduled_for);
        $this->assertSame((int) $enabled->id, (int) $alert->subscription_id);
        $this->assertSame(['sent' => 1], $service->dispatch(10));
        $this->assertSame([], $service->dispatch(10));
        Notification::assertSentToTimes($owner, SubscriptionReminder::class, 1);
        Notification::assertNothingSentTo($other);
        $delivery = DB::table('alert_deliveries')->where('channel', 'web')->sole();
        $this->get(route('inbox.index', ['unread' => 1]))->assertOk()->assertSee('Owner renewal')->assertDontSee('Silent renewal');
        $this->patch(route('inbox.update', $delivery->id), ['read' => 1])->assertRedirect();
        $this->get(route('inbox.index', ['unread' => 1]))->assertOk()->assertDontSee('data-delivery-id="'.$delivery->id.'"', false);
        $this->patch(route('inbox.update', $delivery->id), ['read' => 0])->assertRedirect();
        $this->actingAs($other)->withSession(['auth_version' => 0]);
        $this->get(route('inbox.index'))->assertOk()->assertDontSee('Owner renewal');
        $this->patch(route('inbox.update', $delivery->id), ['read' => 1])->assertNotFound();
        $this->put(route('inbox.subscription.save', $enabled), ['enabled' => 0])->assertForbidden();
        $this->patch(route('inbox.read-all'))->assertRedirect();
        $this->assertNull(DB::table('alert_deliveries')->find($delivery->id)->read_at);
        $this->actingAs($owner)->withSession(['auth_version' => 0])->patch(route('inbox.read-all'))->assertRedirect();
        $this->assertNotNull(DB::table('alert_deliveries')->find($delivery->id)->read_at);
    }

    public function test_trial_and_expiry_are_scheduled_and_pending_delivery_obeys_revocation(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-02-01 10:00:00', 'Europe/Madrid'));
        Notification::fake();
        $owner = User::factory()->create(['status' => 'active']);
        $item = $this->subscription($owner, 'Trial ending', '2027-03-01');
        $item->update(['trial_end_date' => '2027-02-01', 'end_date' => '2027-02-02']);
        $this->actingAs($owner)->withSession(['auth_version' => 0]);
        $this->put(route('inbox.settings.save'), ['email' => 1, 'days' => [0, 1]])->assertRedirect();
        $service = app(SubscriptionAlerts::class);
        $this->assertSame(2, $service->generate());
        $this->assertEqualsCanonicalizing(['trial','expiry'], DB::table('subscription_alerts')->pluck('kind')->all());
        $this->put(route('inbox.settings.save'), ['email' => 0, 'days' => [0, 1]])->assertRedirect();
        $this->assertSame(2, DB::table('alert_deliveries')->where('status', 'skipped')->count());
        $this->assertSame([], $service->dispatch(10));
        Notification::assertNothingSent();
    }

    public function test_all_lead_days_retry_only_explicit_temporary_failures_and_quarantine_unknown_delivery(): void
    {
        $today = CarbonImmutable::parse('2027-02-01 10:00:00', 'Europe/Madrid');
        $this->travelTo($today);
        $owner = User::factory()->create(['status' => 'active']);
        $this->actingAs($owner)->withSession(['auth_version' => 0])->put(route('inbox.settings.save'), [
            'email' => 1, 'days' => [30, 15, 7, 3, 1, 0],
        ])->assertRedirect();
        foreach ([30, 15, 7, 3, 1, 0] as $days) {
            $this->subscription($owner, 'Reminder '.$days, $today->addDays($days)->toDateString());
        }
        $service = app(SubscriptionAlerts::class);
        $this->assertSame(6, $service->generate());
        $this->assertEqualsCanonicalizing([30, 15, 7, 3, 1, 0], DB::table('subscription_alerts')->pluck('lead_days')->map(fn ($value) => (int) $value)->all());
        $first = DB::table('alert_deliveries')->orderBy('id')->first();
        Notification::shouldReceive('sendNow')->once()->andThrow(new UnexpectedResponseException('Synthetic temporary response', 451));
        $this->assertSame(['retry' => 1], $service->dispatch(1));
        $this->assertSame('retry', DB::table('alert_deliveries')->find($first->id)->status);
        $this->travel(6)->minutes();
        Notification::fake();
        $this->assertSame(['sent' => 1], $service->dispatch(1));
        Notification::assertSentToTimes($owner, SubscriptionReminder::class, 1);
        $abandoned = DB::table('alert_deliveries')->where('status','pending')->orderBy('id')->first();
        DB::table('alert_deliveries')->where('id', $abandoned->id)->update(['status' => 'sending', 'claimed_at' => now()->subMinutes(11)]);
        $service->dispatch(10);
        $this->assertSame('uncertain', DB::table('alert_deliveries')->find($abandoned->id)->status);
        $this->assertSame([], $service->dispatch(10));
        Notification::assertSentToTimes($owner, SubscriptionReminder::class, 5);
    }

    public function test_telegram_requires_a_private_claim_and_confirmation_in_the_initiating_session(): void
    {
        config(['alerts.telegram.enabled' => true, 'alerts.telegram.username' => 'SyntheticAlertsBot',
            'alerts.telegram.token' => '123456:SyntheticFixture', 'alerts.telegram.webhook_secret' => 'synthetic_webhook_fixture']);
        Http::preventStrayRequests();
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
        $owner = User::factory()->create(['status' => 'active']);
        $other = User::factory()->create(['status' => 'active']);
        $this->actingAs($owner)->withSession(['auth_version' => 0]);
        $this->post(route('telegram.start'))->assertRedirect()->assertSessionHas('telegram_start');
        $sessionId = session()->getId();
        $start = basename(session('telegram_start'));
        $code = explode('start=', $start)[1];
        $message = [
            'update_id' => 100, 'message' => ['text' => '/start '.$code, 'chat' => ['id' => 13579, 'type' => 'private'], 'from' => ['id' => 13579]],
        ];
        $header = ['X-Telegram-Bot-Api-Secret-Token' => 'synthetic_webhook_fixture'];
        $this->postJson(route('telegram.webhook'), $message)->assertForbidden();
        $group = $message;
        $group['message']['chat']['type'] = 'group';
        $this->postJson(route('telegram.webhook'), $group, $header)->assertNoContent();
        Http::assertNothingSent();
        $this->postJson(route('telegram.webhook'), $message, $header)->assertNoContent();
        $this->postJson(route('telegram.webhook'), $message, $header)->assertNoContent();
        Http::assertSentCount(1);
        $sent = Http::recorded()->first()[0]['text'];
        preg_match('/[0-9]{8}$/', $sent, $proof);
        $this->actingAs($other)->withSession(['auth_version' => 0])
            ->post(route('telegram.confirm'), ['telegram_code' => $proof[0]])->assertSessionHasErrors('telegram_code');
        $this->withCookie(config('session.cookie'), $sessionId)->actingAs($owner)->withSession(['auth_version' => 0])
            ->post(route('telegram.confirm'), ['telegram_code' => $proof[0]])->assertSessionHas('status', __('alerts.telegram_linked'));
        $this->assertDatabaseHas('telegram_alert_links', ['user_id' => $owner->id]);
        $this->assertNotSame('13579', DB::table('telegram_alert_links')->value('chat'));
        $this->post(route('telegram.confirm'), ['telegram_code' => $proof[0]])->assertSessionHasErrors('telegram_code');
        $this->post(route('telegram.test'))->assertSessionHas('status', __('alerts.telegram_delivered'));
        Http::assertSentCount(2);
        $this->post(route('telegram.test'))->assertTooManyRequests();
        $this->delete(route('telegram.revoke'))->assertRedirect();
        $this->assertDatabaseCount('telegram_alert_links', 0);
    }

    public function test_madrid_dst_keeps_one_civil_day_and_only_one_delivery(): void
    {
        Notification::fake();
        foreach (['2027-03-28' => [1,2], '2027-10-31' => [2,1]] as $day => $offsets) {
            $owner = User::factory()->create(['timezone'=>'Europe/Madrid','locale'=>'en','status'=>'active']);
            $due = CarbonImmutable::parse($day, 'Europe/Madrid')->addDay()->toDateString();
            $this->subscription($owner, 'Seasonal', $due);
            DB::table('alert_preferences')->insert(['user_id'=>$owner->id, 'web'=>false, 'email'=>true, 'days'=>'[1]']);
            foreach (['00:30','01:30'] as $i=>$hour) {
                $instant = CarbonImmutable::parse("$day $hour", 'UTC');
                $this->travelTo($instant);
                $this->assertSame($offsets[$i], (int) $instant->setTimezone('Europe/Madrid')->offsetHours);
                $service = app(SubscriptionAlerts::class);
                $this->assertSame(1-$i, $service->generate());
                $this->assertSame($i ? [] : ['sent'=>1], $service->dispatch(5));
            }
            $this->assertDatabaseHas('subscription_alerts',['user_id'=>$owner->id,'scheduled_for'=>$day,'event_date'=>$due,'lead_days'=>1]);
            Notification::assertSentToTimes($owner, SubscriptionReminder::class, 1);
            DB::table('alert_preferences')->where('user_id',$owner->id)->update(['email'=>false]);
        }
    }

    private function subscription(User $user, string $label, string $anchor): Subscription
    {
        $row = new Subscription([
            'name' => $label, 'amount_minor' => 1200, 'currency' => 'EUR', 'status' => 'active', 'auto_renew' => true,
            'expense_category_id' => ExpenseCategory::value('id'), 'start_date' => '2027-01-01', 'anchor_date' => $anchor,
            'frequency_interval' => 1, 'frequency_unit' => 'month',
        ]);
        $row->user_id = $user->id;
        $row->save();

        return $row;
    }
}
