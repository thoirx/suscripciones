<?php

/* Nota de aprendizaje. Gestiona versiones, revisiones y almacenamiento privado de los PNG del catálogo. */

namespace App\Services;

use App\Models\CatalogLogo;
use App\Models\CatalogService;
use App\Models\User;
use App\Support\InitialCatalogInventory;
use App\Support\InitialCatalogRights;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
use Throwable;

class CatalogLogos
{
    private const STATES = [
        'approve' => ['pending'],
        'reject' => ['pending'],
        'withdraw' => ['approved'],
        'restore' => CatalogLogo::RESTORABLE,
    ];

    public function __construct(private AccessAudit $audit) {}

    public function submit(CatalogService $service, User $operator, array $metadata, string $bytes): bool
    {
        return $this->withFileWrites(function (array &$files) use ($service, $operator, $metadata, $bytes): bool {
            $operator = $this->operator($operator);
            $service = CatalogService::query()->lockForUpdate()->findOrFail($service->id);
            $digest = hash('sha256', $bytes);
            $previous = $service->logoVersions()->where('sha256', $digest)->lockForUpdate()->get();
            if ($previous->isNotEmpty()) {
                if ($metadata['provenance'] ?? null) {
                    foreach ($previous as $logo) {
                        $this->completeProvenance($logo, $metadata, $operator);
                    }
                }

                return false;
            }

            $this->createPending($service, $operator, $metadata, $bytes, $digest, $files);

            return true;
        });
    }

    /** Añade versiones de Nova por huella y comparte una sola transacción con su catálogo y auditoría. */
    public function queueNova(ImportCatalog $import, array $bundle, User $actor): array
    {
        return $this->withFileWrites(function (array &$files) use ($import, $bundle, $actor): array {
            $operator = $this->operator($actor);
            $result = $import->runNova($bundle);
            $services = CatalogService::query()->whereKey(array_values($result['ids']))->lockForUpdate()->get()->keyBy('slug');
            $versions = CatalogLogo::query()->whereIn('catalog_service_id', array_values($result['ids']))
                ->lockForUpdate()->latest('id')->get()->groupBy('catalog_service_id');
            $queued = 0;
            foreach ($bundle['marks'] as $slug => $mark) {
                $service = $services->get($slug);
                $digest = $mark['sha256'];
                $prior = $versions->get($service->id)?->first(fn (CatalogLogo $version): bool =>
                    $version->sha256 === $digest || ($version->provenance['input_sha256'] ?? null) === $digest);
                if ($prior) {
                    // El historial local prevalece. Si la versión previa está dañada, se informa en lugar de sustituirla.
                    $directory = str_starts_with($prior->path, 'catalog-logos/approved/') ? 'approved' : 'quarantine';
                    if (CatalogLogo::readImage($prior->path, $prior->sha256, $directory) === null) {
                        throw new \RuntimeException("La versión anterior no se puede cotejar para {$slug}.");
                    }

                    continue;
                }
                $this->createPending($service, $operator, $mark['metadata'], $mark['bytes'], $digest, $files);
                $queued++;
            }

            return ['categories' => $result['categories'], 'services' => $result['services'],
                'aliases' => $result['aliases'], 'queued_versions' => $queued,
                'preserved_versions' => count($bundle['marks']) - $queued];
        });
    }

