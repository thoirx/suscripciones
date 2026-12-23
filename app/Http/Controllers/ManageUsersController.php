<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Enums\Rank;
use App\Models\User;
use App\Services\ManageAccountAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ManageUsersController extends Controller
{
    public function overview(): View
    {
        $services = \App\Models\CatalogService::with('category')->get();

        return view('admin.overview', [
            'open' => ManageAccountAccess::registrationOpen(),
            'serviceCount' => $services->count(),
            'visibleCount' => $services->filter(fn ($service) => $service->hasPublishedLogo())->count(),
            'counts' => User::query()->selectRaw('status, count(*) as total')->groupBy('status')
                ->get()->mapWithKeys(fn (User $account) => [$account->status->value => $account->total]),
            'pending' => User::query()->where('status', AccountStatus::Approval)->orderBy('id')->limit(8)->get(),
            'activity' => DB::table('audit_logs')->whereIn('action', ['user.login','user.approve','user.suspend','user.restore','user.rank'])
                ->select('action', 'created_at')->latest('id')->limit(12)->get(),
            'manual' => $this->manualApproval(),
        ]);
    }

    public function index(Request $request): View
    {
        $filter = $request->validate([
            'status' => ['nullable', Rule::enum(AccountStatus::class)],
            'q' => ['nullable', 'string', 'max:120'],
        ]);
        $search = trim($filter['q'] ?? '');
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%';

        return view('admin.users', [
            'accounts' => User::query()
                ->when(isset($filter['status']), fn ($query) => $query->where('status', $filter['status']))
                ->when($search !== '', fn ($query) => $query->where(fn ($users) => $users
                    ->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(email) LIKE ? ESCAPE '!'", [$pattern])))
                ->orderBy('id')->simplePaginate(25)->withQueryString(),
            'search' => $search,
            'status' => $filter['status'] ?? '',
            'manual' => $this->manualApproval(),
        ]);
    }

    public function update(Request $request, User $user, ManageAccountAccess $access): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['approve', 'suspend', 'ban', 'restore', 'rank'])],
            'rank' => ['required_if:action,rank', 'prohibited_unless:action,rank', Rule::enum(Rank::class)],
        ]);
        $access->apply($request->user(), $user, $data['action'], isset($data['rank']) ? Rank::from($data['rank']) : null);

        return to_route('admin.users.index')->with('status', __('account.access_saved'));
    }

    public function approval(Request $request, ManageAccountAccess $access): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        if ($request->input('policy') === 'registration') {
            $access->setRegistration($request->user(), (bool) $data['enabled']);

            return to_route('admin.overview')->with('status', __('account.access_saved'));
        }
        $access->updatePolicy($request->user(), (bool) $data['enabled']);
        if ($request->input('policy') === 'approval') {
            return to_route('admin.overview')->with('status', __('account.access_saved'));
        }

        return to_route('admin.users.index')->with('status', __('account.access_saved'));
    }

    private function manualApproval(): bool
    {
        return DB::table('settings')->where('key', ManageAccountAccess::POLICY)->value('value') === '1';
    }
}
