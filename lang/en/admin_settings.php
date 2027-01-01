<?php

return [
    'title' => 'Settings',
    'intro' => 'Settings are saved for the whole platform.',
    'groups' => [
        'access' => 'Registration and access',
        'preferences' => 'Language and time',
        'communications' => 'Communications',
    ],
    'fields' => [
        'registration_open' => 'Open registration',
        'manual_approval' => 'Manual approval',
        'default_timezone' => 'Time zone',
        'default_locale' => 'Default language',
        'reminders_email' => 'Renewal reminders',
        'reminders_telegram' => 'Telegram notifications',
        'weekly_digest' => 'Weekly digest',
        'default_reminder_lead' => 'Default reminder interval',
    ],
    'hints' => [
        'registration_open' => 'Accept new sign-up requests.',
        'manual_approval' => 'Review registrations before first access.',
        'reminders_email' => 'Allow email reminders.',
        'reminders_telegram' => 'Allow Telegram reminders.',
        'weekly_digest' => 'Include upcoming renewals.',
    ],
    'languages' => [
        'es' => 'Español',
        'en' => 'English',
    ],
    'days' => '{1} :count day|[2,*] :count days',
    'lead_hint' => 'Maximum reminder lead time for accounts without their own reminder preferences.',
    'reset' => 'Restore platform settings',
    'save' => 'Save settings',
    'confirm_save' => 'Confirm settings',
    'confirm_reset' => 'Reset settings',
    'confirm_hints' => [
        'save' => 'The selected settings will apply to the features that use them.',
        'reset' => 'The eight global settings will return to their initial values. Personal preferences and account data are preserved.',
    ],
    'saved' => 'Global settings saved.',
    'stale' => 'These settings changed after you opened the form. Review the current values before confirming.',
];
