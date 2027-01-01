<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\Rank;
use App\Models\User;
use App\Notifications\AccountApproved;
use App\Services\ManageAccountAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Comprueba la precondición en la ruta y sobre la fila que vuelve a leer el servicio. */
class AdminAccountConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public static function transitions(): array
    {
        return [
            'aprobar desde cero' => ['approve', AccountStatus::Approval, AccountStatus::Active, 0],
            'suspender' => ['suspend', AccountStatus::Active, AccountStatus::Suspended, 3],
            'reactivar' => ['restore', AccountStatus::Suspended, AccountStatus::Active, 4],
            'cambiar rango' => ['rank', AccountStatus::Active, AccountStatus::Active, 5],
            'bloquear cuenta suspendida' => ['ban', AccountStatus::Suspended, AccountStatus::Banned, 6],
        ];
    }

    #[DataProvider('transitions')]
    public function test_rejections_preserve_state_and_only_the_current_confirmation_takes_effect(
        string $action, AccountStatus $from, AccountStatus $to, int $version,
    ): void {
        Notification::fake();
        $operator = User::factory()->create(['rank'=>Rank::SysOp, 'status'=>AccountStatus::Active]);
        $target = User::factory()->create([
            'rank'=>Rank::User, 'status'=>$from, 'auth_version'=>$version,
            'approved_at'=>$from === AccountStatus::Approval ? null : now(),
        ]);
        $path = route('admin.users.update', $target);
        $data = ['action'=>$action] + ($action === 'rank' ? ['rank'=>Rank::Premium->value] : []);
        $session = $this->sessionFor($target, $version);
        $initial = $this->state($target);
        $this->actingAs($operator)->withSession(['auth_version'=>$operator->auth_version]);

        // Ninguna respuesta de validación puede modificar el titular ni sus efectos asociados.
        $this->patchJson($path, $data)->assertUnprocessable()->assertJsonValidationErrors('expected_version');
        $this->assertSame($initial, $this->state($target));
        $this->patchJson($path.'?expected_version='.$version, $data)
            ->assertUnprocessable()->assertJsonValidationErrors('expected_version');
        $this->assertSame($initial, $this->state($target));

        foreach ([null, false, true, -1, 1.5, 'invalida', ['0'], '4294967296'] as $invalid) {
            $this->patchJson($path, $data + ['expected_version'=>$invalid])->assertUnprocessable()
                ->assertJsonValidationErrors('expected_version');
            $this->assertSame($initial, $this->state($target));
        }
        $this->patchJson($path, $data + ['expected_version'=>$version === 0 ? 1 : $version - 1])
            ->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->assertSame($initial, $this->state($target));
        Notification::assertNothingSent();

        $search = ['q'=>'QA caso', 'rank'=>'user', 'page'=>1];
        // Un formulario HTML envía cadenas. La cadena «0» confirma una aprobación inicial válida.
        $confirmation = $data + ['expected_version'=>(string) $version];
        $this->patch(route('admin.users.update', ['user'=>$target->id] + $search), $confirmation)
            ->assertRedirect(route('admin.users.index', ['rank'=>'user', 'q'=>'QA caso', 'page'=>1]));
        $changed = $target->fresh();
        $rank = $action === 'rank' ? Rank::Premium : Rank::User;
        $this->assertSame($to, $changed->status);
        $this->assertSame($rank, $changed->rank);
        $this->assertSame($version + 1, $changed->auth_version);
        $this->assertNull($changed->remember_token);
        $this->assertNotNull($changed->approved_at);
        $this->assertEquals($session, DB::table('sessions')->where('user_id', $target->id)->sole());
        $event = DB::table('audit_logs')->where('target_id', $target->id)->sole();
        $this->assertSame('user.'.$action, $event->action);
        $this->assertSame($operator->id, (int) $event->actor_id);
        $this->assertSame([
            'from'=>['status'=>$from->value,'rank'=>'user'],
            'to'=>['status'=>$to->value,'rank'=>$rank->value],
        ], json_decode($event->changes, true, flags: JSON_THROW_ON_ERROR));

        $after = $this->state($target);
        $this->patchJson($path, $confirmation)->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->assertSame($after, $this->state($target));
        if ($action === 'approve') {
            Notification::assertCount(1);
            Notification::assertSentToTimes($target, AccountApproved::class, 1);
        } else {
            Notification::assertNothingSent();
        }
    }

    public function test_service_rejects_an_outdated_snapshot_even_if_the_passed_model_matches_it(): void
    {
        $operator = User::factory()->create(['rank'=>Rank::SysOp,'status'=>AccountStatus::Active]);
        $snapshot = User::factory()->create(['rank'=>Rank::User,'status'=>AccountStatus::Active]);
        $service = app(ManageAccountAccess::class);
        $service->apply($operator, $snapshot, 'rank', Rank::Premium, 0);
        $this->assertSame(0, $snapshot->auth_version);
        $this->assertSame(1, $snapshot->fresh()->auth_version);
        $actual = $this->state($snapshot);

        try {
            $service->apply($operator, $snapshot, 'suspend', null, 0);
            $this->fail('Se aceptó una confirmación obsoleta al llamar al servicio.');
        } catch (ValidationException $error) {
            $this->assertSame(['action'=>[__('admin_users.stale')]], $error->errors());
        }

        $this->assertSame($actual, $this->state($snapshot));
    }

    private function sessionFor(User $target, int $version): object
    {
        DB::table('sessions')->insert(['id'=>Str::random(40),'user_id'=>$target->id,
            'payload'=>base64_encode(serialize(['auth_version'=>$version])), 'last_activity'=>now()->timestamp]);

        return DB::table('sessions')->where('user_id', $target->id)->sole();
    }

    private function state(User $target): string
    {
        // La huella comprueba todos los campos sin imprimir valores de sesiones o de cuenta.
        return hash('sha256', serialize([
            $target->fresh()->getAttributes(),
            DB::table('sessions')->where('user_id', $target->id)->orderBy('id')->get()->all(),
            DB::table('audit_logs')->where('target_id', $target->id)->orderBy('id')->get()->all(),
        ]));
    }
}
