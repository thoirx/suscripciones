<?php

/* Nota de aprendizaje. Comprueba ventanas y rechazos con reloj controlado. */

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AccountCode;
use App\Services\AccountCodes;
use App\Services\IdentityLimits;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Comprueba ventanas con reloj controlado sobre las tablas de caché del motor en prueba. */
class IdentityLimitsTest extends TestCase
{
    use RefreshDatabase;

    public static function ipWindows(): array
    {
        return [
            ['login', 30, 900], ['register', 10, 3600], ['reset-mail', 20, 3600],
            ['verify-mail', 20, 3600], ['reset-code', 30, 900], ['verify-code', 30, 900],
        ];
    }

    #[DataProvider('ipWindows')]
    public function test_ip_window_is_fixed_and_independent(string $operation, int $max, int $seconds): void
    {
        $limit = app(IdentityLimits::class);
        $this->freezeSecond();
        for ($i = 0; $i < $max; $i++) {
            $limit->ip($operation, '192.0.2.1');
        }
        $this->limited(fn () => $limit->ip($operation, '192.0.2.1'), $seconds);
        $limit->ip($operation, '192.0.2.2');
        $this->travel($seconds - 1)->seconds();
        $this->limited(fn () => $limit->ip($operation, '192.0.2.1'), 1);
        $this->travel(1)->seconds();
        $limit->ip($operation, '192.0.2.1');
    }

    public function test_valid_identifiers_are_limited_collectively_across_origins(): void
    {
        $this->freezeSecond();
        $one = User::factory()->create(['email' => 'present@example.test']);
        $other = User::factory()->create(['email' => 'second@example.test']);
        foreach ([$one->email, 'missing@example.test'] as $email) {
            for ($i = 1; $i <= 5; $i++) {
                $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.$i"])
                    ->postJson('/login', ['email' => strtoupper($email), 'password' => 'synthetic-wrong'])->assertUnprocessable();
            }
            $this->postJson('/login', ['email' => $email, 'password' => 'password'])
                ->assertTooManyRequests()->assertHeader('Retry-After', '900')->assertHeaderMissing('X-RateLimit-Remaining');
        }
        $this->post('/login', ['email' => $other->email, 'password' => 'password'])->assertRedirect();
        $this->post('/logout')->assertRedirect();
        $this->travel(900)->seconds();
        $this->post('/login', ['email' => $one->email, 'password' => 'password'])->assertRedirect();
    }

