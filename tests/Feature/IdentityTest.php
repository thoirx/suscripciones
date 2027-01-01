<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\Rank;
use App\Models\User;
use App\Notifications\AccountCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class IdentityTest extends TestCase
{
    use RefreshDatabase;

    private const SYNTHETIC_PASSWORD = 'synthetic-only-password';

    public function test_registration_verification_approval_and_login(): void
    {
        Notification::fake();
        $this->withSession(['locale' => 'en'])->post('/register', [
            'name' => 'Cuenta sintética',
            'email' => 'Example@Example.Test',
            'password' => self::SYNTHETIC_PASSWORD,
            'password_confirmation' => self::SYNTHETIC_PASSWORD,
            'rank' => 'sysop', 'status' => 'active', 'auth_version' => 80,
        ])->assertRedirect('/login');
        $this->assertGuest();
        $account = User::query()->where('email', 'example@example.test')->sole();
        $this->assertSame(Rank::User, $account->rank);
        $this->assertSame(AccountStatus::Verification, $account->status);
        $this->assertSame(0, $account->auth_version);
        $this->assertSame('en', $account->locale);
        $code = $this->code($account, 'verify');
        $this->post('/login', ['email' => $account->email, 'password' => self::SYNTHETIC_PASSWORD])->assertRedirect('/account/status');
        $this->get('/profile')->assertRedirect('/account/status');
        $this->get('/verify-email')->assertOk()->assertSee('One-time code');
        $this->assertSame(AccountStatus::Verification, $account->fresh()->status);
        $this->post('/verify-email', ['account_code' => $code])->assertRedirect('/account/status');
        $this->assertSame(AccountStatus::Approval, $account->fresh()->status);
        $this->get('/account/status')->assertSee('Awaiting approval');
        $this->post('/verify-email', ['account_code' => $code])->assertSessionHasErrors('account_code');
        $this->post('/logout')->assertRedirect('/');
        $this->get('/')->assertSee('lang="es"', false);

        $this->asAccount($this->active(Rank::Administrator))->patch('/admin/users/'.$account->id, ['expected_version'=>$account->auth_version, 'action' => 'approve'])
            ->assertRedirect('/admin/users');
        $this->post('/logout');
        $this->post('/login', ['email' => $account->email, 'password' => self::SYNTHETIC_PASSWORD])->assertRedirect('/');
        $this->get('/profile')->assertOk()->assertSee('lang="en"', false);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.approve', 'target_id' => $account->id]);
    }

    public function test_password_reset_expires_and_is_single_use(): void
    {
        Notification::fake();
        $account = $this->active();
        $this->post('/forgot-password', ['email' => 'absent@example.test'])->assertSessionHas('status');
        $this->post('/forgot-password', ['email' => $account->email])->assertSessionHas('status');
        $expired = $this->code($account, 'reset');
        $this->travel(30)->minutes();
        $newPassword = 'replacement-test-password';
        $base = ['email' => $account->email, 'password' => $newPassword, 'password_confirmation' => $newPassword];
        $this->post('/reset-password', $base + ['account_code' => $expired])->assertSessionHasErrors('account_code')
            ->assertSessionMissing('_old_input');

        $this->post('/forgot-password', ['email' => $account->email])->assertRedirect('/forgot-password');
        $code = $this->code($account, 'reset');
        $this->assertNotSame($expired, $code);
        $this->post('/reset-password', $base + ['account_code' => strtoupper($code)])->assertRedirect('/login');
        $this->post('/reset-password', $base + ['account_code' => $code])->assertSessionHasErrors('account_code');
        $this->assertTrue(Hash::check($newPassword, $account->fresh()->password));
        $this->assertSame(1, $account->fresh()->auth_version);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $account->email]);
    }

    public function test_profile_preserves_currency_and_timezone_across_locale_and_revalidates_email(): void
    {
        Notification::fake();
        $account = $this->active();
        $this->asAccount($account)->patch('/profile', [
            'name' => 'Private Name', 'email' => $account->email, 'currency' => 'USD', 'timezone' => 'America/New_York',
            'rank' => 'sysop',
        ])->assertRedirect('/profile');
        $this->post('/locale', ['locale' => 'en']);
        $this->assertDatabaseHas('users', ['id' => $account->id, 'rank' => 'user', 'currency' => 'USD', 'timezone' => 'America/New_York', 'locale' => 'en']);

        $change = ['name' => 'Private Name', 'email' => 'new@example.test', 'currency' => 'USD', 'timezone' => 'America/New_York'];
        $this->patch('/profile', $change)->assertSessionHasErrors('current_password');
        $this->patch('/profile', $change + ['current_password' => self::SYNTHETIC_PASSWORD])->assertRedirect('/account/status');
        $this->assertSame(AccountStatus::Verification, $account->fresh()->status);
        $this->assertFalse($account->fresh()->hasVerifiedEmail());
        $this->assertNotEmpty($this->code($account, 'verify'));
        $this->get('/profile')->assertRedirect('/account/status');
    }

    public function test_rank_permissions_and_revocation_follow_current_database_state(): void
    {
        foreach (Rank::cases() as $rank) {
            $account = $this->active($rank);
            foreach (Rank::SysOp->permissions() as $permission) {
                $this->assertSame(in_array($permission, $rank->permissions(), true), Gate::forUser($account)->allows($permission));
            }
        }
        $moderator = $this->active(Rank::Moderator);
        $admin = $this->active(Rank::Administrator);
        $member = $this->active();
        $this->asAccount($moderator)->get('/admin/users')->assertOk();
        $this->patch('/admin/users/'.$admin->id, ['expected_version'=>$admin->auth_version, 'action' => 'suspend'])->assertForbidden();
        $this->patch('/admin/users/'.$member->id, ['expected_version'=>$member->auth_version, 'action' => 'rank', 'rank' => 'sysop'])->assertForbidden();
        $this->patch('/admin/users/'.$member->id, ['expected_version'=>$member->auth_version, 'action' => 'suspend'])->assertRedirect('/admin/users');

        $this->asAccount($member)->get('/profile')->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/login', ['email' => $member->email, 'password' => self::SYNTHETIC_PASSWORD])->assertSessionHasErrors('email');
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.suspend', 'target_id' => $member->id]);
    }

    public function test_revoked_session_keeps_only_the_language_for_the_next_sign_in(): void
    {
        $member = $this->active();
        $member->forceFill(['locale' => 'en'])->save();
        $this->asAccount($member)->withSession(['private_example' => 'synthetic']);
        $member->increment('auth_version');

        // El idioma ayuda a entender el retorno al login sin conservar datos de la sesión anterior.
        $this->get('/dashboard')->assertRedirect('/login')->assertSessionHas('locale', 'en')
            ->assertSessionMissing('private_example')->assertSessionMissing('auth_version');
        $this->assertGuest();
        $this->get('/login')->assertSee('<html lang="en">', false)->assertSee('Your session ended. Sign in again.');
    }

    public function test_last_sysop_is_protected_and_login_is_throttled(): void
    {
        $sysop = $this->active(Rank::SysOp);
        $this->asAccount($sysop)->patch('/admin/users/'.$sysop->id, ['expected_version'=>$sysop->auth_version, 'action' => 'suspend'])->assertForbidden();
        $this->patch('/profile', [
            'name' => 'Supervisor', 'email' => 'changed@example.test', 'currency' => 'EUR',
            'timezone' => 'Europe/Madrid', 'current_password' => self::SYNTHETIC_PASSWORD,
        ])->assertSessionHasErrors('action');
        $this->post('/logout');

        foreach (range(1, 5) as $attempt) {
            $this->post('/login', ['email' => $sysop->email, 'password' => 'invalid'])->assertSessionHasErrors('email');
        }
        $this->post('/login', ['email' => $sysop->email, 'password' => self::SYNTHETIC_PASSWORD])->assertTooManyRequests();
    }

    public function test_private_command_creates_one_sysop_and_can_authenticate(): void
    {
        $email = 'bootstrap-test@example.test';
        $this->artisan('zanev:sysop-create')
            ->expectsQuestion('Email', $email)
            ->expectsQuestion('Name', 'Synthetic operator')
            ->expectsQuestion('Password (minimum 12 characters)', self::SYNTHETIC_PASSWORD)
            ->expectsQuestion('Confirm password', self::SYNTHETIC_PASSWORD)
            ->assertSuccessful();

        $account = User::query()->where('email', $email)->sole();
        $this->assertSame(Rank::SysOp, $account->rank);
        $this->assertTrue($account->hasVerifiedEmail());
        $this->post('/login', ['email' => $email, 'password' => self::SYNTHETIC_PASSWORD])->assertRedirect('/');
        $this->get('/admin/users')->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.bootstrap-sysop', 'target_id' => $account->id]);
    }

    private function code(User $account, string $purpose): string
    {
        return Notification::sent($account, AccountCode::class, fn (AccountCode $mail) => $mail->purpose === $purpose)->last()->code;
    }

    private function active(Rank $rank = Rank::User): User
    {
        $account = User::factory()->create(['password' => self::SYNTHETIC_PASSWORD]);
        $account->forceFill(['status' => AccountStatus::Active, 'rank' => $rank, 'approved_at' => now()])->save();

        return $account;
    }

    private function asAccount(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth_version' => $user->auth_version]);
    }
}
