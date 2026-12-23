<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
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
            Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
                $url = $notification->toMail($user)->viewData['url'];
                $this->assertTrue(str_starts_with($url, 'http://127.0.0.1:8095/reset-password/'));

                return true;
            });
            $this->actingAs($user)->withSession(['auth_version' => 0])
                ->post("http://$alias:8095/verify-email/resend")->assertRedirect();
            Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user): bool {
                $url = $notification->toMail($user)->viewData['url'];
                $this->assertTrue(str_starts_with($url, 'http://127.0.0.1:8095/verify-email/'));

                return true;
            });
            $this->post("http://$alias:8095/logout")->assertRedirect();
            \Illuminate\Support\Facades\Password::deleteToken($user);
        }
    }

    public function test_canonical_verification_can_sign_in_before_following_the_intended_link(): void
    {
        config(['app.url' => 'http://127.0.0.1:8095']);
        $password = 'synthetic-test-secret';
        $user = User::factory()->unverified()->create(['password' => $password]);
        $url = (new VerifyEmail)->toMail($user)->viewData['url'];

        $this->get($url)->assertRedirect('http://127.0.0.1:8095/login');
        $this->post('http://127.0.0.1:8095/login', ['email' => $user->email, 'password' => $password])
            ->assertRedirect($url);
        $this->get($url.'&probe=synthetic')->assertForbidden();
        $this->get($url)->assertRedirect('/account/status');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_production_mail_uses_the_canonical_https_origin_without_external_requests(): void
    {
        $user = User::factory()->unverified()->create();
        $previous = app()->environment();
        app()['env'] = 'production';
        config(['app.url' => 'https://zanevspace.es']);

        try {
            $this->get('https://zanevspace.es/register')->assertOk();
            $this->get('http://localhost:8095/register')->assertStatus(421);
            $this->assertStringStartsWith('https://zanevspace.es/verify-email/', (new VerifyEmail)->toMail($user)->viewData['url']);
            $this->assertStringStartsWith('https://zanevspace.es/reset-password/', (new ResetPassword('synthetic'))->toMail($user)->viewData['url']);
        } finally {
            app()['env'] = $previous;
        }
    }
}
