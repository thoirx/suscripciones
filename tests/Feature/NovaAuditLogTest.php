<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\Rank;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Comprueba el historial desde sus rutas reales y la selección de solo lectura. */
class NovaAuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_and_download_use_the_same_minimized_projection_and_permission(): void
    {
        $es = $this->account(Rank::SysOp);
        $en = $this->account(Rank::SysOp, 'en');
        $member = $this->account(Rank::User);
        $second = $this->account(Rank::User);
        $administrator = $this->account(Rank::Administrator);
        $date = '2027-01-01 12:00:00';

        $this->event('user.login', $date, $member, 'result-fixture-raw');
        $this->event('user.verify', $date, $second);
        $this->event('catalog.logo.approve', $date);
        $this->event('USER.LOGIN', $date);
        $this->event('fixture.unlisted', $date);

        $links = ['/admin/audit', '/admin/audit/export'];
        foreach ($links as $path) {
            $this->get($path)->assertRedirect('/login');
        }
        foreach ([$member, $second, $administrator] as $account) {
            $this->signIn($account);
            foreach ($links as $path) {
                $this->get($path)->assertForbidden();
            }
        }

        $snapshot = DB::table('audit_logs')->orderBy('id')->get()->toJson();
        $markers = ['change-fixture-private', 'result-fixture-raw', 'fixture.unlisted', $member->email,
            $second->email, $member->name, $second->name, 'fixture-target', '702003'];
        $this->signIn($es);
        $response = $this->get('/admin/audit')->assertOk()->assertViewHas('events', fn ($events) => $events->total() === 3);
        $response->assertSee('Inicio de sesión')->assertSee('Correo verificado')->assertSee('Logotipo aprobado')
            ->assertSee('Cuenta autenticada')->assertSee('Sin cuenta asociada')->assertSee('Registrado');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        foreach ($markers as $marker) {
            $response->assertDontSee($marker);
        }

        $this->signIn($en);
        $response = $this->get('/admin/audit/export?type=access')->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $csv = $response->streamedContent();
        $lines = explode("\r\n", $csv);
        $this->assertSame("\xEF\xBB\xBF\"Time UTC\";Type;Event;Actor;Result", $lines[0]);
        $this->assertSame('Email verified', str_getcsv($lines[1], ';', '"', '')[2]);
        $this->assertSame('Sign-in', str_getcsv($lines[2], ';', '"', '')[2]);
        $this->assertSame('', $lines[3]);
        foreach ($markers as $marker) {
            $this->assertStringNotContainsString($marker, $csv);
        }
        $this->assertSame($snapshot, DB::table('audit_logs')->orderBy('id')->get()->toJson());
    }

    public function test_pagination_and_bilingual_filters_match_the_full_filtered_csv(): void
    {
        $operator = $this->account(Rank::SysOp);
        $date = '2027-02-02 12:00:00';
        for ($i = 1; $i <= 12; $i++) {
            $this->event('catalog.service.save', $date, $i === 1 ? null : $operator);
        }
        $this->event('user.login', $date, $operator);
        $this->signIn($operator);

        // Al empatar la hora, el ID resuelve el orden de forma estable en ambas páginas.
        $this->get('/admin/audit?type=catalog&q=Sign-in')->assertOk()
            ->assertViewHas('events', fn ($events) => $events->count() === 0);
        $url = '/admin/audit?type=catalog&q=cat%C3%A1logo';
        $this->get($url)->assertOk()->assertViewHas('events', fn ($events) =>
            $events->total() === 12 && $events->count() === 10 && $events->last()['actor'] === 'Cuenta autenticada');
        $this->get($url.'&page=2')->assertOk()->assertViewHas('events', fn ($events) =>
            $events->total() === 12 && $events->count() === 2 && $events->last()['actor'] === 'Sin cuenta asociada');
        $csv = $this->get('/admin/audit/export?type=catalog&q=cat%C3%A1logo&page=2')->assertOk()->streamedContent();
        $this->assertSame(12, substr_count($csv, 'Servicio del catálogo guardado'));
        $this->get('/admin/audit?type=catalog&q=Authenticated%20account')->assertOk()
            ->assertViewHas('events', fn ($events) => $events->total() === 11);
        $this->getJson('/admin/audit/export?q[]=x&type=unknown&page=0')
            ->assertUnprocessable()->assertJsonValidationErrors(['q', 'type', 'page']);
    }

    public function test_retention_preview_selects_strictly_older_eligible_events_without_writing(): void
    {
        $this->event('catalog.logo.approve', '2027-01-01 11:00:00');
        $this->event('inbox.read-state', '2027-01-01 12:00:00');
        $this->event('USER.LOGIN', '2027-01-01 13:00:00');
        $this->event('user.login', '2027-02-01 23:59:58');
        $this->event('user.verify', '2027-02-01 23:59:59');
        $this->event('user.login', '2027-02-02 00:00:00');
        $this->event('user.reset-password', '2027-02-02 00:00:01');
        $snapshot = DB::table('audit_logs')->orderBy('id')->get()->toJson();
        $this->artisan('zanev:audit-retention-preview', ['--before'=>'2027-02-02', '--limit'=>1])
            ->expectsOutput('{"mode":"preview","before":"2027-02-02T00:00:00Z","limit":1,"selected":1,"oldest_utc":"2027-02-01 23:59:58","newest_utc":"2027-02-01 23:59:58"}')
            ->assertSuccessful();
        $this->artisan('zanev:audit-retention-preview', ['--before'=>'2027-02-02'])
            ->expectsOutput('{"mode":"preview","before":"2027-02-02T00:00:00Z","limit":100,"selected":2,"oldest_utc":"2027-02-01 23:59:58","newest_utc":"2027-02-01 23:59:59"}')
            ->assertSuccessful();
        $this->artisan('zanev:audit-retention-preview', ['--before'=>'2027-02-30'])->assertExitCode(2);
        $this->artisan('zanev:audit-retention-preview', ['--before'=>'2027-02-02', '--limit'=>1001])->assertExitCode(2);
        $this->assertSame($snapshot, DB::table('audit_logs')->orderBy('id')->get()->toJson());
    }

    private function account(Rank $rank, string $locale = 'es'): User
    {
        return User::factory()->create(['rank'=>$rank, 'status'=>AccountStatus::Active, 'locale'=>$locale, 'timezone'=>'UTC']);
    }

    private function signIn(User $owner): static
    {
        return $this->actingAs($owner)->withSession(['auth_version'=>$owner->auth_version]);
    }

    private function event(string $action, string $date, ?User $actor = null, string $result = 'ok'): void
    {
        DB::table('audit_logs')->insert([
            'actor_id'=>$actor?->id, 'action'=>$action, 'target_type'=>'fixture-target', 'target_id'=>702003,
            'result'=>$result, 'changes'=>'{"marker":"change-fixture-private"}',
            'request_id'=>(string) Str::uuid(), 'created_at'=>$date,
        ]);
    }
}

