<?php

/* Nota de aprendizaje. Comprueba vigencia, aislamiento, transporte y canje de códigos. */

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

    public function test_all_identity_forms_share_the_http_policy_and_code_pages_keep_private_headers(): void
    {
        // La política se emite por HTTP para cubrir también frame-ancestors.
        $original = null;
        foreach (['/login', '/register', '/forgot-password', '/reset-password'] as $path) {
            $response = $this->get($path)->assertOk()->assertDontSee('http-equiv="Content-Security-Policy"', false);
            $header = $response->headers->all('Content-Security-Policy');
            $this->assertCount(1, $header);
            $original ??= $header[0];
            $this->assertSame($original, $header[0]);
            if ($path === '/reset-password') {
                $response->assertHeader('Referrer-Policy', 'no-referrer');
                $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            }
        }
        foreach (["script-src 'self'", "frame-src 'none'", "frame-ancestors 'none'", "form-action 'self'"] as $directive) {
            $this->assertContains($directive, explode('; ', $original));
        }
        $this->assertStringNotContainsString('unsafe-inline', $original);
        $response = $this->asAccount(User::factory()->unverified()->create())->get('/verify-email')->assertOk()
            ->assertHeader('Content-Security-Policy', $original)->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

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
        $this->freezeSecond();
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
        $this->post('/verify-email/resend')->assertTooManyRequests()->assertHeader('Retry-After', '60');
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
                ->post('/forgot-password', ['email' => $email])->assertRedirect('/forgot-password')
                ->assertSessionHas('status', __('account.reset_requested'));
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
            foreach (['/forgot-password', '/reset-password'] as $path) {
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

    public function test_generic_form_redeems_only_in_post_and_calls_no_external_http(): void
    {
        // El correo se captura en memoria y se comprueba que no hay HTTP saliente.
        Http::preventStrayRequests();
        Http::fake();
        Notification::fake();
        $alice = User::factory()->create();
        $this->post('/forgot-password', ['email' => $alice->email])->assertRedirect();
        $code = $this->code($alice, 'reset');
        $this->get('/reset-password')->assertOk()->assertSee('name="account_code"', false)
            ->assertDontSee('challenges.cloudflare.com')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->post('/reset-password/challenge')->assertNotFound();
        $this->assertSame(0, $alice->fresh()->auth_version);
        $this->post('/reset-password', $this->resetForm($alice->email, $code))->assertRedirect('/login');
        Http::assertNothingSent();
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
