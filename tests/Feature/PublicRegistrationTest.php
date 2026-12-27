<?php

/* Nota de aprendizaje. Comprueba duplicados autorizados, repoblado selectivo y rechazo al agotar la cuota. */

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AccountCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PublicRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'synthetic-registration-secret';

    public function test_registered_name_and_email_show_distinct_inline_errors_in_both_languages(): void
    {
        Notification::fake();
        $existing = User::factory()->create(['name' => 'Reserved Fixture']);
        $before = $existing->fresh()->getAttributes();

        foreach (['es', 'en'] as $locale) {
            app()->setLocale($locale);
            $this->withSession(['locale' => $locale, 'session_probe' => 'persist']);

            $payload = $this->fields(strtoupper($existing->email));
            $payload['name'] = '  RESERVED FIXTURE  ';
            $payload['password_confirmation'] = 'different-synthetic-value';

            $this->post('/register', $payload)
                ->assertRedirect('/register')
                ->assertSessionHasErrors([
                    'name' => __('feedback.name_taken'),
                    'email' => __('feedback.email_taken'),
                    'password_confirmation',
                ])
                ->assertSessionHas('locale', $locale)
                ->assertSessionHas('session_probe', 'persist')
                ->assertSessionMissing('auth_version');

            $this->get('/register')
                ->assertOk()
                ->assertSee('lang="'.$locale.'"', false)
                ->assertSee('href="#name" data-feedback-link', false)
                ->assertSee('href="#email" data-feedback-link', false)
                ->assertSee(__('feedback.name_taken'))
                ->assertSee(__('feedback.email_taken'))
                ->assertDontSee(self::PASSWORD)
                ->assertDontSee('different-synthetic-value');

            $this->assertGuest();
        }

        $this->assertDatabaseCount('users', 1);
        $this->assertSame($before, $existing->fresh()->getAttributes());
        Notification::assertNothingSent();
    }

    public function test_duplicate_fields_independently_block_registration_but_available_values_can_register(): void
    {
        Notification::fake();
        $existing = User::factory()->create(['name' => 'Reserved Fixture']);
        $available = $this->fields('available@example.test');

        $this->postJson('/register', array_replace($available, ['name' => 'RESERVED FIXTURE']))
            ->assertUnprocessable()->assertJsonValidationErrors('name')->assertJsonMissingValidationErrors('email');
        $this->postJson('/register', array_replace($available, ['email' => strtoupper($existing->email)]))
            ->assertUnprocessable()->assertJsonValidationErrors('email')->assertJsonMissingValidationErrors('name');
        $this->assertDatabaseCount('users', 1);
        Notification::assertNothingSent();

        $this->post('/register', $available)
            ->assertRedirect('/login')
            ->assertSessionHas('status', __('account.registration_received'))
            ->assertSessionHasNoErrors();

        $new = User::where('email', $available['email'])->sole();
        $this->assertSame('pending_verification', $new->status->value);
        $this->assertNull($new->email_verified_at);
        $this->assertGuest();
        Notification::assertSentToTimes($new, AccountCode::class, 1);
        Notification::assertNotSentTo($existing, AccountCode::class);
    }

    public function test_other_validation_and_registration_throttle_remain_effective(): void
    {
        Notification::fake();

        $this->post('/register', ['email' => 'not-an-email'])
            ->assertSessionHasErrors(['email', 'name', 'password']);
        $fields = $this->fields('rate@example.test');
        $this->post('/register', $fields)->assertRedirect('/login');
        for ($i = 1; $i <= 2; $i++) {
            $this->post('/register', $fields)->assertRedirect('/register')->assertSessionHasErrors(['name', 'email']);
        }
        // El límite del correo no impide que otra persona use la misma red.
        $this->post('/register', $fields)->assertTooManyRequests();
        $this->assertDatabaseCount('users', 1);
        $this->assertGuest();
        Notification::assertCount(1);
    }

    private function fields(string $email): array
    {
        return [
            'name' => 'Synthetic',
            'email' => $email,
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ];
    }
}
