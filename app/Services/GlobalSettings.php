<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Inventario cerrado de ajustes del producto. Sus consumidores leen tipos y respaldos conocidos. */
final class GlobalSettings
{
    public const REGISTRATION = ManageAccountAccess::REGISTRATION;
    public const ZONE = 'default_timezone';
    public const LOCALE = 'default_locale';
    public const EMAIL = 'reminders_email';
    public const TELEGRAM = 'reminders_telegram';
    public const WEEKLY = 'weekly_digest';
    public const LEAD = 'default_reminder_lead';
    public const ZONES = ['Europe/Madrid', 'Europe/London', 'America/Mexico_City', 'UTC'];
    public const LOCALES = ['es', 'en'];
    public const LEADS = ['1', '3', '7'];
    public const PLATFORM_DEFAULTS = [
        self::ZONE => 'Europe/Madrid',
        self::LOCALE => 'es',
        self::EMAIL => '1',
        self::TELEGRAM => '1',
        self::WEEKLY => '1',
        self::LEAD => '7',
    ];
    public const DEFAULTS = [
        self::REGISTRATION => '1',
        ManageAccountAccess::POLICY => '1',
        ...self::PLATFORM_DEFAULTS,
    ];

    public function __construct(private ManageAccountAccess $access, private AccessAudit $audit) {}

    /** El orden constante permite identificar los ocho valores consultados por el operador. */
    public static function revision(array $settings): string
    {
        return hash('sha256', json_encode($settings, JSON_THROW_ON_ERROR));
    }

    public function snapshot(): array
    {
        return self::read(self::DEFAULTS);
    }

    public static function identityDefaults(): array
    {
        $settings = self::read(array_intersect_key(self::PLATFORM_DEFAULTS, array_flip([self::ZONE, self::LOCALE])));

        return ['timezone' => $settings[self::ZONE], 'locale' => $settings[self::LOCALE]];
    }

    public static function defaultLocale(): string
    {
        return self::read([self::LOCALE => self::PLATFORM_DEFAULTS[self::LOCALE]])[self::LOCALE];
    }

    public static function alertPolicy(bool $locked = false): array
    {
        return self::read(array_intersect_key(self::PLATFORM_DEFAULTS, array_flip([
            self::EMAIL, self::TELEGRAM, self::WEEKLY, self::LEAD,
        ])), $locked ? false : null);
    }

    /** Cada horizonte hereda los hitos existentes hasta el máximo elegido, incluido el día del evento. */
    public static function reminderDays(?string $lead = null): array
    {
        $lead ??= self::read([self::LEAD => self::PLATFORM_DEFAULTS[self::LEAD]])[self::LEAD];

        return array_values(array_filter([7, 3, 1, 0], fn (int $days) => $days <= (int) $lead));
    }

    private static function read(array $defaults, ?bool $exclusive = null): array
    {
        $rows = DB::table('settings')->whereIn('key', array_keys($defaults))->orderBy('key');
        // Varios despachadores pueden servir la política vigente mientras esperan los escritores.
        $values = match ($exclusive) {
            true => $rows->lockForUpdate(),
            false => $rows->sharedLock(),
            null => $rows,
        };
        $values = $values->pluck('value', 'key')->all();

        return array_replace($defaults, $values);
    }

    /** La misma barrera que usa el registro serializa ambos editores de política y el guardado global. */
    public function apply(User $actor, string $revision, array $requested): void
    {
        DB::transaction(function () use ($actor, $revision, $requested): void {
            $this->access->lockPolicy();
            Gate::forUser($actor->fresh())->authorize('manage-global-settings');
            // El bloqueo incluye las filas que se revalidan antes de entregar avisos.
            $current = self::read(self::DEFAULTS, exclusive: true);
            if (! hash_equals(self::revision($current), $revision)) {
                throw ValidationException::withMessages(['revision' => __('admin_settings.stale')]);
            }

            $changed = array_diff_assoc(array_intersect_key($requested, self::DEFAULTS), $current);
            $platform = [];
            foreach ($changed as $key => $value) {
                DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value]);
                $action = match ($key) {
                    self::REGISTRATION => 'registration.policy',
                    ManageAccountAccess::POLICY => 'approval.policy',
                    default => null,
                };
                if ($action !== null) {
                    $this->audit->record($actor, $action, 'setting', null, [
                        'from' => $current[$key] === '1', 'to' => $value === '1',
                    ]);
                } else {
                    $platform[$key] = ['from' => $current[$key], 'to' => $value];
                }
            }

            if ($platform !== []) {
                $this->audit->record($actor, 'configuration.settings', 'setting', null, $platform);
            }
        }, 3);
    }
}
