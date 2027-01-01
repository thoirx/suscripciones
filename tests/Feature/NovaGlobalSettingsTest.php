<?php

namespace Tests\Feature;

use App\Enums\Rank;
use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\AccountCode;
use App\Notifications\SubscriptionReminder;
use App\Services\AlertPreferences;
use App\Services\GlobalSettings;
use App\Services\SubscriptionAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Sigue los ajustes desde su confirmación hasta el registro de cuentas y los transportes de laboratorio. */
final class NovaGlobalSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE = '/admin/settings';
    private const PASSPHRASE = 'Synthetic settings QA password';

    public function test_permissions_confirmation_allowlist_and_stale_review_protect_the_same_snapshot(): void
    {
        $sysop = $this->account('sysop');
        $second = $this->account('sysop', 'en');
        $administrator = $this->account('administrator');
        DB::table('settings')->insert(['key'=>'private-logo-fixture', 'value'=>'private-setting-fixture-marker']);
        $initial = $this->configuration();
        $revision = GlobalSettings::revision($initial);
        $input = ['settings'=>array_replace($initial, ['registration_open'=>'0']), 'revision'=>$revision, 'operation'=>'save', 'confirm'=>1];

        $this->get(self::PAGE)->assertRedirect('/login');
        foreach ([$this->account('user'), $this->account('premium'), $this->account('moderator'), $administrator] as $account) {
            $this->signIn($account)->get(self::PAGE)->assertForbidden();
            $this->put(self::PAGE, $input)->assertForbidden();
        }

        $this->signIn($sysop)->get(self::PAGE)->assertOk()->assertViewHas('revision', $revision)
            ->assertDontSee('private-setting-fixture-marker');
        $this->putJson(self::PAGE.'?confirm=1', array_diff_key($input, ['confirm'=>1]))
            ->assertUnprocessable()->assertJsonValidationErrors('confirm');
        foreach ([
            ['settings'=>$input['settings'] + ['private-logo-fixture'=>'altered']],
            ['settings'=>array_replace($input['settings'], ['default_timezone'=>'Undeclared/Zone','default_locale'=>'fr','default_reminder_lead'=>'30'])],
            ['settings'=>array_diff_key($input['settings'], ['registration_open'=>true])],
            ['operation'=>'reset'],
        ] as $invalid) {
            $this->putJson(self::PAGE, array_replace($input, $invalid))->assertUnprocessable();
        }
        $this->assertSame($initial, $this->configuration());
        $this->assertDatabaseCount('audit_logs', 0);

        // Una acción ordinaria del editor individual del Administrador invalida la revisión de las dos pestañas.
        $policyRevision = $this->signIn($administrator)->get('/admin')->assertOk()->viewData('policyRevision');
        $this->patchJson('/admin/approval', ['policy'=>'other','enabled'=>0,'confirm'=>1,'revision'=>$policyRevision])
            ->assertUnprocessable()->assertJsonValidationErrors('policy');
        $this->patch('/admin/approval', ['policy'=>'approval','enabled'=>0,'confirm'=>1,'revision'=>$policyRevision])
            ->assertRedirect('/admin');
        $this->signIn($second)->putJson(self::PAGE, $input)->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->assertSame(array_replace($initial, ['manual_approval'=>'0']), $this->configuration());
        $this->assertDatabaseCount('audit_logs', 1);
        $this->assertDatabaseHas('settings', ['key'=>'private-logo-fixture','value'=>'private-setting-fixture-marker']);

        $this->save($sysop, []);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_registration_policy_defaults_and_reset_apply_without_changing_existing_owners(): void
    {
        Notification::fake();
        $sysop = $this->account('sysop');
        $prior = $this->account('user', 'es');
        $priorBefore = $prior->fresh()->getAttributes();
        $this->save($sysop, [
            'registration_open'=>'0', 'manual_approval'=>'0', 'default_locale'=>'en', 'default_timezone'=>'America/Mexico_City',
        ]);
        $this->get(self::PAGE)->assertOk()->assertViewHas('current', fn ($settings) => $settings['registration_open'] === '0');

        $this->logoutInTest();
        $this->get('/register')->assertOk()->assertSee('lang="en"', false);
        $this->post('/register', $this->registration('first'))->assertForbidden();
        $this->assertDatabaseCount('users', 2);
        Notification::assertNothingSent();

        $this->save($sysop, ['registration_open'=>'1']);
        $this->logoutInTest();
        $this->post('/register', $this->registration('first'))->assertRedirect('/login');
        $first = $this->verify('first');
        $this->assertSame(['en','America/Mexico_City','active'], [$first->locale, $first->timezone, $first->status->value]);
        $this->assertSame($priorBefore, $prior->fresh()->getAttributes());

        $this->signIn($sysop)->put(self::PAGE, [
            'operation'=>'reset', 'confirm'=>1, 'revision'=>GlobalSettings::revision($this->configuration()),
        ])->assertRedirect(self::PAGE);
        $this->assertSame(GlobalSettings::DEFAULTS, $this->configuration());
        $this->logoutInTest();
        $this->get('/register')->assertSee('lang="es"', false);
        $this->withSession(['locale'=>'en'])->post('/register', $this->registration('second'))->assertRedirect('/login');
        $second = $this->verify('second');
        $this->assertSame(['en','Europe/Madrid','pending_approval'], [$second->locale, $second->timezone, $second->status->value]);
        $this->assertSame($priorBefore, $prior->fresh()->getAttributes());
        $this->assertSame(6, DB::table('audit_logs')->whereIn('action', ['registration.policy','approval.policy','configuration.settings'])->count());
    }

    public function test_reminder_limits_platform_channels_and_weekly_digest_preserve_personal_choices(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-02-01 10:00:00', 'Europe/Madrid'));
        config(['alerts.telegram.enabled'=>true, 'alerts.telegram.username'=>'SyntheticSettingsBot',
            'alerts.telegram.token'=>'123456:SyntheticFixture', 'alerts.telegram.webhook_secret'=>'synthetic_webhook_fixture']);
        Http::preventStrayRequests();
        Http::fake(['https://api.telegram.org/*'=>Http::response(['ok'=>true])]);
        Notification::fake();

        $sysop = $this->account('sysop');
        $a = $this->account('user');
        $b = $this->account('user');
        DB::table('alert_preferences')->insert(['user_id'=>$a->id, 'days'=>'[1]', 'web'=>true,
            'email'=>true, 'telegram'=>true, 'weekly'=>true]);
        DB::table('telegram_alert_links')->insert(['user_id'=>$a->id,'chat'=>Crypt::encryptString('12341'),
            'chat_fingerprint'=>hash_hmac('sha256','12341',config('app.key')),'linked_at'=>now()]);
        $this->subscription($a, 'A next day', '2027-02-02');
        $alerts = app(SubscriptionAlerts::class);
        $this->assertSame(2, $alerts->generate());
        $this->assertDatabaseHas('subscription_alerts', ['user_id'=>$a->id,'kind'=>'weekly']);

        $this->save($sysop, ['reminders_email'=>'0','reminders_telegram'=>'0','weekly_digest'=>'0','default_reminder_lead'=>'1']);
        $this->subscription($b, 'B seven days', '2027-02-08');
        $this->subscription($b, 'B next day', '2027-02-02');
        $this->assertSame([1,0], app(AlertPreferences::class)->forUser($b)['days']);
        $this->assertSame([1], app(AlertPreferences::class)->forUser($a)['days']);
        $this->assertSame(1, $alerts->generate());
        $this->assertDatabaseMissing('subscription_alerts', ['user_id'=>$b->id,'event_date'=>'2027-02-08']);
        $this->assertDatabaseHas('subscription_alerts', ['user_id'=>$b->id,'event_date'=>'2027-02-02']);
        $this->assertSame(['skipped'=>4], $alerts->dispatch(30));
        Notification::assertNothingSent();
        Http::assertNothingSent();

        $this->travel(7)->days();
        $this->assertSame(1, $alerts->generate());
        $this->assertDatabaseMissing('subscription_alerts', ['user_id'=>$a->id,'kind'=>'weekly','scheduled_for'=>'2027-02-08']);
        $this->save($sysop, ['reminders_email'=>'1','reminders_telegram'=>'1','weekly_digest'=>'1']);
        $this->assertSame(1, $alerts->generate());
        $this->assertSame(['sent'=>2], $alerts->dispatch(30));
        Notification::assertSentToTimes($a, SubscriptionReminder::class, 1);
        Notification::assertNotSentTo($b, SubscriptionReminder::class);
        Http::assertSentCount(1);
        $this->assertDatabaseHas('alert_preferences', ['user_id'=>$a->id,'days'=>'[1]','email'=>true,'telegram'=>true,'weekly'=>true]);
        $this->assertDatabaseMissing('alert_preferences', ['user_id'=>$b->id]);
    }

    private function configuration(): array
    {
        return app(GlobalSettings::class)->snapshot();
    }

    private function account(string $rank, string $locale = 'es'): User
    {
        return User::factory()->create(['rank'=>Rank::from($rank), 'status'=>'active', 'locale'=>$locale, 'timezone'=>'UTC']);
    }

    private function signIn(User $actor): static
    {
        return $this->actingAs($actor)->withSession(['auth_version'=>$actor->auth_version]);
    }

    private function save(User $actor, array $changes): void
    {
        $current = $this->configuration();
        $this->signIn($actor)->put(self::PAGE, [
            'operation'=>'save', 'confirm'=>1, 'revision'=>GlobalSettings::revision($current),
            'settings'=>array_replace($current, $changes),
        ])->assertRedirect(self::PAGE)->assertSessionHasNoErrors();
    }

    private function logoutInTest(): void
    {
        auth()->logout();
        session()->forget('locale');
    }

    private function registration(string $suffix): array
    {
        return ['name'=>'QA Registration '.$suffix,'email'=>$suffix.'@example.test','password'=>self::PASSPHRASE,
            'password_confirmation'=>self::PASSPHRASE];
    }

    private function verify(string $suffix): User
    {
        $account = User::where('email', $suffix.'@example.test')->sole();
        $code = Notification::sent($account, AccountCode::class)->sole()->code;
        $this->signIn($account)->post('/verify-email', ['account_code'=>$code])->assertRedirect();

        return $account->fresh();
    }

    private function subscription(User $owner, string $name, string $date): void
    {
        $category = ExpenseCategory::create(['user_id'=>$owner->id,'name'=>$name]);
        $item = new Subscription(['expense_category_id'=>$category->id, 'name'=>$name, 'currency'=>'EUR',
            'amount_minor'=>1200, 'start_date'=>'2027-01-02', 'anchor_date'=>$date,
            'frequency_unit'=>'month','frequency_interval'=>1,'status'=>'active','auto_renew'=>true]);
        $item->user_id = $owner->id;
        $item->save();
    }
}
