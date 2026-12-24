<?php

namespace App\Http\Controllers;

use App\Models\CatalogCategory;
use App\Models\CatalogLogo;
use App\Models\CatalogService;
use App\Services\AccessAudit;
use App\Services\CatalogLogos;
use App\Support\ReadCatalogPng;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ManageCatalogController extends Controller
{
    private const SLUG = 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/D';

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'logo_status' => ['nullable', Rule::in(['approved', 'pending', 'withdrawn', 'superseded'])],
            'category' => ['nullable', 'integer', Rule::exists('catalog_categories', 'id')],
            'q' => ['nullable', 'string', 'max:120'],
        ]);
        $status = $filters['logo_status'] ?? ($request->boolean('pending') ? 'pending' : null);
        $category = $filters['category'] ?? null;
        $search = trim($filters['q'] ?? '');
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%';
        $visibleStates = $status ? [$status] : ['approved', 'pending', 'withdrawn', 'superseded'];

        return view('admin.catalog', [
            'categories' => CatalogCategory::orderBy('sort_order')->get(),
            'logoStatus' => $status,
            'categoryFilter' => $category,
            'search' => $search,
            'services' => \App\Support\CatalogOrder::apply(CatalogService::query())->with([
                'category',
                'logoVersions' => fn ($query) => $query->whereIn('status', $visibleStates)->latest('id'),
            ])
                ->when($status, fn ($query) => $query->whereHas('logoVersions', fn ($versions) => $versions->where('status', $status)))
                ->when($status === 'approved', fn ($query) => $query->available()->whereNotNull('logo_approved_at'))
                ->when($category, fn ($query) => $query->where('catalog_category_id', $category))
                ->when($search !== '', fn ($query) => $query->where(fn ($services) => $services
                    ->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(slug) LIKE ? ESCAPE '!'", [$pattern])))
                ->paginate(150)->withQueryString(),
        ]);
    }

    public function visibility(Request $request, \App\Services\PrivateCatalog $catalog): RedirectResponse
    {
        abort_unless($catalog->enabledHere(), 404);
        $data = $request->validate([
            'action' => ['required', Rule::in(['hide', 'show', 'all'])],
            'service' => ['required_unless:action,all', 'prohibited_if:action,all', 'integer'],
            'version' => ['required_unless:action,all', 'prohibited_if:action,all', 'integer'],
        ]);
        DB::transaction(function () use ($data, $request, $catalog): void {
            $this->lockImport();
            if ($data['action'] === 'all') {
                $mutes = DB::table('settings')->where('key', 'like', 'private-logo-%')->lockForUpdate()->get();
                foreach ($mutes as $mute) {
                    $id = (int) substr($mute->key, strlen('private-logo-'));
                    $logo = CatalogLogo::find($id);
                    $service = $logo ? CatalogService::find($logo->catalog_service_id) : null;
                    $row = $service ? $catalog->eligible($service) : null;
                    if (!$row || $row['id'] !== $id || $row['input'] !== $mute->value) continue;
                    DB::table('settings')->where('key', $mute->key)->delete();
                    app(AccessAudit::class)->record($request->user(), 'catalog.local.show', 'catalog_logo', $id);
                }
                return;
            }
            $service = CatalogService::lockForUpdate()->findOrFail($data['service']);
            $row = $catalog->eligible($service);
            abort_unless($row && $row['id'] === (int) $data['version'], 409);
            $key = 'private-logo-'.$row['id'];
            if ($data['action'] === 'hide') {
                DB::table('settings')->updateOrInsert(['key'=>$key], ['value'=>$row['input']]);
            } else {
                DB::table('settings')->where(['key'=>$key, 'value'=>$row['input']])->delete();
            }
            app(AccessAudit::class)->record($request->user(), 'catalog.local.'.$data['action'], 'catalog_logo', $row['id']);
        }, 3);

        return to_route('admin.services.index')->with('status', __('catalog.saved'));
    }

    public function category(Request $request, ?CatalogCategory $category = null): RedirectResponse
    {
        DB::transaction(function () use ($request,$category): void {
            $this->lockImport();
            $existing = $category ? CatalogCategory::query()->lockForUpdate()->findOrFail($category->id) : new CatalogCategory;
            $slug = Rule::unique('catalog_categories');
            if ($existing->exists) {
                $slug->ignore($existing);
            }
            $data = $request->validate([
                'slug'=>['required','string','max:80',self::SLUG,$slug, Rule::when($existing->exists, Rule::in([$existing->slug]))],
                'name_es'=>['required','string','max:120'], 'name_en'=>['required','string','max:120'],
                'sort_order'=>['required','integer','between:0,65535'], 'active'=>['required','boolean'],
            ]);
            $existing->fill($data)->save();
            $existing->ensureExpenseSuggestion();
            app(AccessAudit::class)->record($request->user(),'catalog.category.save','catalog_category',$existing->id,
                ['slug'=>$existing->slug,'active'=>$existing->active]);
        },3);

        return to_route('admin.services.index')->with('status', __('catalog.saved'));
    }

    public function edit(CatalogService $service): View
    {
        return view('admin.catalog-service', [
            'service'=>$service->load('category'),
            'categories'=>CatalogCategory::orderBy('sort_order')->get(),
            'logos'=>$service->logoVersions()->latest('id')->get(),
        ]);
    }

    public function save(Request $request, ?CatalogService $service = null): RedirectResponse
    {
        $service = DB::transaction(function () use ($request,$service): CatalogService {
            $this->lockImport();
            $existing = $service ? CatalogService::query()->lockForUpdate()->findOrFail($service->id) : new CatalogService;
            $slug = Rule::unique('catalog_services');
            if ($existing->exists) {
                $slug->ignore($existing);
            }
            $data = $request->validate([
                'slug'=>['required','string','max:80',self::SLUG,$slug, Rule::when($existing->exists, Rule::in([$existing->slug]))],
                'name'=>['required','string','max:160'],
                'catalog_category_id'=>['required','integer',Rule::exists('catalog_categories','id')],
                'active'=>['required','boolean'],
            ]);
            $existing->fill($data)->save();
            app(AccessAudit::class)->record($request->user(),'catalog.service.save','catalog_service',$existing->id,
                ['slug'=>$existing->slug,'active'=>$existing->active]);

            return $existing;
        },3);

        return to_route('admin.services.edit',$service)->with('status', __('catalog.saved'));
    }

    public function upload(Request $request, CatalogService $service, ReadCatalogPng $reader, CatalogLogos $logos): RedirectResponse
    {
        $data = $request->validate([
            'logo'=>['required','file','max:256'],
            'source'=>['required','url:https','max:500'],
            'terms'=>['required','string','max:500'],
            'attribution'=>['nullable','string','max:240'],
        ]);
        $bytes = $reader->read($data['logo']);
        unset($data['logo']);
        $logos->submit($service,$request->user(),$data,$bytes);

        return to_route('admin.services.edit',$service)->with('status', __('catalog.logo_pending'));
    }

    public function preview(CatalogService $service, CatalogLogo $logo): Response
    {
        abort_unless($logo->catalog_service_id === $service->id, 404);

        return $this->image(CatalogLogo::readImage($logo->path, $logo->sha256, 'quarantine'));
    }

    public function approve(Request $request, CatalogService $service, CatalogLogo $logo, CatalogLogos $logos): RedirectResponse
    {
        $data = $request->validate([
            'sha256'=>['required','regex:/\A[a-f0-9]{64}\z/'],
            'reference'=>['required','string','max:240'],
            'confirmed'=>['required','accepted'],
        ]);
        $logos->approve($service,$logo,$request->user(),$data['sha256'],$data['reference']);

        return to_route('admin.services.edit',$service)->with('status', __('catalog.saved'));
    }

    public function reject(Request $request, CatalogService $service, CatalogLogo $logo, CatalogLogos $logos): RedirectResponse
    {
        $data = $request->validate([
            'sha256' => ['required','regex:/\A[a-f0-9]{64}\z/'],
            'reference' => ['required','string','max:240'],
        ]);
        $logos->reject($service, $logo, $request->user(), $data['sha256'], $data['reference']);

        return to_route('admin.services.edit', $service)->with('status', __('catalog.saved'));
    }

    public function withdraw(Request $request, CatalogService $service, CatalogLogos $logos): RedirectResponse
    {
        $request->validate(['confirmed'=>['required','accepted']]);
        $logos->withdraw($service,$request->user());

        return to_route('admin.services.edit',$service)->with('status', __('catalog.saved'));
    }

    public function restore(Request $request, CatalogService $service, CatalogLogo $logo, CatalogLogos $logos): RedirectResponse
    {
        $data = $request->validate([
            'sha256' => ['required','regex:/\A[a-f0-9]{64}\z/'],
            'reference' => ['required','string','max:240'],
            'status' => ['required', Rule::in(CatalogLogo::RESTORABLE)],
            'confirmed' => ['required','accepted'],
        ]);
        $logos->restore($service, $logo, $request->user(), $data['sha256'], $data['reference'], $data['status']);

        return to_route('admin.services.edit', $service)->with('status', __('catalog.saved'));
    }

    public function batch(Request $request, CatalogLogos $logos): RedirectResponse
    {
        $data = $request->validate([
            'operation' => ['required', Rule::in(['approve', 'reject', 'withdraw', 'restore'])],
            'selection' => ['required', 'list', 'min:1', 'max:25'],
            'selection.*' => ['required', 'string', 'distinct:strict',
                'regex:/\A[1-9][0-9]{0,15}:[1-9][0-9]{0,15}:[a-f0-9]{64}:(?:pending|approved|withdrawn|superseded)\z/D'],
            'reference' => ['required', 'string', 'max:240'],
            'confirmed' => ['required', 'accepted'],
        ]);
        $selection = array_map(function (string $row): array {
            [$service, $version, $sha, $status] = explode(':', $row);

            return ['service_id' => (int) $service, 'version_id' => (int) $version, 'sha256' => $sha, 'status' => $status];
        }, $data['selection']);
        $logos->applySelection($selection, $request->user(), $data['operation'], $data['reference']);

        return to_route('admin.services.index')->with('status', trans_choice('catalog.logo_batch_saved', count($selection)));
    }

    public function logo(CatalogService $service): Response
    {
        abort_unless($service->approvedLogo?->sha256 === $service->logo_sha256, 404);

        return $this->image($service->publishedLogoBytes());
    }

    private function image(?string $bytes): Response
    {
        abort_if($bytes === null, 404);

        return response($bytes,200,[
            'Content-Type'=>'image/png','X-Content-Type-Options'=>'nosniff',
            'Cache-Control'=>'no-store, private',
        ]);
    }

    private function lockImport(): void
    {
        DB::table('settings')->where('key','catalog_import')->lockForUpdate()->sole();
    }
}
