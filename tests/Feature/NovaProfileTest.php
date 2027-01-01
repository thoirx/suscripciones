<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AlertPreferences;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Prueba revocación selectiva y restauración en las tablas existentes, sin cuentas ni sesiones externas. */
class NovaProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_selected_session_is_revoked_without_exposing_or_changing_other_owned_sessions(): void
    {
        // La limpieza periódica es ajena a la revocación selectiva que se comprueba aquí.
        config(['session.driver' => 'database', 'session.lottery' => [0, 100]]);
        $owner = User::factory()->create(['status' => 'active', 'locale' => 'en']);
        $other = User::factory()->create(['status' => 'active']);
        $this->actingAs($owner)->withSession(['auth_version' => 0]);
        $current = $this->device($owner, 'current device', id: session()->getId());
        $this->withCookie(config('session.cookie'), $current);
        $remote = $this->device($owner, 'remote device');
        $foreign = $this->device($other, 'foreign device');
        $expired = $this->device($owner, 'expired device', now()->subDay()->timestamp);
        $reference = $this->reference($owner, $remote);

        $this->get(route('profile.security'))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertSee('Current session')->assertSee($reference)
            ->assertDontSee($remote)->assertDontSee($foreign)->assertDontSee($expired)
            ->assertDontSee('remote device')->assertDontSee('127.0.0.99');
        foreach ([$this->reference($owner, $current), $this->reference($other, $foreign), $this->reference($owner, $expired)] as $hidden) {
            $this->delete(route('profile.sessions.destroy'), ['session_reference' => $hidden])->assertNotFound();
        }
        $this->deleteJson(route('profile.sessions.destroy'), ['session_reference' => 'invalid'])->assertUnprocessable();
        $this->delete(route('profile.sessions.destroy'), ['session_reference' => $reference])->assertRedirect(route('profile.security'));
        $this->get(route('profile.security'))->assertOk()->assertDontSee($reference);
        $this->delete(route('profile.sessions.destroy'), ['session_reference' => $reference])->assertNotFound();
        $this->assertDatabaseMissing('sessions', ['id' => $remote]);
        $this->assertDatabaseHas('sessions', ['id' => $current, 'user_id' => $owner->id]);
        $this->assertDatabaseHas('sessions', ['id' => $foreign, 'user_id' => $other->id]);
        $this->assertDatabaseHas('sessions', ['id' => $expired, 'user_id' => $owner->id]);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $owner->id, 'action' => 'user.session-revoked', 'changes' => null]);
    }

    public function test_preference_restore_keeps_user_and_subscription_rows_and_other_owners_preferences(): void
    {
        $owner = User::factory()->create(['status'=>'active', 'locale'=>'en', 'timezone'=>'UTC', 'currency'=>'GBP']);
        $other = User::factory()->create(['status'=>'active']);
        $category = ExpenseCategory::create(['user_id'=>$owner->id, 'name'=>'QA']);
        $subscription = new Subscription(['expense_category_id'=>$category->id, 'name'=>'A QA', 'currency'=>'GBP', 'amount_minor'=>1800,
            'start_date'=>now()->toDateString(), 'anchor_date'=>now()->toDateString(), 'frequency_unit'=>'month',
            'frequency_interval'=>1, 'status'=>'active', 'auto_renew'=>true]);
        $subscription->user_id = $owner->id;
        $subscription->save();
        DB::table('subscription_alert_settings')->insert(['subscription_id'=>$subscription->id, 'enabled'=>true, 'days'=>'[15]']);

        $this->actingAs($other)->withSession(['auth_version'=>0]);
        $this->put(route('inbox.settings.save'), ['web'=>0, 'days'=>[30]])->assertRedirect();
        $this->patch(route('inbox.subscription.toggle', $subscription), ['enabled'=>0])->assertForbidden();

        $this->actingAs($owner)->withSession(['auth_version'=>0, 'locale'=>'en']);
        $this->get(route('inbox.settings'))->assertOk()->assertSee('A QA');
        $this->put(route('inbox.settings.save'), ['web'=>0, 'email'=>1, 'days'=>[15]])->assertRedirect();
        $this->patch(route('inbox.subscription.toggle', $subscription), ['enabled'=>0])->assertRedirect();
        $before = $owner->getRawOriginal();
        $this->post(route('profile.preferences.reset'))->assertRedirect(route('profile.edit'));
        $this->post(route('profile.preferences.reset'))->assertRedirect(route('profile.edit'));
        $this->get(route('profile.edit'))->assertOk()->assertSee('Preferencias iniciales');
        $after = $owner->fresh()->getRawOriginal();
        foreach (['id','name','email','email_verified_at','password','auth_version','rank','status'] as $name) {
            $this->assertSame($before[$name], $after[$name]);
        }
        $this->assertSame(['es','Europe/Madrid','EUR'], [$after['locale'],$after['timezone'],$after['currency']]);
        $this->assertSame([true,false,[7,3,1,0]], array_values(array_intersect_key(app(AlertPreferences::class)->forUser($owner), array_flip(['web','email','days']))));
        $this->assertSame([30], app(AlertPreferences::class)->forUser($other)['days']);
        $this->assertSame(['enabled'=>false, 'days'=>[15]], app(AlertPreferences::class)->forSubscription($subscription));
        $this->assertDatabaseHas('subscriptions', ['id'=>$subscription->id, 'amount_minor'=>1800]);
    }

    public function test_profile_requires_an_active_account_and_file_sessions_only_offer_logout(): void
    {
        $this->get(route('profile.security'))->assertRedirect(route('login'));
        $this->post(route('profile.preferences.reset'))->assertRedirect(route('login'));
        $pending = User::factory()->create(['status'=>'pending_approval']);
        $this->actingAs($pending)->withSession(['auth_version'=>0]);
        $this->get(route('profile.security'))->assertRedirect(route('account.status'));
        $this->delete(route('profile.sessions.destroy'))->assertRedirect(route('account.status'));
        $this->post(route('profile.preferences.reset'))->assertRedirect(route('account.status'));

        $this->actingAs(User::factory()->create(['status'=>'active','locale'=>'en']))->withSession(['auth_version'=>0]);
        $this->get(route('profile.security'))->assertOk()->assertSee('You can only sign out of the current session');
        $this->delete(route('profile.sessions.destroy'))->assertNotFound();
    }

    private function device(User $owner, string $agent, ?int $activity = null, ?string $id = null): string
    {
        $id ??= str()->random(40);
        DB::table('sessions')->insert(['id'=>$id, 'user_id'=>$owner->id, 'payload'=>'', 'user_agent'=>$agent,
            'last_activity'=>$activity ?? now()->timestamp, 'ip_address'=>'127.0.0.99']);

        return $id;
    }

    private function reference(User $owner, string $id): string
    {
        return hash_hmac('sha256', "profile-session:{$owner->id}:{$id}", config('app.key'));
    }
}