    /**
     * Install one previously verified inventory entry. A local decision takes precedence
     * even if its version happens to have the same digest as the distributed PNG.
     */
    public function installInitial(int $serviceId, User $actor, array $mark, array $decision): array
    {
        return $this->withFileWrites(function (array &$files) use ($serviceId, $actor, $mark, $decision): array {
            $operator = $this->operator($actor);
            $service = CatalogService::query()->with('category')->lockForUpdate()->find($serviceId);
            if (! $service || $service->slug !== $mark['slug'] || $service->name !== $mark['name']
                || $service->category?->slug !== $mark['category']) {
                return $this->outcome('service_identity_conflict', $service);
            }
            if (! $service->active || ! $service->category->active) {
                return $this->outcome('disabled', $service);
            }

            $versions = $service->logoVersions()->orderByDesc('id')->lockForUpdate()->get();
            $logo = $versions->firstWhere('sha256', $mark['sha256']);
            if ($service->logo_path !== null || $service->logo_approved_at !== null || $service->logo_sha256 !== null) {
                $active = $logo?->status === 'approved' && $service->logo_sha256 === $mark['sha256'];
                if ($active && $service->publishedLogoBytes() === null) {
                    return $this->outcome('storage_conflict', $service, $logo);
                }

                return $this->outcome($active ? 'already_active' : 'local_decision', $service, $logo ?? $versions->first());
            }
            if ($versions->isNotEmpty() && ($versions->count() !== 1 || $logo?->status !== 'pending')) {
                return $this->outcome('local_decision', $service, $logo ?? $versions->first());
            }
            if ($decision['publish'] && $logo && DB::table('audit_logs')->where([
                'target_type' => 'catalog_logo', 'target_id' => $logo->id, 'action' => 'catalog.logo.rollback_initial',
            ])->exists()) {
                return $this->outcome('local_decision', $service, $logo);
            }

            $metadata = $mark['metadata'];
            if ($logo && ($logo->source !== $metadata['source'] || $logo->terms !== $metadata['terms']
                || ($logo->provenance['input_sha256'] ?? $metadata['provenance']['input_sha256']) !== $metadata['provenance']['input_sha256'])) {
                return $this->outcome('provenance_conflict', $service, $logo);
            }
            if ($logo && CatalogLogo::readImage($logo->path, $mark['sha256'], 'quarantine') === null) {
                return $this->outcome('storage_conflict', $service, $logo);
            }

            $created = $logo === null;
            if ($created) {
                $logo = $this->createPending($service, $operator, $metadata, $mark['bytes'], $mark['sha256'], $files);
            }
            if (! $decision['publish']) {
                if (! $created) {
                    $this->completeProvenance($logo, $metadata, $operator);
                }

                return $this->outcome('private_review', $service, $logo, $created);
            }

            $before = $this->initialState($logo);
            $this->completeProvenance($logo, $metadata, $operator);
            $publication = $this->publicationFor($service, $logo);
            if ($publication === null) {
                $this->unavailable();
            }
            $auditId = $this->publish($service, $logo, $operator, $mark['bytes'], InitialCatalogInventory::BATCH, 'initial', $files, $publication, [
                'created' => $created,
                'before' => $before,
            ]);

            return $this->outcome('published', $service, $logo, $created) + ['publication_audit_id' => $auditId];
        });
    }

    public function initialCreditStatus(User $actor, array $mark, bool $repair): array
    {
        $check = function () use ($actor, $mark, $repair): array {
            $operator = $this->operator($actor);
            $services = CatalogService::available()->where('slug', $mark['slug']);
            $service = ($repair ? $services->lockForUpdate() : $services)->first();
            $versions = $service?->approvedLogo();
            $logo = $repair ? $versions?->lockForUpdate()->first() : $versions?->first();
            if (! $service || ! $logo) {
                return $this->outcome('no_active_version', $service, $logo);
            }
            if ($service->name !== $mark['name'] || $service->category?->slug !== $mark['category']
                || $logo->sha256 !== $mark['sha256'] || $logo->source !== $mark['metadata']['source']
                || $logo->terms !== $mark['metadata']['terms'] || $service->logo_sha256 !== $logo->sha256
                || ($logo->provenance['input_sha256'] ?? null) !== $mark['metadata']['provenance']['input_sha256']) {
                return $this->outcome('version_conflict', $service, $logo);
            }
            if (CatalogLogo::readImage($logo->path, $logo->sha256, 'quarantine') === null || ! $service->hasPublishedLogo()) {
                return $this->outcome('storage_conflict', $service, $logo);
            }

            $publication = $this->publicationFor($service, $logo);
            if ($publication === null) {
                return $this->outcome('private_review', $service, $logo);
            }
            $old = $logo->provenance['publication'] ?? [];
            foreach (array_intersect_key($old, $publication) as $key => $value) {
                if ($publication[$key] !== $value) {
                    return $this->outcome('credit_conflict', $service, $logo);
                }
            }
            if (! array_diff_key($publication, $old)) {
                return $this->outcome('credit_current', $service, $logo);
            }
            if (! $repair) {
                return $this->outcome('would_repair_credit', $service, $logo);
            }

            $logo->update(['provenance' => array_replace($logo->provenance, ['publication' => $old + $publication])]);
            $this->audit->record($operator, 'catalog.logo.repair_credit', 'catalog_logo', $logo->id, [
                'service_id' => $service->id, 'slug' => $service->slug, 'sha256' => $logo->sha256,
                'input_sha256' => $publication['input_sha256'], 'batch' => $publication['batch'],
                'credit' => $publication['credit'], 'result' => 'credit_repaired',
            ]);

            return $this->outcome('credit_repaired', $service, $logo);
        };

        if (! $repair) {
            return $check();
        }

        return DB::transaction(function () use ($check): array {
            $this->lockImport();

            return $check();
        });
    }