    public function test_the_provider_resolves_collation_equivalents_to_one_password_budget(): void
    {
        // SQLite cubre los otros controles. Esta equivalencia se comprueba en el motor objetivo.
        if (DB::connection()->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('La equivalencia de colación requiere MariaDB.');
        }
        $column = DB::selectOne("SELECT COLLATION_NAME AS collation_name FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'email'");
        $this->assertSame('utf8mb4_unicode_ci', $column->collation_name);
        $this->freezeSecond();
        $first = 'cuota-cafe@example.test';
        $second = 'cuota-café@example.test';
        $owner = User::factory()->create(['email' => $first, 'status' => 'active']);
        $provider = \Mockery::mock(EloquentUserProvider::class, [app('hash'), User::class])->makePartial();
        Auth::guard()->setProvider($provider);
        $this->assertSame($owner->id, $provider->retrieveByCredentials(['email' => $second])->id);
        // La sexta solicitud se rechaza antes del hashing, aunque presente la contraseña correcta.
        $provider->shouldReceive('validateCredentials')->times(6)->passthru();
        foreach ([$first, $second, $first, $second, $first] as $i => $email) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.($i + 1)])
                ->postJson('/login', ['email' => $email, 'password' => 'synthetic-wrong'])->assertUnprocessable();
        }
        $this->postJson('/login', ['email' => $second, 'password' => 'password'])->assertTooManyRequests()
            ->assertHeader('Retry-After', '900')->assertHeaderMissing('X-RateLimit-Remaining');
        $this->assertGuest();
        $this->travel(900)->seconds();
        $this->post('/login', ['email' => $second, 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($owner);
    }

    public function test_public_password_failures_have_the_same_response_with_or_without_a_holder(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->create(['status' => 'active']);
        $cases = [];
        foreach ([$owner->email, 'unknown-holder@example.test'] as $email) {
            for ($i = 0; $i < 6; $i++) {
                $response = $this->postJson('/login', ['email' => $email, 'password' => 'synthetic-wrong']);
                $response->assertStatus($i < 5 ? 422 : 429);
                $cases[$email][] = [$response->json(), $response->headers->get('Retry-After')];
            }
        }
        $this->assertSame(...array_values($cases));
        $this->assertGuest();
    }

    public function test_registration_email_window_and_password_state_are_independent(): void
    {
        Notification::fake();
        $this->freezeSecond();
        $owner = User::factory()->create(['status' => 'suspended']);
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/login', ['email' => $owner->email, 'password' => 'password'])->assertUnprocessable();
        }
        foreach (range(1, 3) as $source) {
            $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.$source"])
                ->postJson('/register', ['email' => 'same@example.test'])->assertUnprocessable();
        }
        $this->postJson('/register', ['email' => 'SAME@example.test'])->assertTooManyRequests()->assertHeader('Retry-After', '3600');
        $this->travel(3600)->seconds();
        $this->postJson('/register', ['email' => 'same@example.test'])->assertUnprocessable();
        Notification::assertNothingSent();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_success_clears_password_failures_without_restoring_ip_quota(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->create(['status' => 'active']);
        $wrong = ['email' => $owner->email, 'password' => 'synthetic-wrong'];
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.9']);
        $limits = app(IdentityLimits::class);
        for ($i = 0; $i < 25; $i++) {
            $limits->ip('login', '192.0.2.9');
        }
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/login', $wrong)->assertUnprocessable();
        }
        $this->post('/login', ['email' => $owner->email, 'password' => 'password'])->assertRedirect();
        $this->post('/logout')->assertRedirect();
        $this->postJson('/login', $wrong)->assertTooManyRequests();
        // El segundo origen tiene cupo IP y encuentra reiniciado solo el contador de fallos.
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/login', $wrong)->assertUnprocessable();
        }
        $this->postJson('/login', $wrong)->assertTooManyRequests();
    }

    public function test_automatic_verification_and_resend_use_one_ip_window(): void
    {
        $this->freezeSecond();
        Notification::fake();
        $limits = app(IdentityLimits::class);
        for ($i = 0; $i < 20; $i++) {
            $limits->ip('verify-mail', '192.0.2.24');
        }
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.24']);
        $this->post('/register', ['name' => 'Initial Synthetic Fixture', 'email' => 'initial@example.test',
            'password' => 'synthetic-password', 'password_confirmation' => 'synthetic-password'])->assertRedirect('/login');
        $owner = User::where('email', 'initial@example.test')->sole();
        $this->assertFalse($owner->hasVerifiedEmail());
        $this->assertDatabaseCount('account_codes', 0);
        Notification::assertNothingSent();
        $this->actingAs($owner)->withSession(['auth_version' => 0])->post('/verify-email/resend')->assertTooManyRequests();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.25'])->post('/verify-email/resend')->assertRedirect('/account/status');
        Notification::assertSentToTimes($owner, AccountCode::class, 1);
    }

    public function test_mail_spacing_and_hourly_budgets_are_separate_for_each_purpose(): void
    {
        $this->freezeSecond();
        $limit = app(IdentityLimits::class);
        $email = 'destination@example.test';
        foreach ([AccountCodes::RESET, AccountCodes::VERIFY] as $purpose) {
            $limit->mail($purpose, $email);
            $this->travel(59)->seconds();
            $this->limited(fn () => $limit->mail($purpose, $email), 1);
            $this->travel(1)->seconds();
            $limit->mail($purpose, $email);
            $this->travel(60)->seconds();
            $limit->mail($purpose, $email);
            $this->travel(60)->seconds();
            $this->limited(fn () => $limit->mail($purpose, $email), 3420);
            $this->travel(3420)->seconds();
            $limit->mail($purpose, $email);
        }
    }

    public function test_quota_store_failure_stops_registration_with_generic_response(): void
    {
        Notification::fake();
        config(['identity.store' => 'unavailable-fixture']);
        $this->postJson('/register', ['email' => 'fixture@example.test'])->assertServiceUnavailable()
            ->assertHeader('Retry-After', '5')->assertDontSee('unavailable-fixture');
        $this->assertDatabaseCount('users', 0);
        Notification::assertNothingSent();
    }

    public function test_resending_preserves_ten_failures_and_recovery_stays_neutral(): void
    {
        $this->freezeSecond();
        Notification::fake();
        $owner = User::factory()->create(['status' => 'active']);
        $codes = app(AccountCodes::class);
        $bad = str_repeat('a', 32);
        // Dos emisiones distintas comparten el acumulado, aunque la fila de código se sustituya.
        for ($round = 0; $round < 2; $round++) {
            $codes->requestReset($owner->email);
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $this->assertFalse($codes->reset($owner->email, $bad, 'new-synthetic-password'));
            }
            $this->assertDatabaseHas('account_codes', ['user_id' => $owner->id, 'purpose' => 'reset', 'attempts' => 5]);
            $this->travel(60)->seconds();
        }
        $this->post('/forgot-password', ['email' => $owner->email])->assertRedirect('/forgot-password')
            ->assertSessionHas('status', __('account.reset_requested'));
        $this->post('/forgot-password', ['email' => $owner->email])->assertRedirect('/forgot-password')
            ->assertSessionHas('status', __('account.reset_requested'));
        $this->post('/forgot-password', ['email' => 'missing@example.test'])->assertRedirect('/forgot-password')
            ->assertSessionHas('status', __('account.reset_requested'));
        Notification::assertSentToTimes($owner, AccountCode::class, 3);
        $valid = Notification::sent($owner, AccountCode::class)->last()->code;
        $this->limited(fn () => $codes->reset($owner->email, $valid, 'new-synthetic-password'), 3480);
        $this->assertSame(0, $owner->fresh()->auth_version);
        $this->travel(3480)->seconds();
        $codes->requestReset($owner->email);
        $new = Notification::sent($owner, AccountCode::class)->last()->code;
        $this->assertTrue($codes->reset($owner->email, $new, 'new-synthetic-password'));
        $this->assertSame(1, $owner->fresh()->auth_version);
    }

    public function test_only_an_explicit_trusted_proxy_can_supply_forwarded_ip(): void
    {
        $server = ['REMOTE_ADDR' => '192.0.2.9', 'HTTP_X_FORWARDED_FOR' => '198.51.100.8'];
        $request = \Illuminate\Http\Request::create('/', server: $server);
        $this->assertSame('192.0.2.9', $request->ip());
        $original = $request::getTrustedProxies();
        $headers = $request::getTrustedHeaderSet();
        try {
            $request::setTrustedProxies(['192.0.2.9'], $request::HEADER_X_FORWARDED_FOR);
            $this->assertSame('198.51.100.8', $request->ip());
        } finally {
            $request::setTrustedProxies($original, $headers);
        }
    }

    private function limited(callable $attempt, int $seconds): void
    {
        try {
            $attempt();
            $this->fail('Se admitió una solicitud fuera de cuota.');
        } catch (HttpException $error) {
            $this->assertSame(429, $error->getStatusCode());
            $this->assertSame(['Retry-After' => (string) $seconds], $error->getHeaders());
        }
    }
}
