<?php

namespace Tests\Feature;

use App\Models\User;
use App\Http\Middleware\VerifyTurnstile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class TurnstileTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.turnstile' => [
            'enabled' => true, 'mode' => 'live', 'site_key' => 'fixture-public',
            'secret_key' => 'fixture-private', 'hostname' => '127.0.0.1',
        ]]);
    }

    public function test_all_public_posts_require_a_token_before_business_effects(): void
    {
        Notification::fake();
        Http::fake();
        foreach (['/register', '/login', '/forgot-password', '/reset-password'] as $path) {
            $this->postJson($path, ['email' => 'fixture@example.test'])->assertUnprocessable()
                ->assertJsonValidationErrors('cf-turnstile-response');
        }
        Http::assertNothingSent();
        Notification::assertNothingSent();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->assertGuest();
    }

    public function test_siteverify_validates_action_host_and_failure_before_registering(): void
    {
        Notification::fake();
        Http::fake([self::API => Http::sequence()
            ->push(['success' => false, 'error-codes' => ['invalid-input-response']])
            ->push(['success' => false, 'error-codes' => ['timeout-or-duplicate']])
            ->push(['success' => true, 'hostname' => 'other.example.test', 'action' => 'register'])
            ->push(['success' => true, 'hostname' => '127.0.0.1', 'action' => 'login'])
            ->push(['success' => true])
            ->push(['success' => true, 'hostname' => '127.0.0.1', 'action' => 'register'])]);
        $fields = ['name' => 'Fixture', 'email' => 'fixture@example.test',
            'password' => 'Synthetic!12345', 'password_confirmation' => 'Synthetic!12345'];
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/register', $fields + ['cf-turnstile-response' => "challenge-$i"])
                ->assertUnprocessable()->assertJsonValidationErrors('cf-turnstile-response');
            $this->assertDatabaseCount('users', 0);
        }
        $this->post('/register', $fields + ['cf-turnstile-response' => 'new-challenge'])->assertRedirect('/login');
        $this->assertDatabaseHas('users', ['email' => $fields['email']]);
    }

    public function test_network_error_retries_without_flashing_turnstile_or_reset_token(): void
    {
        Http::fake([self::API => Http::failedConnection()]);
        $this->from('/reset-password/fixture')->post('/reset-password', [
            'email' => 'fixture@example.test', 'cf-turnstile-response' => 'fixture-response',
            'token' => 'fixture-secret', 'password' => 'Synthetic!12345',
        ])->assertRedirect('/reset-password/fixture')->assertSessionHasErrors('cf-turnstile-response')
            ->assertSessionMissing('_old_input.cf-turnstile-response')->assertSessionMissing('_old_input.token')
            ->assertSessionMissing('_old_input.password');
    }

    public function test_timeout_and_provider_outage_block_reset_mail_until_a_valid_retry(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'recovery-fixture@example.test']);
        $attempts = 0;
        Http::fake(function () use (&$attempts) {
            return match (++$attempts) {
                1 => throw new ConnectionException('Synthetic timeout'),
                2 => Http::response(['success' => false], 503),
                default => Http::response(['success' => true, 'hostname' => '127.0.0.1', 'action' => 'forgot']),
            };
        });

        foreach ([1, 2] as $attempt) {
            $this->postJson('/forgot-password', [
                'email' => 'recovery-fixture@example.test', 'cf-turnstile-response' => "challenge-$attempt",
            ])->assertUnprocessable()->assertJsonValidationErrors('cf-turnstile-response');
            $this->assertDatabaseCount('password_reset_tokens', 0);
            Notification::assertNothingSent();
        }
        $this->post('/forgot-password', [
            'email' => 'recovery-fixture@example.test', 'cf-turnstile-response' => 'valid-retry',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('password_reset_tokens', 1);
        Notification::assertCount(1);
    }

    public function test_production_cannot_disable_turnstile_or_use_official_test_keys(): void
    {
        $this->app->instance('env', 'production');
        config(['services.turnstile.enabled' => false, 'services.turnstile.mode' => 'test',
            'services.turnstile.site_key' => VerifyTurnstile::TEST_SITE,
            'services.turnstile.secret_key' => VerifyTurnstile::TEST_SECRET]);
        try {
            $this->assertTrue(VerifyTurnstile::enabled());
            $this->assertNull(VerifyTurnstile::siteKey());
            config(['services.turnstile.mode' => 'live']);
            $this->assertNull(VerifyTurnstile::siteKey());
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_provider_test_response_is_accepted_in_explicit_local_mode(): void
    {
        config(['services.turnstile.mode' => 'test',
            'services.turnstile.site_key' => VerifyTurnstile::TEST_SITE,
            'services.turnstile.secret_key' => VerifyTurnstile::TEST_SECRET]);
        Http::fake([self::API => Http::response(['success' => true, 'hostname' => 'example.com'])]);
        $owner = User::factory()->create(['status' => 'active']);
        $this->post('/login', ['email' => $owner->email, 'password' => 'password',
            'cf-turnstile-response' => 'XXXX.DUMMY.TOKEN.XXXX'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($owner);
    }
}