    public function rollbackInitial(int $auditId, User $actor): string
    {
        return DB::transaction(function () use ($auditId, $actor): string {
            $this->lockImport();
            $operator = $this->operator($actor);
            $publication = DB::table('audit_logs')->where([
                'id' => $auditId, 'action' => 'catalog.logo.publish_initial', 'target_type' => 'catalog_logo',
            ])->first();
            $change = $publication ? json_decode($publication->changes, true, flags: JSON_THROW_ON_ERROR) : null;
            if (($change['reference'] ?? null) !== InitialCatalogInventory::BATCH || ! isset($change['rollback'])) {
                return 'publication_not_found';
            }

            $later = DB::table('audit_logs')->where('target_type', 'catalog_logo')
                ->where('target_id', $publication->target_id)->where('id', '>', $auditId)->latest('id')->first();
            if ($later?->action === 'catalog.logo.rollback_initial'
                && (json_decode($later->changes, true)['publication_audit_id'] ?? null) === $auditId) {
                return 'already_rolled_back';
            }
            $service = CatalogService::query()->lockForUpdate()->find($change['service_id']);
            $logo = $service?->logoVersions()->lockForUpdate()->find($publication->target_id);
            $rollback = $change['rollback'];
            if ($later || ! $logo || $logo->sha256 !== $change['sha256']
                || [$service->logo_path, $service->logo_sha256, $service->getRawOriginal('logo_approved_at')] !== $rollback['association']
                || $this->initialState($logo) !== $rollback['after']) {
                return 'changed_since_publication';
            }

            $logo->update($rollback['created'] ? ['status' => 'withdrawn'] : $rollback['before']);
            $service->forceFill(['logo_path' => null, 'logo_sha256' => null, 'logo_approved_at' => null])->save();
            $this->audit->record($operator, 'catalog.logo.rollback_initial', 'catalog_logo', $logo->id, [
                'publication_audit_id' => $auditId, 'service_id' => $service->id,
                'sha256' => $logo->sha256, 'result' => $logo->status,
            ]);

            return 'rolled_back';
        });
    }

    public function approve(CatalogService $service, CatalogLogo $candidate, User $operator, string $sha, string $reference): void
    {
        $this->applySelection([[
            'service_id' => $service->id, 'version_id' => $candidate->id, 'sha256' => $sha, 'status' => 'pending',
        ]], $operator, 'approve', $reference);
    }

    public function restore(CatalogService $service, CatalogLogo $candidate, User $operator, string $sha, string $reference, string $expectedStatus): void
    {
        $this->applySelection([[
            'service_id' => $service->id, 'version_id' => $candidate->id, 'sha256' => $sha, 'status' => $expectedStatus,
        ]], $operator, 'restore', $reference);
    }

    public function reject(CatalogService $service, CatalogLogo $candidate, User $operator, string $sha, string $reference): void
    {
        $this->applySelection([[
            'service_id' => $service->id, 'version_id' => $candidate->id, 'sha256' => $sha, 'status' => 'pending',
        ]], $operator, 'reject', $reference);
    }

    public function withdraw(CatalogService $service, User $actor): void
    {
        DB::transaction(function () use ($service, $actor): void {
            $this->lockImport();
            $operator = $this->operator($actor);
            $service = CatalogService::query()->lockForUpdate()->findOrFail($service->id);
            $logo = $service->logoVersions()->where('status', 'approved')->lockForUpdate()->first();
            $this->removePublication($service, $logo, $operator, null);
        }, 3);
    }

