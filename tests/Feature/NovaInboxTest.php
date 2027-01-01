<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AlertPreferences;
use App\Services\InboxReading;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Coteja la mutación, el comprobante y los datos del titular en las rutas normales del buzón. */
class NovaInboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_individual_changes_are_idempotent_and_undo_preserves_the_original_timestamp(): void
    {
        $owner = $this->account('es');
        $item = $this->item($owner);
        $other = $this->account('en');
        $renewal = $this->delivery($owner, $item, 'renewal');
        $summary = $this->delivery($owner, null, 'weekly');
        $foreign = $this->delivery($other, null, 'weekly');
        $mail = $this->delivery($owner, $item, 'trial', 'email');
        $pending = $this->delivery($owner, $item, 'renewal', 'web', 'pending');
        $this->actingAs($owner)->withSession(['auth_version'=>0]);

        $this->get(route('inbox.index', ['type'=>'renew']))->assertOk()
            ->assertSee('id="message-'.$renewal.'"', false)->assertSee(route('subscriptions.show', $item), false)
            ->assertDontSee('id="message-'.$summary.'"', false)->assertDontSee('id="message-'.$foreign.'"', false)
            ->assertDontSee('id="message-'.$mail.'"', false)->assertDontSee('id="message-'.$pending.'"', false)
            ->assertSee('data-feed-count>2', false)->assertSee('data-inbox-count>2', false);
        $this->patch(route('inbox.update', $foreign), ['read'=>1])->assertNotFound();
        $this->patch(route('inbox.update', $mail), ['read'=>1])->assertNotFound();
        $this->patch(route('inbox.update', $pending), ['read'=>1])->assertNotFound();
        $this->patch(route('inbox.update', $renewal), ['read'=>1])->assertRedirect(route('inbox.index'));
        $first = $this->readAt($renewal);
        $token = session('inbox.undo.token');
        $this->assertNotNull($first);
        $this->travel(2)->seconds();
        $this->patch(route('inbox.update', $renewal), ['read'=>1])->assertRedirect();
        $this->assertSame($first, $this->readAt($renewal));
        $this->assertSame($token, session('inbox.undo.token'));
        $this->get(route('inbox.index', ['status'=>'read']))->assertOk()
            ->assertSee('id="message-'.$renewal.'"', false)->assertSee('data-feed-count>1', false)
            ->assertDontSee('id="message-'.$summary.'"', false)->assertSee('id="ac-undo"', false);

        $this->patch(route('inbox.undo'), ['receipt'=>$token])->assertRedirect();
        $this->assertNull($this->readAt($renewal));
        $this->patch(route('inbox.undo'), ['receipt'=>$token])->assertRedirect()->assertSessionHas('status', __('inbox_nova.undo_stale'));

        $this->patch(route('inbox.update', $renewal), ['read'=>1]);
        $saved = $this->readAt($renewal);
        $this->travel(1)->seconds();
        $this->patch(route('inbox.update', $renewal), ['read'=>0]);
        $this->assertNull($this->readAt($renewal));
        $this->patch(route('inbox.undo'), ['receipt'=>session('inbox.undo.token')])->assertRedirect();
        $this->assertSame($saved, $this->readAt($renewal));
        $this->assertNull($this->readAt($foreign));
        $this->assertSame(1, app(AlertPreferences::class)->unreadCount($owner));
    }

    public function test_mass_undo_restores_only_changed_web_rows_and_rejects_an_obsolete_operation(): void
    {
        $owner = $this->account('en');
        $other = $this->account('es');
        $prior = $this->delivery($owner, null, 'weekly');
        $foreign = $this->delivery($other, null, 'weekly');
        $telegram = $this->delivery($owner, null, 'weekly', 'telegram');
        DB::table('alert_deliveries')->where('id', $prior)->update(['read_at'=>'2026-01-03 14:25:00']);
        $ids = array_map(fn () => $this->delivery($owner, null, 'weekly'), range(1, 29));

        $this->actingAs($owner)->withSession(['auth_version'=>0]);
        $this->patch(route('inbox.read-all'), ['status'=>'unread','type'=>'renew'])->assertRedirect(route('inbox.index', ['status'=>'unread','type'=>'renew']));
        $this->assertSame(0, app(AlertPreferences::class)->unreadCount($owner));
        $token = session('inbox.undo.token');
        $this->patch(route('inbox.read-all'))->assertRedirect();
        $this->assertSame($token, session('inbox.undo.token'));
        $arrival = $this->delivery($owner, null, 'weekly');
        $this->patch(route('inbox.undo'), ['receipt'=>$token])->assertRedirect();
        $this->assertSame(30, app(AlertPreferences::class)->unreadCount($owner));
        $this->assertNull($this->readAt($arrival));
        $this->assertSame('2026-01-03 14:25:00', $this->readAt($prior));

        $this->patch(route('inbox.read-all'))->assertRedirect();
        $old = session('inbox.undo.token');
        // Simula una segunda sesión que completa otra escritura antes de usar el primer comprobante.
        app(InboxReading::class)->update($owner, $ids[0], false);
        $this->patch(route('inbox.undo'), ['receipt'=>$old])->assertRedirect()->assertSessionHas('status', __('inbox_nova.undo_stale'));
        $this->assertSame(1, app(AlertPreferences::class)->unreadCount($owner));
        $this->assertNull($this->readAt($ids[0]));
        $this->assertNotNull($this->readAt($ids[1]));
        $this->assertNull($this->readAt($foreign));
        $this->assertNull($this->readAt($telegram));
    }

    public function test_channel_changes_are_scoped_and_inactive_accounts_cannot_mutate_the_inbox(): void
    {
        $this->patch(route('inbox.read-all'))->assertRedirect(route('login'));
        $pending = User::factory()->create(['status'=>'pending_approval']);
        $this->actingAs($pending)->withSession(['auth_version'=>0]);
        $this->get(route('inbox.index'))->assertRedirect(route('account.status'));
        $this->patch(route('inbox.undo'))->assertRedirect(route('account.status'));
        $this->patch(route('inbox.read-all'))->assertRedirect(route('account.status'));

        $owner = $this->account('en');
        $this->actingAs($owner)->withSession(['auth_version'=>0]);
        $this->put(route('inbox.settings.save'), ['web'=>1,'email'=>1,'weekly'=>1,'days'=>[30]])->assertRedirect();
        $this->patch(route('inbox.channel'), ['channel'=>'web','enabled'=>0])->assertRedirect();
        $prefs = app(AlertPreferences::class)->forUser($owner);
        $this->assertFalse($prefs['web']);
        $this->assertTrue($prefs['email']);
        $this->assertTrue($prefs['weekly']);
        $this->assertSame([30], $prefs['days']);
        $this->patch(route('inbox.channel'), ['channel'=>'telegram','enabled'=>1])->assertForbidden();
        $this->patchJson(route('inbox.channel'), ['channel'=>'sms','enabled'=>1])->assertUnprocessable();
        $this->getJson(route('inbox.index', ['type'=>'alien']))->assertUnprocessable();
    }

    /** La identidad del evento decide el destino. Los títulos previos se reconocen exactamente. */
    public function test_account_events_use_internal_destinations_without_marking_the_message_read(): void
    {
        $owner = $this->account('es');
        $other = $this->account('en');
        $expected = [
            $this->delivery($owner, null, 'account_access', label:'Welcome to ZanevSpace') => 'profile.security',
            $this->delivery($owner, null, 'account_prefs') => 'inbox.settings',
            $this->delivery($owner, null, 'account_welcome') => 'catalog.index',
            $this->delivery($owner, null, 'account', label:'Se ha iniciado sesión en otro dispositivo') => 'profile.security',
            $this->delivery($owner, null, 'account', label:'Reminder preferences updated') => 'inbox.settings',
            $this->delivery($owner, null, 'account', label:'Te damos la bienvenida a ZanevSpace') => 'catalog.index',
        ];
        $unknown = $this->delivery($owner, null, 'account', label:'Welcome to ZanevSpace · QA');
        $foreign = $this->delivery($other, null, 'account_welcome');
        $summary = $this->delivery($owner, null, 'weekly');
        $item = $this->item($owner);
        $renewal = $this->delivery($owner, $item, 'renewal');
        $this->actingAs($owner)->withSession(['auth_version'=>0]);

        $page = $this->get(route('inbox.index', ['type'=>'account']))->assertOk()
            ->assertDontSee('id="message-'.$foreign.'"', false)
            ->assertDontSee('id="message-'.$summary.'"', false)
            ->assertDontSee('id="message-'.$renewal.'"', false)->getContent();
        foreach ($expected as $id=>$routeName) {
            $row = $this->row($page, $id);
            $this->assertStringContainsString('class="ac-link" href="'.route($routeName).'"', $row);
            $this->assertMatchesRegularExpression('~</a>\s*<form\b~', $row);
            $this->get(route($routeName))->assertOk();
            $this->assertNull($this->readAt($id));
        }
        $this->assertStringContainsString('<div class="ac-link">', $this->row($page, $unknown));
        $full = $this->get(route('inbox.index'))->assertOk()->getContent();
        $this->assertStringContainsString(route('analytics'), $this->row($full, $summary));
        $this->assertStringContainsString(route('subscriptions.show', $item), $this->row($full, $renewal));
        $this->patch(route('inbox.update', $foreign), ['read'=>1])->assertNotFound();
        $first = array_key_first($expected);
        $this->patch(route('inbox.update', $first), ['read'=>1, 'type'=>'account'])
            ->assertRedirect(route('inbox.index', ['type'=>'account']));
        $this->assertNotNull($this->readAt($first));
        $this->assertNull($this->readAt($foreign));
        $this->assertSame(8, app(AlertPreferences::class)->unreadCount($owner));
        $this->assertSame(1, app(AlertPreferences::class)->unreadCount($other));
    }

    private function row(string $page, int $id): string
    {
        $matched = preg_match('~<article\b[^>]*\bid="message-'.$id.'"[^>]*>(.*?)</article>~s', $page, $match);
        $this->assertSame(1, $matched);

        return $match[1];
    }


    private function account(string $locale): User
    {
        return User::factory()->create(['status'=>'active','locale'=>$locale,'timezone'=>'Europe/Madrid']);
    }

    private function item(User $owner): Subscription
    {
        $category = ExpenseCategory::create(['user_id'=>$owner->id, 'name'=>'QA']);
        $item = new Subscription(['expense_category_id'=>$category->id, 'name'=>'Renovación QA', 'currency'=>'EUR',
            'amount_minor'=>1400, 'start_date'=>now()->toDateString(), 'anchor_date'=>now()->toDateString(),
            'frequency_unit'=>'month','frequency_interval'=>1,'status'=>'active','auto_renew'=>true]);
        $item->user_id = $owner->id;
        $item->save();

        return $item;
    }

    private function delivery(User $owner, ?Subscription $item, string $kind, string $channel = 'web', string $status = 'sent', ?string $label = null): int
    {
        $alert = DB::table('subscription_alerts')->insertGetId(['user_id'=>$owner->id,'subscription_id'=>$item?->id,
            'event_key'=>hash('sha256', str()->random(32)), 'kind'=>$kind, 'label'=>$label ?? $item?->name,
            'scheduled_for'=>now()->toDateString(), 'event_date'=>now()->addDay()->toDateString(),
            'created_at'=>now(), 'updated_at'=>now()]);

        return DB::table('alert_deliveries')->insertGetId(['subscription_alert_id'=>$alert,'channel'=>$channel,'status'=>$status]);
    }

    private function readAt(int $delivery): ?string
    {
        return DB::table('alert_deliveries')->where('id', $delivery)->value('read_at');
    }
}
