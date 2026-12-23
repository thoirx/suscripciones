<?php

namespace App\Http\Controllers;

use App\Enums\Rank;
use App\Services\ManageAccountAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RankPermissionsController extends Controller
{
    public function index(): View
    {
        return view('admin.rank-permissions', [
            'ranks' => Rank::cases(),
            'grants' => DB::table('role_permissions')->orderBy('permission_code')->get()->groupBy('role_code'),
        ]);
    }

    public function update(Request $request, Rank $rank, ManageAccountAccess $access): RedirectResponse
    {
        abort_unless($rank->canConfigurePermissions(), 403);
        $data = $request->validate([
            'confirm' => ['required', 'accepted'],
            'permissions' => ['sometimes', 'array', 'list'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::in($rank->permissions())],
        ]);
        $access->updateRankPermissions($request->user(), $rank, $data['permissions'] ?? []);

        return to_route('admin.permissions.index')->with('status', __('account.access_saved'));
    }
}