    public function applySelection(array $selection, User $actor, string $action, string $reference): void
    {
        $ids = array_column($selection, 'service_id');
        if (! isset(self::STATES[$action]) || ! $ids || count($ids) !== count(array_unique($ids))) {
            $this->unavailable();
        }

        $this->withFileWrites(function (array &$files) use ($selection, $actor, $action, $reference, $ids): void {
            $operator = $this->operator($actor);
            $services = CatalogService::query()->with('category')->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $ready = [];
            foreach ($selection as $row) {
                $service = $services->get($row['service_id']);
                $logo = $service?->logoVersions()->lockForUpdate()->find($row['version_id']);
                if (! $logo || $logo->status !== $row['status'] || ! in_array($logo->status, self::STATES[$action], true)
                    || ! hash_equals($logo->sha256, $row['sha256'])) {
                    $this->unavailable();
                }

                $bytes = $publication = null;
                if ($action === 'approve' || $action === 'restore') {
                    if (! $service->active || ! $service->category?->active) {
                        $this->unavailable();
                    }
                    $publication = $this->publicationFor($service, $logo);
                    if (isset($logo->provenance['input_sha256']) && $publication === null) {
                        throw ValidationException::withMessages(['logo' => __('catalog.logo_rights_pending')]);
                    }
                    $bytes = CatalogLogo::readImage($logo->path, $logo->sha256, 'quarantine');
                    if ($bytes === null) {
                        $this->unavailable();
                    }
                } elseif ($action === 'withdraw') {
                    if ($service->logo_sha256 !== $logo->sha256 || $service->publishedLogoBytes() === null) {
                        $this->unavailable();
                    }
                } elseif (CatalogLogo::readImage($logo->path, $logo->sha256, 'quarantine') === null) {
                    $this->unavailable();
                }
                $ready[] = [$service, $logo, $bytes, $publication];
            }

            foreach ($ready as [$service, $logo, $bytes, $publication]) {
                match ($action) {
                    'approve', 'restore' => $this->publish($service, $logo, $operator, $bytes, $reference, $action, $files, $publication),
                    'reject' => $this->rejectVersion($logo, $operator, $reference),
                    'withdraw' => $this->removePublication($service, $logo, $operator, $reference),
                };
            }
        });
    }

    private function publish(CatalogService $service, CatalogLogo $logo, User $operator, string $bytes, string $reference, string $action, array &$files, ?array $publication, array $rollback = []): int
    {
        $path = $this->writeImage($service->id, 'approved', $logo->sha256, $bytes, $files);
        $previousState = $logo->status;
        $previous = $service->logoVersions()->where('status', 'approved')->lockForUpdate()->first();
        if ($previous) {
            $previous->update(['status' => 'superseded']);
        }

        $timestamp = now();
        $provenance = $publication === null ? $logo->provenance : array_replace($logo->provenance, ['publication' => $publication]);
        $logo->update(['status' => 'approved', 'decided_by' => $operator->id, 'approval_reference' => $reference, 'decided_at' => $timestamp, 'provenance' => $provenance]);
        $service->forceFill(['logo_path' => $path, 'logo_sha256' => $logo->sha256, 'logo_approved_at' => $timestamp])->save();

        $auditAction = match ($action) {
            'initial' => 'catalog.logo.publish_initial',
            'restore' => 'catalog.logo.restore',
            default => 'catalog.logo.approve',
        };
        if ($rollback) {
            $rollback['after'] = $this->initialState($logo);
            $rollback['association'] = [$path, $logo->sha256, $service->getRawOriginal('logo_approved_at')];
        }

        return $this->audit->record($operator, $auditAction, 'catalog_logo', $logo->id, [
            'service_id' => $service->id, 'slug' => $service->slug, 'sha256' => $logo->sha256,
            'input_sha256' => $logo->provenance['input_sha256'] ?? null, 'reference' => $reference,
            'previous_status' => $previousState, 'superseded_version' => $previous?->id, 'result' => 'approved',
        ] + array_intersect_key($publication ?? [], array_flip(['credit', 'owner_authorization']))
            + ($rollback ? ['rollback' => $rollback] : []));
    }

    private function initialState(CatalogLogo $logo): array
    {
        return [
            'status' => $logo->status, 'source' => $logo->source, 'terms' => $logo->terms,
            'attribution' => $logo->attribution, 'decided_by' => $logo->decided_by === null ? null : (int) $logo->decided_by,
            'approval_reference' => $logo->approval_reference, 'decided_at' => $logo->getAttributes()['decided_at'] ?? null,
            'provenance' => $logo->provenance,
        ];
    }

