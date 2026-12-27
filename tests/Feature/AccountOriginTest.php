<?php

/* Nota de aprendizaje. Comprueba que los correos conservan el origen canónico. */

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AccountCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccountOriginTest extends TestCase
{
    use RefreshDatabase;

    public function test_allowed_aliases_and_untrusted_forwarding_generate_only_the_configured_origin(): void
    {
        Notification::fake();
        config(['app.url' => 'http://127.0.0.1:8095']);
        $user = User::factory()->unverified()->create();
        $this->withHeaders(['X-Forwarded-Host' => 'unlisted.example.test', 'X-Forwarded-Proto' => 'https']);

        $this->get('http://unlisted.example.test/register')->assertStatus(421);
        foreach (['localhost', '127.0.0.1'] as $alias) {
            $this->get("http://$alias:8095/register")->assertOk();
            $this->post("http://$alias:8095/forgot-password", ['email' => $user->email])->assertRedirect();
            Notification::assertSentTo($user, AccountCode::class,
                fn (AccountCode $mail): bool => $mail->purpose === 'reset'
                    && $mail->toMail()->viewData['url'] === 'http://127.0.0.1:8095/reset-password');
            $this->actingAs($user)->withSession(['auth_version' => 0])
                ->post("http://$alias:8095/verify-email/resend")->assertRedirect();
            Notification::assertSentTo($user, AccountCode::class,
                fn (AccountCode $mail): bool => $mail->purpose === 'verify'
                    && $mail->toMail()->viewData['url'] === 'http://127.0.0.1:8095/verify-email');
            $this->post("http://$alias:8095/logout")->assertRedirect();
            // El segundo alias prueba otra emisión legítima, pasada la separación mínima.
            $this->travel(60)->seconds();
        }
    }

    public function test_canonical_verification_can_sign_in_before_following_the_intended_link(): void
    {
        config(['app.url' => 'http://127.0.0.1:8095']);
        $password = 'synthetic-test-secret';
        $user = User::factory()->unverified()->create(['password' => $password]);
        Notification::fake();
        $user->sendEmailVerificationNotification();
        $notification = Notification::sent($user, AccountCode::class)->sole();
        $url = $notification->toMail()->viewData['url'];

        $this->get($url)->assertRedirect('http://127.0.0.1:8095/login');
        $this->post('http://127.0.0.1:8095/login', ['email' => $user->email, 'password' => $password])
            ->assertRedirect($url);
        $this->get($url.'?account_code='.$notification->code)->assertOk()->assertDontSee($notification->code);
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->post($url, ['account_code' => $notification->code])->assertRedirect('/account/status');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_production_mail_uses_the_canonical_https_origin_without_external_requests(): void
    {
        $previous = app()->environment();
        app()['env'] = 'production';
        config(['app.url' => 'https://zanevspace.es']);

        try {
            $this->get('https://zanevspace.es/register')->assertOk();
            $this->get('http://localhost:8095/register')->assertStatus(421);
            foreach (['es', 'en'] as $locale) {
                app()->setLocale($locale);
                foreach (['verify' => '/verify-email', 'reset' => '/reset-password'] as $purpose => $path) {
                    $code = str_repeat('a', 32);
                    $mail = (new AccountCode($purpose, $code))->toMail();
                    $url = 'https://zanevspace.es'.$path;
                    $this->assertSame($url, $mail->viewData['url']);
                    $html = view($mail->view['html'], $mail->viewData)->render();
                    $plain = view($mail->view['text'], $mail->viewData)->render();
                    $this->assertStringContainsString('href="'.$url.'"', $html);
                    $this->assertStringContainsString($code, $html);
                    $this->assertStringContainsString($code, $plain);
                    $this->assertStringContainsString($url, $plain);
                }
            }
        } finally {
            app()['env'] = $previous;
        }
    }
}
