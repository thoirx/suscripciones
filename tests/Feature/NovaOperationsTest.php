<?php

/* Nota de aprendizaje. Prueba reserva, permisos vigentes y consumo de trabajo en la cola Laravel. */

namespace Tests\Feature;

use App\Enums\Operation;
use App\Models\User;
use App\Services\ScheduledOperations;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Contrasta la reserva vía HTTP, el trabajador real y los resultados que ve un operador. */
final class NovaOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_operations_requires_its_own_permission_confirmation_and_current_slot(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-21 09:00:00', 'UTC'));
        config(['operations.enabled'=>true]);
        $slot = ScheduledOperations::slot(now()->timestamp);
        $request = ['slot'=>$slot,'confirm'=>'1'];
        $url = route('admin.operations.request', Operation::Cycle);

        foreach (['user', 'administrator'] as $rank) {
            $this->signIn($rank);
            $this->get(route('admin.operations.index'))->assertForbidden();
            $this->post($url, $request)->assertForbidden();
        }

        $operator = $this->signIn('sysop');
        $this->get(route('admin.operations.index'))->assertOk()->assertSee('Sin señal reciente');
        $this->post($url, ['slot'=>$slot])->assertSessionHasErrors('confirm');
        $this->post($url, ['slot'=>$slot - 300,'confirm'=>'1'])->assertSessionHas('operation_status','stale');
        $this->post(route('admin.operations.request', 'anything'), $request)->assertNotFound();
        $this->assertDatabaseCount('jobs', 0);

        $this->post($url, $request)->assertRedirect(route('admin.operations.index'))->assertSessionHas('operation_status','queued');
        $this->post($url, $request)->assertSessionHas('operation_status','existing');
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('operation_runs', 1);
        $this->assertSame(1, DB::table('audit_logs')->where(['action'=>'operations.requested','actor_id'=>$operator->id])->count());

        $this->workOnce();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseHas('operation_runs', ['status'=>'completed','slot'=>$slot]);
        $this->assertDatabaseHas('audit_logs', ['action'=>'operations.finished','result'=>'ok','actor_id'=>$operator->id]);
        $this->post($url, $request)->assertSessionHas('operation_status','existing');
        $this->assertDatabaseCount('jobs', 0);
        $this->get(route('admin.operations.index'))->assertOk()->assertSee('Completada')->assertSee('Ver historial');
    }

    public function test_revoked_operator_is_checked_by_the_worker_and_disabled_mode_retains_no_jobs(): void
    {
        $actor = $this->signIn('sysop');
        $slot = ScheduledOperations::slot(now()->timestamp);
        $schedule = app(ScheduledOperations::class);
        $this->assertSame('disabled', $schedule->request(Operation::Cycle, $slot, $actor));
        $this->assertDatabaseCount('jobs', 0);

        config(['operations.enabled'=>true]);
        Notification::fake();
        $this->assertSame('queued', $schedule->request(Operation::Cycle, $slot, $actor));
        $this->assertSame('busy', $schedule->request(Operation::RetryEmail, $slot, $actor));
        $actor->forceFill(['rank'=>'administrator'])->save();
        $this->workOnce();
        $this->assertDatabaseHas('operation_runs', ['status'=>'cancelled']);
        $this->assertDatabaseHas('audit_logs', ['action'=>'operations.finished','result'=>'denied']);
        $this->assertDatabaseCount('jobs', 0);
        Notification::assertNothingSent();
    }

    public function test_scheduler_observations_stay_distinct_from_automatic_delivery(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-21 09:00:00', 'UTC'));
        $this->signIn('sysop', 'en');
        config(['operations.enabled'=>true,'alerts.schedule'=>false]);
        $schedule = app(ScheduledOperations::class);
        $schedule->tick();
        $this->get(route('admin.operations.index'))->assertOk()->assertSee('Recent heartbeat')->assertSee('No forecast');
        $this->assertDatabaseCount('jobs', 0);
        $this->travel(4)->minutes();
        $this->get(route('admin.operations.index'))->assertOk()->assertSee('No recent signal');

        config(['alerts.schedule'=>true]);
        $schedule->tick();
        $schedule->tick();
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseHas('operation_runs', ['source'=>'scheduler','actor_id'=>null,'status'=>'queued']);
        $this->workOnce();
        $schedule->tick();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('operation_runs', 1);
    }

    private function workOnce(): void
    {
        $this->assertSame(0, Artisan::call('queue:work', ['connection'=>ScheduledOperations::CONNECTION,
            '--queue'=>ScheduledOperations::QUEUE,'--once'=>true,'--tries'=>1,'--quiet'=>true]));
    }

    private function signIn(string $rank, string $locale = 'es'): User
    {
        $actor = User::factory()->create(['rank'=>$rank,'locale'=>$locale,'status'=>'active']);
        $this->actingAs($actor)->withSession(['auth_version'=>0]);

        return $actor;
    }
}
