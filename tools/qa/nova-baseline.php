<?php

declare(strict_types=1);

/* Nota de aprendizaje. Prepara la línea base sintética de Nova. El modo de
 * inspección solo lee. El modo de aplicación reutiliza UserFactory y guarda
 * cuentas y suscripciones juntas, después de comprobar el destino local. */

use App\Enums\AccountStatus;
use App\Enums\Rank;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

$mode = $argv[1] ?? '';
if (! in_array($mode, ['--inspect', '--apply'], true)) {
    fwrite(STDERR, "Usa --inspect o --apply en PHP de Nova.\n");
    exit(2);
}

try {
    $root = dirname(__DIR__, 2);
    require $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    if (! $app->environment('local') || config('app.url') !== 'http://127.0.0.1:8195'
        || DB::connection()->getConfig('host') !== 'nova-db'
        || DB::selectOne('SELECT DATABASE() AS target')->target !== 'zanevspace_nova_dev'
        || config('mail.mailers.smtp.host') !== 'nova-mailpit') {
        throw new RuntimeException('Destino ajeno a Nova');
    }

    $accounts = [
        'a' => ['Nova QA Titular A', 'nova-a@example.test', Rank::User, 'es', 'EUR'],
        'b' => ['Nova QA Titular B', 'nova-b@example.test', Rank::User, 'en', 'USD'],
        'premium' => ['Nova QA Premium', 'nova-task0037-premium@example.test', Rank::Premium, 'en', 'USD'],
        'moderator' => ['Nova QA Moderación', 'nova-task0037-moderator@example.test', Rank::Moderator, 'es', 'EUR'],
        'admin' => ['Nova QA Administración', 'nova-admin@example.test', Rank::Administrator, 'es', 'EUR'],
        'sysop' => ['Nova QA SysOp', 'nova-task0037-sysop@example.test', Rank::SysOp, 'en', 'USD'],
    ];
    $subscriptions = [
        'a' => ['Nova QA Suscripción A', 1299, 'EUR', '2026-12-02', '2027-01-02'],
        'b' => ['Nova QA Suscripción B', 2499, 'USD', '2026-12-15', '2027-01-15'],
    ];

    if ($mode === '--apply') {
        // Las claves entran por stdin. Las coincidencias conservan identidad y contraseña.
        $passwords = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($passwords) || array_diff_key($accounts, $passwords) || array_diff_key($passwords, $accounts)) {
            throw new RuntimeException('Inventario de claves incompleto');
        }
        foreach ($passwords as $password) {
            if (! is_string($password) || strlen($password) < 24 || strlen($password) > 72) {
                throw new RuntimeException('Clave sintética fuera de límites');
            }
        }

        DB::transaction(function () use ($accounts, $subscriptions, $passwords): void {
            // Una cuenta con el mismo correo y otros datos interrumpe el lote completo.
            foreach ($accounts as $key => [$name, $email, $rank, $locale, $currency]) {
                $user = User::query()->where('email', $email)->lockForUpdate()->first();
                if ($user) {
                    if ($user->name !== $name || $user->email !== $email || $user->rank !== $rank
                        || $user->status !== AccountStatus::Active || ! $user->hasVerifiedEmail()
                        || ! Hash::check($passwords[$key], $user->password)) {
                        throw new RuntimeException('Colisión en cuenta sintética');
                    }
                } else {
                    $user = User::factory()->create([
                        'name' => $name, 'email' => $email, 'rank' => $rank, 'status' => AccountStatus::Active,
                        'locale' => $locale, 'timezone' => 'Europe/Madrid', 'currency' => $currency,
                        'email_verified_at' => '2026-12-28 00:00:00', 'approved_at' => '2026-12-28 00:00:00',
                        'password' => $passwords[$key], 'remember_token' => null,
                    ]);
                }

                $user->forceFill(['locale' => $locale, 'currency' => $currency, 'timezone' => 'Europe/Madrid']);
                if ($user->isDirty()) {
                    $user->save();
                }
                if (! isset($subscriptions[$key])) {
                    continue;
                }

                [$title, $amount, $isoCurrency, $anchor, $renewal] = $subscriptions[$key];
                $item = Subscription::ownedBy($user)->where('name', $title)->lockForUpdate()->sole();
                if ($item->name !== $title || $item->amount_minor !== $amount || $item->currency !== $isoCurrency
                    || DB::table('subscription_history')->where('subscription_id', $item->id)->exists()) {
                    throw new RuntimeException('La suscripción ya no corresponde a la muestra de entrada');
                }
                // Se conservan las relaciones e importes del tramo anterior y se fijan las fechas.
                $item->fill(['start_date' => $anchor, 'anchor_date' => $anchor, 'next_renewal_date' => $renewal,
                    'frequency_unit' => 'month', 'frequency_interval' => 1]);
                if ($item->isDirty()) {
                    $item->save();
                }
            }
        });
    }

    $sample = [];
    foreach ($accounts as $key => [$name, $email]) {
        $user = User::query()->where('email', $email)->first();
        if (! $user) {
            continue;
        }
        $item = isset($subscriptions[$key])
            ? Subscription::ownedBy($user)->where('name', $subscriptions[$key][0])->first()
            : null;
        $sample[$key] = [
            'id' => $user->id, 'rank' => $user->rank->value, 'status' => $user->status->value,
            'locale' => $user->locale, 'currency' => $user->currency,
            'subscription' => $item ? [
                'id' => $item->id, 'service' => $item->catalog_service_id, 'category' => $item->expense_category_id,
                'name' => $item->name, 'amount_minor' => $item->amount_minor, 'currency' => $item->currency,
                'anchor' => $item->anchor_date?->toDateString(), 'next_renewal' => $item->next_renewal_date?->toDateString(),
            ] : null,
        ];
    }

    echo json_encode(['accounts' => $sample, 'catalog' => [
        'services' => DB::table('catalog_services')->count(), 'categories' => DB::table('catalog_categories')->count(),
    ]], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), PHP_EOL;
} catch (Throwable) {
    // Los errores se registran sin consultas, contraseñas ni datos del archivo privado.
    fwrite(STDERR, "No se pudo conciliar la muestra sintética de Nova.\n");
    exit(1);
}
