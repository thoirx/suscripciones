<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AccountCode;
use App\Services\GlobalSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Comprueba las decisiones cruzadas de dos operadores y el efecto real que conservan los rechazos. */
final class NovaPolicyConfirmationTest extends TestCase
{
    use RefreshDatabase;

    private const INDIVIDUAL = '/admin/approval';
    private const GLOBAL = '/admin/settings';
    private const PASSWORD = 'Synthetic policy QA password';

    public function test_registration_requires_confirmation_and_a_current_review_in_both_editors(): void
    {
        Notification::fake();
        $administrator = $this->account('administrator', 'es');
        $sysop = $this->account('sysop', 'en');
        $settings = $this->globalForm($sysop);
        $summary = $this->individualForm($administrator, 'registration');

        $this->signIn($sysop)->put(self::GLOBAL, $this->changed($settings, 'registration_open', '0'))
            ->assertRedirect(self::GLOBAL);
        $this->assertSame('0', $this->settings()['registration_open']);
        $current = $this->individualForm($administrator, 'registration');
        $this->rejectInvalidIndividual($current, $summary);
        $this->assertSame($this->changed($settings, 'registration_open', '0')['settings'], $this->settings());
        $this->assertCount(1, $this->events());
        $this->guest();
        $this->post('/register', $this->registration('blocked'))->assertForbidden();
        $this->assertDatabaseMissing('users', ['email'=>'blocked@example.test']);
        Notification::assertNothingSent();

        $staleGlobal = $this->globalForm($sysop);
        $this->signIn($administrator)->patch(self::INDIVIDUAL, $current)->assertRedirect('/admin');
        $this->assertSame('1', $this->settings()['registration_open']);
        $freshGlobal = $this->globalForm($sysop);
        $this->rejectInvalidGlobal($this->changed($freshGlobal, 'registration_open', '0'),
            $this->changed($staleGlobal, 'registration_open', '0'));
        $this->assertSame($settings['settings'], $this->settings());
        $this->guest();
        $this->post('/register', $this->registration('reopened'))->assertRedirect('/login');
        $this->assertDatabaseHas('users', ['email'=>'reopened@example.test', 'status'=>'pending_verification']);
        $this->assertEvents('registration.policy', $sysop, $administrator);
    }

    public function test_manual_approval_and_its_historical_entry_require_a_current_confirmed_decision(): void
    {
        Notification::fake();
        $administrator = $this->account('administrator', 'en');
        $sysop = $this->account('sysop', 'es');
        $initialGlobal = $this->globalForm($sysop);
        $summary = $this->individualForm($administrator, 'approval');

        $this->signIn($sysop)->put(self::GLOBAL, $this->changed($initialGlobal, 'manual_approval', '0'))
            ->assertRedirect(self::GLOBAL);
        $this->assertSame('0', $this->settings()['manual_approval']);
        // La vía histórica omite policy y conserva el destino de usuarios.
        $stale = array_diff_key($summary, ['policy'=>1]);
        $fresh = array_diff_key($this->individualForm($administrator, 'approval'), ['policy'=>1]);
        $this->patch(self::INDIVIDUAL, array_diff_key($fresh, ['confirm'=>1]))
            ->assertRedirect('/admin/users')->assertSessionHasErrors('confirm');
        $this->patch(self::INDIVIDUAL, $stale)->assertRedirect('/admin/users')
            ->assertSessionHasErrors('revision');
        $this->get('/admin/users')->assertOk()->assertSee('Open registration: Yes. Manual approval: No.');
        $this->rejectInvalidIndividual($fresh, $stale);
        $this->assertSame($this->changed($initialGlobal, 'manual_approval', '0')['settings'], $this->settings());
        $this->assertCount(1, $this->events());
        $this->assertSame('active', $this->verify('automatic')->status->value);

        $staleGlobal = $this->globalForm($sysop);
        $this->signIn($administrator)->patch(self::INDIVIDUAL, $fresh)->assertRedirect('/admin/users');
        $this->assertSame('1', $this->settings()['manual_approval']);
        $freshGlobal = $this->globalForm($sysop);
        $this->rejectInvalidGlobal($this->changed($freshGlobal, 'manual_approval', '0'),
            $this->changed($staleGlobal, 'manual_approval', '0'));
        $this->assertSame($initialGlobal['settings'], $this->settings());
        $this->assertSame('pending_approval', $this->verify('manual')->status->value);
        $this->assertEvents('approval.policy', $sysop, $administrator);

        // Una confirmación vigente que deja el mismo valor tampoco crea un evento.
        $unchanged = $this->individualForm($administrator, 'approval');
        $this->patch(self::INDIVIDUAL, $unchanged)->assertRedirect('/admin');
        $this->assertCount(2, $this->events());
    }

