<?php

namespace Tests\Feature;

use App\Enums\Rank;
use App\Models\User;
use App\Services\MonitorMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Recorre página y fragmento con cuentas separadas y verifica los efectos de datos observados reales. */
final class NovaMonitorOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_monitor_links_and_data_require_the_same_permission(): void
    {
        $path = '/admin/monitor';
        $header = ['X-Monitor-Snapshot'=>'1'];
        $this->get($path)->assertRedirect('/login');
        $this->get($path, $header)->assertRedirect('/login');
        foreach ([Rank::User, Rank::User, Rank::Moderator, Rank::Administrator] as $rank) {
            $this->signIn($rank);
            $this->get($path)->assertForbidden();
            $this->get($path, $header)->assertForbidden();
            $this->getJson($path.'/metrics')->assertForbidden();
        }
        $this->get('/admin')->assertOk()->assertDontSee('href="'.url($path), false);
        $this->signIn(Rank::SysOp);
        $this->get('/admin?range=7d')->assertOk()->assertSee(url($path).'?window=7d');
        $this->get($path)->assertOk()->assertSee('Monitor web')->assertSee('data-monitor-snapshot', false)
            ->assertHeader('Vary', 'X-Monitor-Snapshot')->assertHeader('Cache-Control', 'no-store, private');
        $this->get($path, $header)->assertOk()->assertSee('data-monitor-snapshot', false)->assertDontSee('<!DOCTYPE', false)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson($path.'/metrics?window=7d')->assertOk()->assertJsonCount(7, 'periods');
        $this->getJson($path.'?window=unlisted')->assertUnprocessable();
    }

    public function test_monitor_distinguishes_known_zero_partial_data_and_no_signal(): void
    {
        $this->signIn(Rank::SysOp);
        config(['monitor.enabled'=>true]);
        $end = CarbonImmutable::parse('2027-01-02 00:00:00 UTC');
        $metrics = app(MonitorMetrics::class);
        $before = $end->subHours(40);
        $this->travelTo($before);
        for ($i = 0; $i < 9; ++$i) $metrics->request('home', 200, 42);
        $this->travelTo($end->subHours(20));
        for ($i = 0; $i < 18; ++$i) $metrics->request('home', 200, 42);
        $metrics->request('calendar', 404, 700);
        $metrics->request('calendar', 503, 720);
        $metrics->vital('LCP', 1250);
        $metrics->vital('INP', 199);
        $metrics->vital('CLS', .149);
        $metrics->heartbeat('laravel', true);
        $metrics->heartbeat('database', true);
        $metrics->heartbeat('scheduler', true);
        $this->travelTo($end);

        // Acredita las 48 fracciones de un período vacío. El período observado contiene un tramo con pérdida.
        for ($i = 0; $i < 48; ++$i) $metrics->attestHttpBucket($end->subDay()->addMinutes(5 * $i)->timestamp, 0);
        $metrics->attestHttpBucket($end->subHours(20)->timestamp, 21);

        $read = $this->get('/admin/monitor')->assertOk()->assertSee('Datos incompletos')->assertSee('Sin señal HTTP')
            ->assertSee('Disponibilidad externa')->assertSee('Respuestas 5xx observadas')->assertSee('Pérdida de captura HTTP')
            ->assertSee('calendar')->assertSee('750 ms');
        $cards = $read->viewData('cards');
        $this->assertSame(20, $cards['requests']['total']['value']);
        $this->assertSame(9, $cards['requests']['prior']['value']);
        $this->assertNull($cards['requests']['delta']);
        $this->assertSame('incomplete', $cards['requests']['total']['state']);
        $this->assertSame(1, $cards['errors']['total']['value']);
        $this->assertSame(750, $cards['p95']['total']['value']);
        $this->assertNull($cards['visits']['total']['value']);
        $this->assertSame('complete', $cards['requests']['points'][0]['current']['state']);
        $this->assertSame(0, $cards['requests']['points'][0]['current']['value']);
        $this->assertSame('absent', $cards['requests']['points'][2]['current']['state']);
        $this->assertNull($cards['requests']['points'][2]['current']['y']);
        $this->assertNull($read->viewData('current')['external_availability']);
        $this->assertSame(['samples'=>1,'p75'=>['upper_bound'=>150,'overflow'=>false]], $read->viewData('current')['vitals']['CLS']);
        $this->assertCount(1, $read->viewData('incidents'));

        // La lectura parcial vuelve a consultar los grupos después de registrar otra respuesta.
        $this->travelTo($end->subHours(8));
        $metrics->request('dashboard', 200, 720);
        $this->travelTo($end);
        $this->get('/admin/monitor', ['X-Monitor-Snapshot'=>'1'])->assertOk()->assertSee('data-value="21"', false);
        DB::table('monitor_buckets')->delete();
        $empty = $this->get('/admin/monitor?window=30d')->assertOk()->assertSee('Sin datos de incidentes HTTP.');
        $this->assertNull($empty->viewData('cards')['requests']['total']['value']);
        $this->assertSame([], $empty->viewData('cards')['requests']['paths']['current']);
    }

    public function test_complete_comparison_uses_adjacent_windows_and_the_combined_histogram(): void
    {
        $this->signIn(Rank::SysOp, 'en');
        config(['monitor.enabled'=>true]);
        $metrics = app(MonitorMetrics::class);
        $end = CarbonImmutable::parse('2027-01-02 00:00:00 UTC');
        $first = $end->subHours(48);
        $second = $end->subDay();
        $this->travelTo($first);
        for ($i = 0; $i < 10; ++$i) $metrics->request('home', 200, 40);
        $this->travelTo($second);
        for ($i = 0; $i < 30; ++$i) $metrics->request('home', 200, 40);
        $this->travelTo($second->addHours(4));
        $metrics->request('home', 200, 720);
        $this->travelTo($end);

        for ($slot = $first; $slot < $end; $slot = $slot->addMinutes(5)) {
            $count = match ($slot->timestamp) {
                $first->timestamp => 10, $second->timestamp => 30, $second->addHours(4)->timestamp => 1,
                default => 0,
            };
            $metrics->attestHttpBucket($slot->timestamp, $count);
        }
        $read = $this->get('/admin/monitor')->assertOk()->assertSee('Complete coverage')->assertSee('210.0 %');
        $cards = $read->viewData('cards');
        $this->assertSame(31, $cards['requests']['total']['value']);
        $this->assertSame(10, $cards['requests']['prior']['value']);
        $this->assertSame(50, $cards['p95']['total']['value']);
        $this->assertSame(750, $cards['p95']['points'][1]['current']['value']);
        $this->assertSame(0, $cards['errors']['total']['value']);
        $this->assertNull($cards['errors']['delta']);
    }

    public function test_vitals_use_p75_in_the_reader_and_detail_while_http_keeps_p95(): void
    {
        $this->signIn(Rank::SysOp);
        config(['monitor.enabled'=>true]);
        $metrics = app(MonitorMetrics::class);
        $end = CarbonImmutable::parse('2027-01-02 00:00:00 UTC');
        $sample = $end->subHour();
        $this->travelTo($sample);
        $fixtures = [
            'LCP'=>[950,2900,1000,3000], 'INP'=>[95,420,100,500], 'CLS'=>[.070,.220,75,250],
        ];
        // De 20 muestras, la 15 cae en el tramo bajo y la 19 en el alto. Las dos cantidades usan el mismo histograma.
        foreach ($fixtures as $name => [$low, $high]) {
            for ($i = 0; $i < 16; ++$i) $metrics->vital($name, $low);
            for ($i = 0; $i < 4; ++$i) $metrics->vital($name, $high);
        }
        for ($i = 0; $i < 18; ++$i) $metrics->request('home', 200, 42);
        $metrics->request('home', 404, 700);
        $metrics->request('home', 503, 720);
        $this->travelTo($end);
        $path = '/admin/monitor';
        $read = $this->getJson($path.'/metrics')->assertOk()->assertJsonPath('p95.upper_bound', 750)
            ->assertJsonPath('routes.home.p95.upper_bound', 750);
        foreach ($fixtures as $name => [, , $bound]) {
            $read->assertJsonPath("vitals.$name.p75.upper_bound", $bound)->assertJsonMissingPath("vitals.$name.p95");
        }
        $this->get($path)->assertOk()->assertSee('p75 observado')->assertSee('p95 observado')
            ->assertSee('≤ 1,00 s')->assertSee('≤ 100 ms')->assertSee('≤ 0,075');
        $this->signIn(Rank::SysOp, 'en');
        $this->get($path)->assertOk()->assertSee('Observed p75')->assertSee('Observed p95')
            ->assertSee('≤ 1.00 s')->assertSee('≤ 100 ms')->assertSee('≤ 0.075');

        $this->travelTo($sample->addMinutes(5));
        foreach ($fixtures as $name => [, $high]) {
            for ($i = 0; $i < 4; ++$i) $metrics->vital($name, $high);
        }
        $this->travelTo($end);
        $this->get($path, ['X-Monitor-Snapshot'=>'1'])->assertOk()
            ->assertSee('≤ 3.00 s')->assertSee('≤ 500 ms')->assertSee('≤ 0.250');
        $read = $this->getJson($path.'/metrics')->assertOk()->assertJsonPath('p95.upper_bound', 750);
        foreach ($fixtures as $name => [, , , $bound]) {
            $read->assertJsonPath("vitals.$name.samples", 24)->assertJsonPath("vitals.$name.p75.upper_bound", $bound);
        }
    }

    private function signIn(Rank $rank, string $locale = 'es'): void
    {
        $user = User::factory()->create(['rank'=>$rank, 'status'=>'active', 'timezone'=>'UTC', 'locale'=>$locale]);
        $this->actingAs($user)->withSession(['auth_version'=>$user->auth_version]);
    }
}
