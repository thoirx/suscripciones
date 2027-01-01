<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Enums\Rank;
use App\Models\User;
use App\Services\AdminOverview;
use App\Services\ManageAccountAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ManageUsersController extends Controller
{
    /** La ruta admite gestionar usuarios. Cada acceso administrativo conserva su permiso propio. */
    public function overview(Request $request, AdminOverview $overview, ManageAccountAccess $access): View
    {
        $range = $request->validate(['range' => ['nullable', Rule::in(array_keys(AdminOverview::WINDOWS))]])['range'] ?? '24h';

        $policies = $access->policies();

        return view('admin.overview', $overview->read($request->user(), $range) + [
            'range' => $range,
            'policies' => $policies,
            'policyRevision' => ManageAccountAccess::policyRevision($policies),
        ]);
    }

    /** Filtra y pagina diez filas, con un orden estable y recuentos sobre el mismo conjunto. */
    public function index(Request $request, ManageAccountAccess $access): View|RedirectResponse
    {
        $filter = $this->listFilters($request);
        $search = $filter['q'] ?? '';
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%';
        $query = User::query()
            ->when(isset($filter['status']), fn ($users) => $users->where('status', $filter['status']))
            ->when(isset($filter['rank']), fn ($users) => $users->where('rank', $filter['rank']))
            ->when($search !== '', fn ($users) => $users->where(fn ($match) => $match
                ->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(email) LIKE ? ESCAPE '!'", [$pattern])));
        $accounts = $query->orderBy('id')->paginate(10, [
            'id', 'name', 'email', 'rank', 'status', 'created_at', 'email_verified_at', 'auth_version',
        ])->appends($filter);
        if ($accounts->currentPage() > $accounts->lastPage()) {
            return to_route('admin.users.index', ['page'=>$accounts->lastPage()] + $filter);
        }

        $counts = DB::table('users')->selectRaw('status, count(*) as total')->groupBy('status')
            ->pluck('total', 'status')->map(fn ($total) => (int) $total);
        $actor = $request->user();
        $gate = Gate::forUser($actor);
        $abilities = array_filter(['approve-users', 'suspend-users', 'manage-ranks'], fn ($name) => $gate->allows($name));
        $activeSysOps = User::query()->where('rank', Rank::SysOp)->where('status', AccountStatus::Active)
            ->whereNotNull('email_verified_at')->count();
        $options = $accounts->getCollection()->mapWithKeys(fn (User $account) => [
            $account->id => $access->optionsFor($actor, $account, $abilities, $activeSysOps),
        ]);

        return view('admin.users', [
            'accounts' => $accounts, 'filters' => $filter, 'counts' => $counts, 'options' => $options,
        ]);
    }

    /** Solo se conservan filtros de la lista, nunca una URL de retorno indicada por el cliente. */
    private function listFilters(Request $request): array
    {
        $data = Validator::make($request->query(), [
            'status' => ['nullable', Rule::enum(AccountStatus::class)],
            'rank' => ['nullable', Rule::enum(Rank::class)],
            'q' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ])->validate();
        if (isset($data['q'])) {
            $data['q'] = trim($data['q']);
        }

        return array_filter($data, fn ($value) => $value !== null && $value !== '');
    }

    public function update(Request $request, User $user, ManageAccountAccess $access): RedirectResponse
    {
        $filter = $this->listFilters($request);
        try {
            // La revisión confirma el estado mostrado en el formulario. La consulta solo guarda filtros.
            $body = $request->isJson() ? $request->json()->all() : $request->request->all();
            $data = Validator::make($body, [
                'action' => ['required', Rule::in(['approve', 'suspend', 'ban', 'restore', 'rank'])],
                'rank' => ['required_if:action,rank', 'prohibited_unless:action,rank', Rule::enum(Rank::class)],
                'expected_version' => [
                    'bail', 'required',
                    static function (string $attribute, mixed $value, \Closure $fail): void {
                        // HTML envía texto y JSON admite enteros. Un booleano o decimal no es una revisión.
                        if (! is_string($value) && ! is_int($value)) {
                            $fail('validation.integer')->translate();
                        }
                    },
                    'integer', 'min:0', 'max:4294967295',
                ],
            ])->validate();
            $access->apply($request->user(), $user, $data['action'], isset($data['rank']) ? Rank::from($data['rank']) : null,
                (int) $data['expected_version']);
        } catch (ValidationException $error) {
            throw $error->redirectTo(route('admin.users.index', $filter));
        }

        return to_route('admin.users.index', $filter)->with('status', __('account.access_saved'))
            ->with('admin_user_focus', $user->id);
    }

    public function approval(Request $request, ManageAccountAccess $access): RedirectResponse
    {
        // La confirmación pertenece al cuerpo. Omitir policy sigue seleccionando el recorrido histórico de aprobación.
        $body = $request->isJson() ? $request->json()->all() : $request->request->all();
        $data = Validator::make($body, [
            'enabled' => ['required', 'boolean'],
            'policy' => ['sometimes', 'required', Rule::in(['registration', 'approval'])],
            'confirm' => ['required', 'accepted'],
            'revision' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
        ], [
            'confirm.required' => __('admin_nova.policy_confirm_required'),
            'confirm.accepted' => __('admin_nova.policy_confirm_required'),
            'revision.required' => __('admin_nova.policy_stale'),
            'revision.regex' => __('admin_nova.policy_stale'),
        ])->validate();

        $access->updatePolicy($request->user(), $data['policy'] ?? 'approval', (bool) $data['enabled'], $data['revision']);
        $destination = isset($data['policy']) ? 'admin.overview' : 'admin.users.index';

        return to_route($destination)->with('status', __('account.access_saved'));
    }
}