    /**
     * Resuelve la fuente y el crédito que corresponden a los bytes visibles hoy.
     * La información de la cola de revisión y las rutas de almacenamiento quedan en privado.
     */
    public function visibleAttribution(CatalogService $service): ?array
    {
        if (! $service->logo_approved_at) {
            $local = app(PrivateCatalog::class)->version($service);
            return $local && $local['credit']
                ? ['credit' => $local['credit'], 'source' => $local['credit']['source'], 'sha256' => $local['input']]
                : null;
        }

        $version = $service->approvedLogo;
        $publication = $version?->provenance['publication'] ?? [];
        if (! $version || $version->sha256 !== $service->logo_sha256
            || ($publication['output_sha256'] ?? $version->sha256) !== $version->sha256
            || (isset($publication['input_sha256']) && $publication['input_sha256'] !== ($version->provenance['input_sha256'] ?? null))) {
            return null;
        }

        $credit = $publication['credit'] ?? null;
        $source = $credit['source'] ?? $publication['source'] ?? null;
        if (! is_string($source) || ! filter_var($source, FILTER_VALIDATE_URL)
            || ! in_array(parse_url($source, PHP_URL_SCHEME), ['http', 'https'], true)
            || ! $service->hasPublishedLogo()) {
            return null;
        }

        return ['credit' => $credit, 'source' => $source, 'sha256' => $version->sha256];
    }

    /** El detalle administrativo muestra la decisión del inventario sin conceder destinos nuevos. */
    public function reviewDestinations(CatalogService $service, CatalogLogo $version): array
    {
        if (! isset($version->provenance['input_sha256'])) {
            return [];
        }

        return $this->rightsFor($service, $version)['destinations'];
    }

    /** Limita el historial visible a decisiones sobre las versiones seleccionadas y a sus campos de revisión. */
    public function reviewHistory(array $versionIds): array
    {
        return DB::table('audit_logs')->where('target_type', 'catalog_logo')->whereIn('target_id', $versionIds)
            ->whereIn('action', [
                'catalog.logo.submit', 'catalog.logo.approve', 'catalog.logo.publish_initial',
                'catalog.logo.reject', 'catalog.logo.withdraw', 'catalog.logo.restore', 'catalog.logo.rollback_initial',
            ])->latest('id')->limit(100)->get(['target_id','action','created_at','changes'])
            ->map(static function (object $event): array {
                $change = json_decode($event->changes ?? '{}', true) ?: [];

                return [
                    'version' => (int) $event->target_id, 'action' => $event->action, 'date' => $event->created_at,
                    'sha256' => $change['sha256'] ?? null, 'reference' => $change['reference'] ?? null,
                    'previous' => $change['previous_status'] ?? null,
                ];
            })->all();
    }

    private function rightsFor(CatalogService $service, CatalogLogo $version): array
    {
        return app(InitialCatalogRights::class)->decision([
            'slug' => $service->slug, 'name' => $service->name, 'sha256' => $version->sha256,
            'metadata' => ['source' => $version->source, 'provenance' => $version->provenance],
        ]);
    }

    private function publicationFor(CatalogService $service, CatalogLogo $logo): ?array
    {
        if (! isset($logo->provenance['input_sha256'])) {
            return null;
        }
        $decision = $this->rightsFor($service, $logo);
        if (! $decision['publish']) {
            return null;
        }

        return [
            'batch' => InitialCatalogInventory::BATCH,
            'evidence' => $decision['evidence'],
            'credit' => $decision['credit'] ?? null,
            'source' => $logo->source,
            'terms' => $logo->terms,
            'transformation' => $logo->provenance['transformation'] ?? null,
            'input_sha256' => $logo->provenance['input_sha256'],
            'output_sha256' => $logo->sha256,
        ] + array_intersect_key($decision, ['owner_authorization' => true]) + ($logo->provenance['publication'] ?? []);
    }

    private function rejectVersion(CatalogLogo $logo, User $operator, string $reference): void
    {
        $logo->update(['status' => 'rejected', 'decided_by' => $operator->id, 'approval_reference' => $reference, 'decided_at' => now()]);
        $this->audit->record($operator, 'catalog.logo.reject', 'catalog_logo', $logo->id, [
            'sha256' => $logo->sha256, 'reference' => $reference, 'result' => 'rejected',
        ]);
    }

