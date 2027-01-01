<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // Los valores de esta migración quedan fijos aunque evolucione el inventario.
    private const DEFAULTS = [
        'default_timezone' => 'Europe/Madrid', 'default_locale' => 'es',
        'reminders_email' => '1', 'reminders_telegram' => '1', 'weekly_digest' => '1',
        'default_reminder_lead' => '7',
    ];

    /** Las políticas y preferencias previas siguen en sus propias filas. */
    public function up(): void
    {
        foreach (self::DEFAULTS as $key => $value) {
            DB::table('settings')->insertOrIgnore(['key' => $key, 'value' => $value]);
        }
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('key', array_keys(self::DEFAULTS))->delete();
    }
};
