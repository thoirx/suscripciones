<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PublicRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'synthetic-registration-secret';

    public function test_new_and_existing_addresses_get_the_same_public_result_in_both_languages(): void
    {
        Notification::fake();

        foreach (['es', 'en'] as $locale) {
            $existing = User::factory()->create();
            $existing->forceFill(['status' => 'active', 'rank' => 'premium', 'approved_at' => now()])->save();
            $before = $existing->fresh()->getAttributes();
            $newAddress = "registration-$locale@example.test";
            app()->setLocale($locale);
            $expected = __('account.registration_received');
            $this->withSession(['locale' => $locale, 'session_probe' => 'persist']);

            foreach ([$newAddress, $existing->email, strtoupper($newAddress)] as $email) {
                $this->post('/register', $this->fields($email))
                    ->assertStatus(302)->assertRedirect('/login')
                    ->assertSessionHas('status', $expected)
                    ->assertSessionHas('locale', $locale)
                    ->assertSessionHas('session_probe', 'persist')
                    ->assertSessionMissing('auth_version')->assertSessionHasNoErrors();
                $this->assertGuest();
                $this->get('/login')->assertOk()->assertSee($expected)->assertSee('lang="'.$locale.'"', false);
            }

            $new = User::where('email', $newAddress)->sole();
            $this->assertSame('pending_verification', $new->status->value);
            $this->assertSame($locale, $new->locale);
            $this->assertNull($new->email_verified_at);
            $this->assertSame($before, $existing->fresh()->getAttributes());
            Notification::assertSentToTimes($new, VerifyEmail::class, 1);
            Notification::assertNotSentTo($existing, VerifyEmail::class);
        }
    }

    public function test_other_validation_and_registration_throttle_remain_effective(): void
    {
        Notification::fake();

        $this->post('/register', ['email' => 'not-an-email'])
            ->assertSessionHasErrors(['email', 'name', 'password']);
        for ($i = 1; $i <= 5; $i++) {
            $this->post('/register', $this->fields('rate@example.test'))->assertRedirect('/login');
        }
        $this->post('/register', $this->fields('limited@example.test'))->assertTooManyRequests();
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
