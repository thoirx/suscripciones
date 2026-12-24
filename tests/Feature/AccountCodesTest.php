<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AccountCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccountCodesTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_PASSWORD = 'new-synthetic-password';

    public function test_mail_logging_and_failover_cannot_receive_account_codes(): void
    {
        Notification::fake();
        $alice = User::factory()->unverified()->create();
        Log::shouldReceive('warning')->with('Account code delivery transport is disabled.', ['purpose' => 'verify'])->twice();
        foreach (['log', 'failover'] as $mailer) {
            config(['mail.default' => $mailer]);
            $alice->sendEmailVerificationNotification();
        }
        Notification::assertNothingSent();
        $this->assertDatabaseCount('account_codes', 0);
    }

    public function test_resend_expiry_purpose_and_holder_for_verification(): void
    {
        Notification::fake();
        $alice = User::factory()->unverified()->create();
        $bob = User::factory()->unverified()->create();
        $alice->sendEmailVerificationNotification();
        $first = $this->code($alice, 'verify');
        $this->post('/forgot-password', ['email' => $alice->email])->assertRedirect('/forgot-password');
        $reset = $this->code($alice, 'reset');
        $this->assertNotContains($first, DB::table('account_codes')->pluck('digest'));

        $this->asAccount($bob)->post('/verify-email', ['account_code' => $first])->assertSessionHasErrors('account_code');
        $this->assertFalse($bob->fresh()->hasVerifiedEmail());
        $this->asAccount($alice)->post('/verify-email', ['account_code' => $reset])->assertSessionHasErrors('account_code');
        $this->post('/verify-email/resend')->assertRedirect('/account/status');
        Notification::assertSentToTimes($alice, AccountCode::class, 2);

        $this->travel(61)->seconds();
        $this->post('/verify-email/resend')->assertRedirect('/account/status');
        $replacement = $this->code($alice, 'verify');
        $this->assertNotSame($first, $replacement);
        $this->post('/verify-email', ['account_code' => $first])->assertSessionHasErrors('account_code');

        $this->travel(30)->minutes();
        $this->post('/verify-email', ['account_code' => $replacement])->assertSessionHasErrors('account_code');
        $this->assertFalse($alice->fresh()->hasVerifiedEmail());
        $this->post('/verify-email/resend')->assertRedirect('/account/status');
        $this->post('/verify-email', ['account_code' => $this->code($alice, 'verify')])->assertRedirect('/account/status');
        $this->assertTrue($alice->fresh()->hasVerifiedEmail());
    }

    public function test_old_code_and_sessions_stop_working_after_email_change_or_reset(): void
    {
        Notification::fake();
        $alice = User::factory()->create(['status' => 'active']);
        $bob = User::factory()->create(['status' => 'active']);
        $this->post('/forgot-password', ['email' => $alice->email])->assertRedirect('/forgot-password');
        $before = $this->code($alice, 'reset');
        $oldAddress = $alice->email;
        $this->asAccount($alice)->patch('/profile', [
            'name' => $alice->name, 'email' => 'moved@example.test', 'current_password' => 'password',
            'currency' => 'EUR', 'timezone' => 'Europe/Madrid',
        ])->assertRedirect('/account/status');
        $alice->refresh();
        $this->assertDatabaseMissing('account_codes', ['user_id' => $alice->id, 'purpose' => 'reset']);
        $this->post('/logout')->assertRedirect('/');
        foreach ([$oldAddress, $bob->email, $alice->email] as $email) {
            $this->post('/reset-password', $this->resetForm($email, $before))->assertSessionHasErrors('account_code')
                ->assertSessionMissing('_old_input');
        }

        $this->post('/forgot-password', ['email' => $alice->email])->assertRedirect();
        $new = $this->code($alice, 'reset');
        $this->post('/reset-password', $this->resetForm($alice->email, $new))->assertRedirect('/login');
        $this->assertSame(2, $alice->fresh()->auth_version);
        $this->assertNull($alice->fresh()->remember_token);
        $this->actingAs($alice)->withSession(['auth_version' => 1])->get('/account/status')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertSame(0, $bob->fresh()->auth_version);
    }

    public function test_bucket_limits_ignore_account_existence_and_live_code_exhaustion_is_atomic(): void
    {
        Notification::fake();
        $alice = User::factory()->create();
        foreach ([$alice->email, 'missing@example.test'] as $email) {
            foreach (range(1, 5) as $i) {
                $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.$i"])
                    ->post('/forgot-password', ['email' => strtoupper($email)])
                    ->assertRedirect('/forgot-password')->assertSessionHas('status', __('account.reset_requested'));
            }
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.50'])
                ->post('/forgot-password', ['email' => $email])->assertTooManyRequests();
        }
        Notification::assertCount(1);
        $code = $this->code($alice, 'reset');
        foreach (range(1, 5) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.$i"])
                ->post('/reset-password', $this->resetForm($alice->email, str_repeat('1', 32)))->assertSessionHasErrors('account_code');
        }
        $this->post('/reset-password', $this->resetForm($alice->email, $code))->assertSessionHasErrors('account_code');
        $this->assertDatabaseHas('account_codes', ['user_id' => $alice->id, 'attempts' => 5, 'consumed_at' => null]);
    }

    public function test_sensitive_fields_are_accepted_only_in_the_body_and_old_links_are_gone(): void
    {
        Notification::fake();
        $alice = User::factory()->unverified()->create();
        $alice->sendEmailVerificationNotification();
        $code = $this->code($alice, 'verify');
        $r = $this->asAccount($alice)->get('/verify-email?account_code='.$code);
        $r->assertOk()->assertDontSee($code)->assertHeader('Referrer-Policy', 'no-referrer')->assertDontSee('challenges.cloudflare.com');
        $this->post('/verify-email?account_code='.$code)->assertSessionHasErrors('account_code')->assertSessionMissing('_old_input');
        $this->get('/verify-email/'.$alice->id.'/old-signature?signature=fixture')->assertNotFound();
        $this->post('/logout');
        $this->post('/forgot-password?email='.$alice->email)->assertSessionHasErrors('email')->assertSessionMissing('_old_input');
        $this->get('/reset-password/old-token?email='.$alice->email)->assertNotFound();
        $this->get('/reset-password?email='.$alice->email)->assertOk()->assertDontSee($alice->email);
        $this->assertFalse($alice->fresh()->hasVerifiedEmail());
    }

    public function test_real_csrf_guard_rejects_all_code_posts_without_a_session_token(): void
    {
        $this->app->instance('env', 'local');
        $user = User::factory()->unverified()->create();
        try {
            foreach (['/forgot-password', '/reset-password/challenge', '/reset-password'] as $path) {
                $this->post($path)->assertStatus(419);
            }
            $this->asAccount($user)->post('/verify-email')->assertStatus(419);
            $this->post('/verify-email/resend')->assertStatus(419);
            $this->assertDatabaseCount('account_codes', 0);
        } finally {
            Auth::forgetGuards();
            $this->app->instance('env', 'testing');
        }
    }

    public function test_turnstile_is_completed_before_showing_the_code_form_and_is_single_submit(): void
    {
        Notification::fake();
        $alice = User::factory()->create();
        $this->post('/forgot-password', ['email' => $alice->email])->assertRedirect();
        $code = $this->code($alice, 'reset');
        $api = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
        Http::preventStrayRequests();
        $hostname = parse_url(config('app.url'), PHP_URL_HOST);
        Http::fake([$api => Http::response(['success' => true, 'hostname' => $hostname, 'action' => 'reset'])]);
        config(['services.turnstile' => [
            'enabled' => true, 'mode' => 'live', 'site_key' => 'fixture-public', 'secret_key' => 'fixture-private', 'hostname' => $hostname,
        ]]);
        $this->get('/reset-password')->assertSee('challenges.cloudflare.com')->assertDontSee('name="account_code"', false);
        $this->post('/reset-password', $this->resetForm($alice->email, $code))->assertRedirect('/reset-password');
        $this->assertSame(0, $alice->fresh()->auth_version);
        $this->post('/reset-password/challenge', ['cf-turnstile-response' => 'fixture-response', 'account_code' => $code])
            ->assertRedirect('/reset-password')->assertSessionHas('password_challenge_until');
        $this->get('/reset-password')->assertOk()->assertSee('name="account_code"', false)
            ->assertDontSee('challenges.cloudflare.com')->assertHeader('Content-Security-Policy', "script-src 'self'; frame-src 'none'; form-action 'self'; base-uri 'self'");
        $this->post('/reset-password', $this->resetForm($alice->email, $code))->assertRedirect('/login')
            ->assertSessionMissing('password_challenge_until');
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === $api && $request->data() === [
            'secret' => 'fixture-private', 'response' => 'fixture-response',
        ]);
    }

    private function code(User $account, string $purpose): string
    {
        return Notification::sent($account, AccountCode::class, fn (AccountCode $mail) => $mail->purpose === $purpose)->last()->code;
    }

    private function asAccount(User $account): static
    {
        return $this->actingAs($account)->withSession(['auth_version' => $account->auth_version]);
    }

    private function resetForm(string $email, string $code): array
    {
        return ['email' => $email, 'account_code' => $code, 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD];
    }
}
