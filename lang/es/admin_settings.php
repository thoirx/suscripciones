<?php

return [
    'title' => 'Configuración',
    'intro' => 'Los ajustes generales se guardan y se aplican en toda la plataforma.',
    'groups' => [
        'access' => 'Registro y acceso',
        'preferences' => 'Idioma y hora',
        'communications' => 'Comunicaciones',
    ],
    'fields' => [
        'registration_open' => 'Registro abierto',
        'manual_approval' => 'Aprobación manual',
        'default_timezone' => 'Zona horaria',
        'default_locale' => 'Idioma predeterminado',
        'reminders_email' => 'Avisos de renovación',
        'reminders_telegram' => 'Avisos por Telegram',
        'weekly_digest' => 'Resumen semanal',
        'default_reminder_lead' => 'Antelación predeterminada',
    ],
    'hints' => [
        'registration_open' => 'Admitir solicitudes de alta.',
        'manual_approval' => 'Revisar altas antes del primer acceso.',
        'reminders_email' => 'Permitir recordatorios por correo.',
        'reminders_telegram' => 'Permitir recordatorios por Telegram.',
        'weekly_digest' => 'Incluir las renovaciones previstas.',
    ],
    'languages' => [
        'es' => 'Español',
        'en' => 'English',
    ],
    'days' => '{1} :count día|[2,*] :count días',
    'lead_hint' => 'Número máximo de días de antelación para cuentas sin preferencias de aviso propias.',
    'reset' => 'Restablecer configuración general',
    'save' => 'Guardar ajustes',
    'confirm_save' => 'Confirmar ajustes',
    'confirm_reset' => 'Restablecer ajustes',
    'confirm_hints' => [
        'save' => 'Se aplicarán los ajustes elegidos a los recorridos que los utilizan.',
        'reset' => 'Se aplicarán los valores iniciales de los ocho ajustes globales. Las preferencias personales y los datos de las cuentas se conservan.',
    ],
    'saved' => 'Ajustes globales guardados.',
    'stale' => 'Otro cambio actualizó estos ajustes. Consulta los valores vigentes antes de confirmar.',
];
