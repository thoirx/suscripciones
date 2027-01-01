<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MonitorMetrics;
use App\Services\MonitorSeries;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Coteja la captura real y los resultados de una serie conocida en los dos motores. */
final class NovaMonitorMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_capture_does_not_store_urls_parameters_or_account_data(): void
    {
        config(['monitor.enabled'=>true]);
        $a = $this->account('user');
        $b = $this->account('user');
        $sysop = $this->account('sysop');
        $this->travelTo(CarbonImmutable::parse('2027-01-02 10:01:00', 'UTC'));

        // Una ruta instrumental de QA permite comprobar el estado final incluso al renderizar un error.
        Route::get('/monitor-fixture-failure', fn () => abort(503))->name('catalog.trademarks');
        $this->actingAs($a)->withSession(['auth_version'=>0])->get('/dashboard?marker=private-qa-a')->assertOk();
        $this->actingAs($b)->withSession(['auth_version'=>0])->get('/dashboard?marker=private-qa-b')->assertOk();
        $this->getJson('/dashboard?currency=private-qa-b')->assertUnprocessable();
        $this->get('/monitor-fixture-failure')->assertServiceUnavailable();
        $this->get('/profile/security?marker=private-test-unlisted')->assertOk();
        $this->get('/monitor-fixture-not-a-route/private-id')->assertNotFound();

        $rows = DB::table('monitor_buckets')->select('dimension', 'status_class')->selectRaw('SUM(samples) AS observations')
            ->where('signal', 'request')->groupBy('dimension', 'status_class')->orderBy('dimension')->orderBy('status_class')->get();
        $this->assertSame([['catalog.trademarks',5,1],['dashboard',2,2],['dashboard',4,1]],
            $rows->map(fn ($row) => [$row->dimension,(int) $row->status_class,(int) $row->observations])->all());
        $raw = DB::table('monitor_buckets')->get()->toJson();
        foreach (['private-qa-a','private-qa-b','private-id','profile.security','monitor-fixture','request_id','user_id',$a->email,$b->email] as $marker) {
            $this->assertStringNotContainsString($marker, $raw);
        }

        foreach ([$a,$b,$this->account('moderator'),$this->account('administrator')] as $denied) {
            $this->actingAs($denied)->withSession(['auth_version'=>0])->get('/admin/monitor/metrics')->assertForbidden();
        }
        $this->actingAs($sysop)->withSession(['auth_version'=>0])->getJson('/admin/monitor/metrics?window=unexpected')
            ->assertUnprocessable();
        $this->travelTo(CarbonImmutable::parse('2027-01-02 10:05:00', 'UTC'));
        $this->getJson('/admin/monitor/metrics')->assertOk()->assertJsonPath('routes.dashboard.requests',3)
            ->assertJsonPath('external_availability',null);
    }

    public function test_known_histogram_covers_zero_no_signal_and_the_overflow_limit(): void
    {
        config(['monitor.enabled'=>true]);
        $metrics=app(MonitorMetrics::class);
        $series=app(MonitorSeries::class);
        $end=CarbonImmutable::parse('2027-01-02 00:00:00', 'UTC');
        $empty=$series->read('24h',$end);
        $this->assertNull($empty['periods'][0]['requests']);
        foreach (['LCP', 'INP', 'CLS'] as $name) {
            $this->assertSame(['samples'=>0, 'p75'=>null], $empty['vitals'][$name]);
        }
        $this->assertNull($empty['heartbeats']['scheduler']);

        $this->travelTo($end->subHours(23));
        for ($i=0; $i<12; ++$i) {
            $metrics->request('home',200,4);
        }
        for ($i=0; $i<6; ++$i) {
            $metrics->request('dashboard',200,45);
        }
        $metrics->request('dashboard',404,740);
        $metrics->request('dashboard',503,740);
        $metrics->vital('LCP',1250);
        $metrics->vital('INP',350);
        $metrics->vital('CLS',0.23);

        for ($i=0; $i<48; ++$i) {
            $this->travelTo($end->subHours(20)->addMinutes(5*$i));
            $metrics->heartbeat('scheduler',true);
            $metrics->heartbeat('scheduler',true);
        }
        $this->travelTo($end);
        $unattested = $series->read('24h', $end)['periods'][1];
        $this->assertSame(48, $unattested['observed_slots']);
        $this->assertSame('absent', $unattested['http_coverage']);
        $this->assertNull($unattested['requests']);
        for ($i=0; $i<48; ++$i) {
            $metrics->attestHttpBucket($end->subHours(20)->addMinutes(5*$i)->timestamp, 0);
        }

        $this->travelTo($end->subMinutes(7));
        $metrics->request('home',200,31000);
        $metrics->heartbeat('laravel',true);
        $metrics->heartbeat('laravel',false);
        // Una petición en el corte pertenece al intervalo que todavía no está cerrado.
        $this->travelTo($end);
        $metrics->request('home',200,4);

        DB::enableQueryLog();
        $read=$series->read('24h',$end);
        $queries=DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertCount(3,$queries);
        $this->assertSame(20,$read['periods'][0]['requests']);
        $this->assertSame('incomplete', $read['periods'][0]['http_coverage']);
        $this->assertSame([2=>18,4=>1,5=>1],$read['periods'][0]['status']);
        $this->assertSame(['upper_bound'=>750,'overflow'=>false],$read['periods'][0]['p95']);
        $this->assertSame(48,$read['periods'][1]['observed_slots']);
        $this->assertSame(0,$read['periods'][1]['requests']);
        $this->assertSame('complete', $read['periods'][1]['http_coverage']);
        $this->assertSame(48, $read['periods'][1]['http_covered_slots']);
        $this->assertNull($read['periods'][1]['p95']);
        $this->assertNull($read['periods'][2]['requests']);
        $this->assertSame('absent', $read['periods'][2]['http_coverage']);
        $this->assertSame(['upper_bound'=>30000,'overflow'=>true],$read['periods'][5]['p95']);
        $this->assertSame(13,$read['routes']['home']['requests']);
        $this->assertFalse($read['heartbeats']['laravel']['ok']);
        $this->assertNull($read['heartbeats']['database']);
        $this->assertNull($read['external_availability']);
        foreach (['LCP'=>1500,'INP'=>500,'CLS'=>250] as $metric=>$bound) {
            $this->assertSame(['samples'=>1,'p75'=>['upper_bound'=>$bound,'overflow'=>false]],$read['vitals'][$metric]);
        }

        $this->assertDatabaseHas('monitor_buckets',['signal'=>'request','dimension'=>'home','status_class'=>2,
            'bucket'=>$end->subHours(23)->timestamp,'samples'=>12]);
    }

    public function test_http_coverage_reports_a_capture_loss_and_keeps_it_after_recovery(): void
    {
        config(['monitor.enabled' => true]);
        $metrics = app(MonitorMetrics::class);
        $series = app(MonitorSeries::class);
        $end = CarbonImmutable::parse('2027-01-02 00:00:00', 'UTC');
        $first = $end->subHours(16);
        $next = $first->addHours(4);
        for ($slot = $first; $slot < $next; $slot = $slot->addMinutes(5)) {
            $this->travelTo($slot);
            $metrics->heartbeat('scheduler', true);
            $metrics->heartbeat('database', true);
        }

        // Afecta exclusivamente a la escritura sintética de telemetría que el ensayo decide interrumpir.
        // Al perder también la señal de pérdida, solo el contador independiente puede acreditar el descuadre.
        $blocked = [];
        $connection = DB::connection();
        $connection->beforeExecuting(function ($sql, $bindings) use ($connection, &$blocked) {
            if (str_starts_with(strtolower($sql), 'insert') && str_contains($sql, 'monitor_buckets')
                && array_intersect($blocked, $bindings) !== []) {
                throw new QueryException($connection->getName(), $sql, $bindings, new \RuntimeException('Fixture HTTP telemetry write'));
            }
        });
        $witness = [];
        $visit = function (CarbonImmutable $slot) use (&$witness) {
            $this->travelTo($slot->addMinute());
            $this->get('/?qa=marker-http')->assertOk();
            $witness[$slot->timestamp] = ($witness[$slot->timestamp] ?? 0) + 1;
        };
        $blocked = ['request'];
        $visit($first);
        $lost = $series->read('24h', $next)['periods'][5];
        $this->assertSame(48, $lost['observed_slots']);
        $this->assertSame('incomplete', $lost['http_coverage']);
        $this->assertSame(1, $lost['http_loss_slots']);
        $this->assertNull($lost['requests']);
        $blocked = ['request', 'coverage'];
        $visit($first->addMinutes(5));

        $blocked = [];
        $visit($first->addMinutes(10));
        $visit($next);
        $this->travelTo($end);
        // El arnés posee todas las peticiones del tramo cerrado, independientemente de las filas escritas.
        for ($slot = $first; $slot < $next->addHours(4); $slot = $slot->addMinutes(5)) {
            $metrics->attestHttpBucket($slot->timestamp, $witness[$slot->timestamp] ?? 0);
        }
        $metrics->attestHttpBucket($next->timestamp, 1);
        $result = $series->read('24h', $end);
        $mixed = $result['periods'][2];
        $this->assertSame(1, $mixed['requests']);
        $this->assertSame(48, $mixed['observed_slots']);
        $this->assertSame('incomplete', $mixed['http_coverage']);
        $this->assertSame(46, $mixed['http_covered_slots']);
        $this->assertSame(2, $mixed['http_loss_slots']);
        $this->assertSame(1, $result['periods'][3]['requests']);
        $this->assertSame(0, $result['periods'][3]['observed_slots']);
        $this->assertSame(48, $result['periods'][3]['http_covered_slots']);
        $this->assertSame('complete', $result['periods'][3]['http_coverage']);
        $this->assertSame(2, $result['routes']['home']['requests']);
        $this->assertStringNotContainsString('marker-http', DB::table('monitor_buckets')->get()->toJson());

        $metrics->attestHttpBucket($next->timestamp, 0);
        $conflict = $series->read('24h', $end)['periods'][3];
        $this->assertSame('incomplete', $conflict['http_coverage']);
        $this->assertSame(1, $conflict['http_loss_slots']);
        $this->assertSame(1, $conflict['requests']);
        $this->expectException(\InvalidArgumentException::class);
        $metrics->attestHttpBucket($end->timestamp, 0);
    }

    public function test_vitals_and_internal_heartbeats_accept_only_their_documented_signals(): void
    {
        $endpoint='/metrics/vitals';
        $this->postJson($endpoint,['metric'=>'INP','value'=>175])->assertNotFound();
        $this->assertDatabaseCount('monitor_buckets',0);

        config(['monitor.enabled'=>true, 'mail.default'=>'array']);
        $this->get('/')->assertOk()->assertSee('name="monitor-vitals"',false);
        foreach ([
            ['metric'=>'INP','value'=>175,'url'=>'https://example.test/qa'],
            ['metric'=>'FID','value'=>1],
            ['metric'=>'INP','value'=>'175'],
            ['metric'=>'CLS','value'=>-1],
            ['metric'=>'CLS','value'=>11],
            ['metric'=>['name'=>'CLS'],'value'=>0],
        ] as $invalid) {
            $this->postJson($endpoint,$invalid)->assertUnprocessable();
        }
        $this->postJson($endpoint.'?metric=CLS',['value'=>0])->assertUnprocessable();
        $this->postJson($endpoint,['metric'=>'CLS','value'=>0])->assertNoContent();
        $this->postJson($endpoint,['metric'=>'INP','value'=>175])->assertNoContent();

        $this->get('/up')->assertOk();
        $this->artisan('zanev:monitor-heartbeat')->assertSuccessful();
        Mail::raw('Fixture para transporte array', fn ($message) => $message->to('mail-fixture@example.test'));
        $this->assertDatabaseMissing('monitor_buckets',['dimension'=>'smtp']);
        $this->assertDatabaseHas('monitor_buckets',['signal'=>'vital','dimension'=>'CLS','upper_bound'=>0,'samples'=>1]);
        $this->assertDatabaseHas('monitor_buckets',['signal'=>'vital','dimension'=>'INP','upper_bound'=>200,'samples'=>1]);
        foreach (['laravel','database','scheduler'] as $name) {
            $this->assertDatabaseHas('monitor_buckets',['signal'=>'heartbeat','dimension'=>$name,'status_class'=>2]);
        }
    }

    public function test_expiration_only_removes_bounded_batches_before_the_explicit_cutoff(): void
    {
        config(['monitor.enabled'=>true]);
        $metrics=app(MonitorMetrics::class);
        $cutoff=CarbonImmutable::parse('2027-01-02 00:00:00','UTC');
        for ($i=1; $i<=5; ++$i) {
            $this->travelTo($cutoff->subMinutes(5*$i));
            $metrics->request('home',200,45);
        }
        $this->travelTo($cutoff);
        $metrics->heartbeat('scheduler',true);
        $this->travelTo($cutoff->addMinutes(5));
        $metrics->vital('CLS',0);
        $protected=DB::table('monitor_buckets')->where('bucket','>=',$cutoff->timestamp)->orderBy('id')->get()->toJson();

        $this->assertSame(3,$metrics->pruneBefore($cutoff,3));
        $this->assertDatabaseCount('monitor_buckets',4);
        $this->assertSame(2,$metrics->pruneBefore($cutoff,3));
        $this->assertSame(0,$metrics->pruneBefore($cutoff,3));
        $this->assertSame($protected,DB::table('monitor_buckets')->orderBy('id')->get()->toJson());
        $this->expectException(\InvalidArgumentException::class);
        $metrics->pruneBefore($cutoff,501);
    }

    private function account(string $rank): User
    {
        return User::factory()->create(['rank'=>$rank,'status'=>'active','timezone'=>'UTC']);
    }
}