    private function rejectInvalidIndividual(array $fresh, array $stale): void
    {
        $before = $this->settings();
        $events = $this->events();
        $this->patchJson(self::INDIVIDUAL.'?confirm=1', array_diff_key($fresh, ['confirm'=>1]))
            ->assertUnprocessable()->assertJsonValidationErrors('confirm');
        $this->patchJson(self::INDIVIDUAL.'?revision='.$fresh['revision'], array_diff_key($fresh, ['revision'=>1]))
            ->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->patchJson(self::INDIVIDUAL, array_replace($fresh, ['confirm'=>false]))
            ->assertUnprocessable()->assertJsonValidationErrors('confirm');
        $this->patchJson(self::INDIVIDUAL, $stale)->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->assertSame($before, $this->settings());
        $this->assertSame($events, $this->events());
    }

    private function rejectInvalidGlobal(array $fresh, array $stale): void
    {
        $before = $this->settings();
        $events = $this->events();
        $this->putJson(self::GLOBAL.'?confirm=1', array_diff_key($fresh, ['confirm'=>1]))
            ->assertUnprocessable()->assertJsonValidationErrors('confirm');
        $this->putJson(self::GLOBAL.'?revision='.$fresh['revision'], array_diff_key($fresh, ['revision'=>1]))
            ->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->putJson(self::GLOBAL, $stale)->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->assertSame($before, $this->settings());
        $this->assertSame($events, $this->events());
    }

    private function settings(): array
    {
        return app(GlobalSettings::class)->snapshot();
    }

    private function individualForm(User $operator, string $policy): array
    {
        $page = $this->signIn($operator)->get('/admin')->assertOk()
            ->assertSee('id="adm-policy-confirm-'.$policy.'" name="confirm" value="1" required', false);
        $this->get(self::GLOBAL)->assertForbidden();

        return ['policy'=>$policy, 'enabled'=>1, 'confirm'=>1, 'revision'=>$page->viewData('policyRevision')];
    }

    private function globalForm(User $operator): array
    {
        $page = $this->signIn($operator)->get(self::GLOBAL)->assertOk();

        return ['settings'=>$page->viewData('current'), 'revision'=>$page->viewData('revision'), 'confirm'=>1, 'operation'=>'save'];
    }

    private function changed(array $form, string $key, string $new): array
    {
        $form['settings'][$key] = $new;

        return $form;
    }

    private function account(string $rank, string $locale): User
    {
        return User::factory()->create(['rank'=>$rank, 'status'=>'active', 'locale'=>$locale, 'timezone'=>'UTC']);
    }

    private function signIn(User $owner): static
    {
        return $this->actingAs($owner)->withSession(['auth_version'=>$owner->auth_version]);
    }

    private function guest(): void
    {
        auth()->logout();
        session()->forget('locale');
    }

    private function registration(string $name): array
    {
        return ['name'=>'QA '.$name, 'email'=>$name.'@example.test', 'password'=>self::PASSWORD,
            'password_confirmation'=>self::PASSWORD];
    }

    private function verify(string $name): User
    {
        $this->guest();
        $this->post('/register', $this->registration($name))->assertRedirect('/login');
        $account = User::where('email', $name.'@example.test')->sole();
        $code = Notification::sent($account, AccountCode::class)->sole()->code;
        $this->signIn($account)->post('/verify-email', ['account_code'=>$code])->assertRedirect('/account/status');

        return $account->fresh();
    }

    private function events(): array
    {
        return DB::table('audit_logs')->whereIn('action', ['registration.policy','approval.policy'])
            ->orderBy('id')->get(['actor_id','action','changes'])->map(fn ($row) => [
                (int) $row->actor_id, $row->action, json_decode($row->changes, true, flags: JSON_THROW_ON_ERROR),
            ])->all();
    }

    private function assertEvents(string $action, User $first, User $second): void
    {
        $this->assertSame([
            [$first->id, $action, ['from'=>true, 'to'=>false]],
            [$second->id, $action, ['from'=>false, 'to'=>true]],
        ], $this->events());
    }
}
