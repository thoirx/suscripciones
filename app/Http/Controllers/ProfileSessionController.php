<?php

namespace App\Http\Controllers;

use App\Services\AccessAudit;
use App\Services\AccountSessions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Aplica la revocación únicamente en el almacén activo y con el contexto del titular autenticado. */
final class ProfileSessionController extends Controller
{
    public function index(Request $request, AccountSessions $sessions): Response
    {
        return response()->view('auth.profile-security', [
            'available' => $sessions->available(),
            'sessions' => $sessions->forOwner($request->user(), $request->session()->getId()),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function destroy(Request $request, AccountSessions $sessions, AccessAudit $audit): RedirectResponse
    {
        abort_unless($sessions->available(), 404);
        $data = $request->validate(['session_reference' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/D']]);
        $owner = $request->user();
        abort_unless($sessions->revoke($owner, $request->session()->getId(), $data['session_reference']), 404);
        // El evento evita conservar referencias de selección, identificadores, agentes o IP.
        $audit->record($owner, 'user.session-revoked', 'user', $owner->id);

        return to_route('profile.security')->with('status', __('profile_settings.session_revoked'));
    }
}