    private function removePublication(CatalogService $service, ?CatalogLogo $logo, User $operator, ?string $reference): void
    {
        if ($logo) {
            $logo->update(['status' => 'withdrawn']);
            $this->audit->record($operator, 'catalog.logo.withdraw', 'catalog_logo', $logo->id, [
                'sha256' => $logo->sha256, 'reference' => $reference, 'result' => 'withdrawn',
            ]);
        }
        $service->forceFill(['logo_path' => null, 'logo_sha256' => null, 'logo_approved_at' => null])->save();
    }

    private function createPending(CatalogService $service, User $operator, array $metadata, string $bytes, string $digest, array &$files): CatalogLogo
    {
        $path = $this->writeImage($service->id, 'quarantine', $digest, $bytes, $files);
        $logo = $service->logoVersions()->create($metadata + [
            'path' => $path, 'sha256' => $digest, 'submitted_by' => $operator->id, 'status' => 'pending',
        ]);
        $this->audit->record($operator, 'catalog.logo.submit', 'catalog_logo', $logo->id, ['sha256' => $digest]);

        return $logo;
    }

    private function completeProvenance(CatalogLogo $logo, array $metadata, User $operator): void
    {
        foreach (['source', 'terms', 'attribution'] as $field) {
            if (blank($logo->{$field}) && filled($metadata[$field] ?? null)) {
                $logo->{$field} = $metadata[$field];
            }
        }
        $old = array_filter($logo->provenance ?? [], fn ($value) => filled($value));
        $logo->provenance = $old + $metadata['provenance'];

        if ($logo->isDirty()) {
            $logo->save();
            $this->audit->record($operator, 'catalog.logo.enrich', 'catalog_logo', $logo->id, ['sha256' => $logo->sha256]);
        }
    }

    private function writeImage(int $serviceId, string $directory, string $sha, string $bytes, array &$files): string
    {
        // A retry can reuse a complete file left between the rename and the database commit.
        $id = Uuid::uuid5(Uuid::NAMESPACE_OID, "zanevspace/catalog/{$directory}/{$serviceId}/{$sha}");
        $path = "catalog-logos/{$directory}/{$id}.png";
        $disk = Storage::disk('local');
        if ($disk->exists($path)) {
            if (CatalogLogo::readImage($path, $sha, $directory) === null) {
                $this->unavailable();
            }

            return $path;
        }

        $temporary = $path.'.part';
        $files[] = $temporary;
        if (! $disk->put($temporary, $bytes)) {
            throw ValidationException::withMessages(['logo' => __('catalog.logo_storage_error')]);
        }
        $files[] = $path;
        if (! $disk->move($temporary, $path)) {
            throw ValidationException::withMessages(['logo' => __('catalog.logo_storage_error')]);
        }
        if (CatalogLogo::readImage($path, $sha, $directory) === null) {
            $this->unavailable();
        }

        return $path;
    }

    private function withFileWrites(callable $action): mixed
    {
        return DB::transaction(function () use ($action): mixed {
            $this->lockImport();
            $files = [];
            try {
                return $action($files);
            } catch (Throwable $failure) {
                if ($files) {
                    Storage::disk('local')->delete($files);
                }
                throw $failure;
            }
        });
    }

    private function outcome(string $result, ?CatalogService $service, ?CatalogLogo $version = null, bool $created = false): array
    {
        return [
            'result' => $result, 'service_id' => $service?->id, 'version_id' => $version?->id,
            'version_status' => $version?->status, 'version_sha256' => $version?->sha256, 'created' => $created,
        ];
    }

    private function lockImport(): void
    {
        $setting = DB::table('settings')->where('key', 'catalog_import');
        if (DB::connection()->getDriverName() === 'sqlite') {
            // SQLite ignores FOR UPDATE. Acquire its writer lock before writing a PNG.
            $setting->update(['value' => DB::raw('value')]);
        }
        $setting->lockForUpdate()->sole();
    }

    private function operator(User $actor): User
    {
        $fresh = $actor->fresh();
        if (! $fresh?->hasAccessPermission('manage-catalog')) {
            throw new AuthorizationException('An active, verified catalog operator is required.');
        }

        return $fresh;
    }

    private function unavailable(): never
    {
        throw ValidationException::withMessages(['logo' => __('catalog.logo_unavailable')]);
    }
}
