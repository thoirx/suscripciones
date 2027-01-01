<?php

/* Nota de aprendizaje. Proyecta la matriz de rangos y valida las decisiones antes de guardar sus concesiones. */

namespace App\Http\Controllers;

use App\Enums\Rank;
use App\Services\ManageAccountAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RankPermissionsController extends Controller
{
    private const ROWS = [
        'own-subscriptions', 'own-preferences', 'approve-users', 'manage-catalog',
        'manage-users', 'suspend-users', 'web-monitor', 'audit-operations', 'approval-policy', 'manage-ranks',
    ];

    public function index(ManageAccountAccess $access): View
    {
        $grants = $access->permissionsByRank();

        return view('admin.rank-permissions', [
            'ranks' => Rank::cases(),
            'grants' => $grants,
            'rows' => self::ROWS,
            'fixedPersonal' => ['own-subscriptions', 'own-preferences'],
            'auditAllowed' => Gate::allows('view-audit'),
            'knownPermissions' => Rank::SysOp->permissions(),
            'revision' => $access->permissionRevision($grants),
        ]);
    }

    /** Acepta una confirmación del formulario y únicamente las opciones que cada rango puede recibir. */
    public function updateMatrix(Request $request, ManageAccountAccess $access): RedirectResponse
    {
        $data = $this->validatedDecision($request, [
            'permissions' => ['sometimes', 'array:moderator,administrator'],
            'permissions.moderator' => ['sometimes', 'array', 'list', 'max:2'],
            'permissions.moderator.*' => ['required', 'string', 'distinct', Rule::in(Rank::Moderator->permissions())],
            'permissions.administrator' => ['sometimes', 'array', 'list', 'max:5'],
            'permissions.administrator.*' => ['required', 'string', 'distinct', Rule::in(Rank::Administrator->permissions())],
        ]);

        $access->updatePermissionMatrix($request->user(), [
            Rank::Moderator->value => $data['permissions']['moderator'] ?? [],
            Rank::Administrator->value => $data['permissions']['administrator'] ?? [],
        ], $data['revision']);

        return to_route('admin.permissions.index')->with('status', __('account.access_saved'))
            ->with('rank_permissions_saved', true);
    }

    /** Guarda un solo rango con la revisión de la matriz consultada por el operador. */
    public function update(Request $request, Rank $rank, ManageAccountAccess $access): RedirectResponse
    {
        abort_unless($rank->canConfigurePermissions(), 403);
        $data = $this->validatedDecision($request, [
            'permissions' => ['sometimes', 'array', 'list'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::in($rank->permissions())],
        ]);
        $access->updateRankPermissions($request->user(), $rank, $data['permissions'] ?? [], $data['revision']);

        return to_route('admin.permissions.index')->with('status', __('account.access_saved'));
    }

    /** Ambas rutas requieren en el cuerpo la misma confirmación y revisión de lectura. */
    private function validatedDecision(Request $request, array $permissionRules): array
    {
        return Validator::make($request->request->all(), [
            'confirm' => ['required', 'accepted'],
            'revision' => ['bail', 'required', 'string', 'regex:/\A[a-f0-9]{64}\z/D'],
            ...$permissionRules,
        ], [
            'revision.required' => __('admin_permissions.revision_required'),
            'revision.string' => __('admin_permissions.revision_invalid'),
            'revision.regex' => __('admin_permissions.revision_invalid'),
        ])->validate();
    }
}
