<?php

namespace App\Enums;

/** Identidades persistidas de avisos de cuenta, independientes del idioma y del texto visible. */
enum AccountAlertKind: string
{
    case NewAccess = 'account_access';
    case AlertPreferences = 'account_prefs';
    case Welcome = 'account_welcome';

    /** Solo los avisos genéricos anteriores pueden usar los títulos históricos exactos de ES y EN. */
    public static function identify(string $kind, ?string $label): ?self
    {
        if ($kind !== 'account') {
            return self::tryFrom($kind);
        }

        return match ($label) {
            'Se ha iniciado sesión en otro dispositivo', 'New sign-in on another device' => self::NewAccess,
            'Preferencias de avisos actualizadas', 'Reminder preferences updated' => self::AlertPreferences,
            'Te damos la bienvenida a ZanevSpace', 'Welcome to ZanevSpace' => self::Welcome,
            default => null,
        };
    }

    /** Cada destino es una ruta interna fija y aplica sus propios controles de acceso. */
    public function routeName(): string
    {
        return match ($this) {
            self::NewAccess => 'profile.security',
            self::AlertPreferences => 'inbox.settings',
            self::Welcome => 'catalog.index',
        };
    }

    public function title(): string
    {
        return __('inbox_nova.'.$this->value);
    }
}
