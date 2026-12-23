<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;

class SaveLocaleOnLogin
{
    public function __construct(private Request $request) {}

    public function handle(Login $event): void
    {
        if ($event->guard !== 'web' || ! $event->user instanceof User || ! $this->request->hasSession()) {
            return;
        }

        $session = $this->request->session();
        $session->put('auth_version', $event->user->auth_version);
        $locale = $session->pull('locale');
        if (in_array($locale, config('app.supported_locales'), true)) {
            $event->user->forceFill(['locale' => $locale])->save();
        }
    }
}
