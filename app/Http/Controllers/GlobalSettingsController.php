<?php

namespace App\Http\Controllers;

use App\Services\GlobalSettings;
use App\Services\ManageAccountAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Solo recibe los ocho campos tipados del panel. La escritura pertenece al servicio. */
final class GlobalSettingsController extends Controller
{
    public function index(GlobalSettings $settings): Response
    {
        $current = $settings->snapshot();

        return response()->view('admin.settings', [
            'current' => $current, 'revision' => GlobalSettings::revision($current),
            'zones' => GlobalSettings::ZONES, 'locales' => GlobalSettings::LOCALES, 'leads' => GlobalSettings::LEADS,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, GlobalSettings $settings): RedirectResponse
    {
        $flags = array_fill_keys([
            GlobalSettings::REGISTRATION, ManageAccountAccess::POLICY,
            GlobalSettings::EMAIL, GlobalSettings::TELEGRAM, GlobalSettings::WEEKLY,
        ], ['required_if:operation,save', 'boolean']);
        // La confirmación y sus valores proceden del cuerpo, sin incorporar parámetros de consulta.
        $body = $request->isJson() ? $request->json()->all() : $request->request->all();
        $data = Validator::make($body, [
            'confirm' => ['required', 'accepted'],
            'revision' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'operation' => ['required', Rule::in(['save', 'reset'])],
            'settings' => ['required_if:operation,save', 'prohibited_if:operation,reset',
                'array:'.implode(',', array_keys(GlobalSettings::DEFAULTS))],
            ...collect($flags)->mapWithKeys(fn (array $rules, string $key) => ['settings.'.$key => $rules])->all(),
            'settings.'.GlobalSettings::ZONE => ['required_if:operation,save', Rule::in(GlobalSettings::ZONES)],
            'settings.'.GlobalSettings::LOCALE => ['required_if:operation,save', Rule::in(GlobalSettings::LOCALES)],
            'settings.'.GlobalSettings::LEAD => ['required_if:operation,save', Rule::in(GlobalSettings::LEADS)],
        ])->validate();

        $requested = GlobalSettings::DEFAULTS;
        if ($data['operation'] === 'save') {
            foreach ($data['settings'] as $key => $value) {
                $requested[$key] = isset($flags[$key]) ? (string) (int) $value : (string) $value;
            }
        }
        $settings->apply($request->user(), $data['revision'], $requested);

        return to_route('admin.settings.index')->with('status', __('admin_settings.saved'));
    }
}
