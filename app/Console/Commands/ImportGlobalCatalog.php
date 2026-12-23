<?php

namespace App\Console\Commands;

use App\Models\CatalogService;
use App\Models\User;
use App\Services\CatalogLogos;
use App\Services\ImportCatalog;
use App\Support\InitialCatalogInventory;
use App\Support\InitialCatalogRights;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class ImportGlobalCatalog extends Command
{
    protected $signature = 'zanev:catalog-import
        {--review-as= : ID of the operator requesting private logo review}
        {--publish-initial-as= : ID of the operator installing the sealed ADR-037 catalog}
        {--preview-initial-as= : ID of the operator previewing the sealed catalog and credits}
        {--repair-initial-credits-as= : ID of the operator repairing credits on exact active versions}
        {--destination= : localhost or production. Defaults to the application environment}
        {--rollback-initial-as= : ID of the operator returning selected ADR-037 publications}
        {--publication-audit=* : Publication audit ID to return, repeated for each selected version}
        {--json : Emit the initial publication reconciliation as JSON}';

    protected $description = 'Import the distributed ZanevSpace catalog, queue private review or install ADR-037';

    public function handle(ImportCatalog $import, CatalogLogos $logos, InitialCatalogInventory $inventory, InitialCatalogRights $rights): int
    {
        foreach (['review-as', 'publish-initial-as', 'preview-initial-as', 'repair-initial-credits-as', 'rollback-initial-as', 'destination'] as $name) {
            if ($this->option($name) === null && $this->input->hasParameterOption('--'.$name, true)) {
                $this->error('Missing value for --'.$name.'.');

                return self::FAILURE;
            }
        }

        $reviewer = $this->option('review-as');
        $publisher = $this->option('publish-initial-as');
        $previewer = $this->option('preview-initial-as');
        $repairer = $this->option('repair-initial-credits-as');
        $returner = $this->option('rollback-initial-as');
        $profile = $this->option('destination');
        $destination = $profile ?? (app()->isProduction() ? 'production' : 'localhost');
        $auditIds = $this->option('publication-audit');
        $modes = array_filter([$reviewer, $publisher, $previewer, $repairer, $returner], fn ($value) => $value !== null);
        $isSealedMode = $publisher !== null || $previewer !== null || $repairer !== null;
        if (count($modes) > 1 || ($this->option('json') && ! $isSealedMode && $returner === null)
            || (app()->isProduction() && ($destination !== 'production' || $reviewer !== null))
            || ($profile !== null && (! $isSealedMode || ! in_array($profile, InitialCatalogRights::DESTINATIONS, true)))
            || ($returner === null && $auditIds)
            || ($returner !== null && (! $auditIds || count($auditIds) !== count(array_unique($auditIds))
                || array_filter($auditIds, fn ($id) => ! preg_match('/\A[1-9][0-9]{0,15}\z/D', (string) $id))))) {
            $this->error('Select a single catalog operation. Returning a publication requires explicit, distinct audit IDs.');

            return self::FAILURE;
        }

        $distributedFile = database_path('data/catalog.json');
        if (! $modes) {
            $input = json_decode(file_get_contents($distributedFile), true, flags: JSON_THROW_ON_ERROR);
            $this->describeImport($import->run($input));

            return self::SUCCESS;
        }

        $id = (string) reset($modes);
        $operator = ctype_digit($id) ? User::find($id) : null;
        if (! $operator?->hasAccessPermission('manage-catalog')) {
            $this->error('An active, verified catalog operator is required.');

            return self::FAILURE;
        }

        try {
            if ($returner !== null) {
                $results = [];
                foreach ($auditIds as $auditId) {
                    $results[] = ['publication_audit_id' => (int) $auditId, 'result' => $logos->rollbackInitial((int) $auditId, $operator)];
                }
                $this->line(json_encode(['batch' => InitialCatalogInventory::BATCH, 'results' => $results], JSON_THROW_ON_ERROR));

                return array_diff(array_column($results, 'result'), ['rolled_back', 'already_rolled_back']) ? self::FAILURE : self::SUCCESS;
            }

            if ($reviewer !== null) {
                $checkout = base_path('.ia/design/service-catalog');
                $input = $inventory->read($checkout, $distributedFile);
                $added = $import->run($input['catalog']);
                $services = CatalogService::whereIn('slug', array_keys($input['marks']))->get()->keyBy('slug');
                $queued = 0;
                foreach ($input['marks'] as $slug => $mark) {
                    $queued += (int) $logos->submit($services->get($slug), $operator, $mark['metadata'], $mark['bytes']);
                    if ($mark['sha256'] !== $mark['metadata']['provenance']['input_sha256']) {
                        $this->line("Normalized {$slug}: {$mark['metadata']['provenance']['input_sha256']} → {$mark['sha256']}");
                    }
                }
                $this->info("Added private mark versions: {$queued}.");
                $this->describeImport($added);

                return self::SUCCESS;
            }

            $package = Storage::disk('local')->path(InitialCatalogInventory::DIRECTORY);
            $input = $destination === 'production'
                ? $inventory->readForProduction($package)
                : $inventory->read($package);

            if ($previewer !== null || $repairer !== null) {
                return $this->credits($input, $operator, $logos, $rights, $destination, $repairer !== null);
            }

            return $this->publish($input, $operator, $import, $logos, $rights, $destination);
        } catch (ValidationException|\RuntimeException $error) {
            $this->error('Catalog operation did not complete: '.$error->getMessage());

            return self::FAILURE;
        }
    }

    private function credits(array $input, User $operator, CatalogLogos $logos, InitialCatalogRights $rights, string $destination, bool $repair): int
    {
        $rows = [];
        foreach ($input['marks'] as $mark) {
            $decision = $rights->decision($mark);
            $row = $this->publicationRow($mark, $decision);
            $rows[] = $row + ($decision['destinations'][$destination] === 'eligible_with_credit'
                ? $logos->initialCreditStatus($operator, $mark, $repair)
                : ['result' => 'private_review']);
        }

        $counts = array_count_values(array_column($rows, 'result'));
        $summary = [
            'batch' => InitialCatalogInventory::BATCH, 'destination' => $destination,
            'mode' => $repair ? 'repair_credit' : 'preview', 'results' => $counts,
            'reserved_without_import' => count($input['reserved']),
            'eligibility' => array_count_values(array_map(fn ($row) => $row['decision']['destinations'][$destination], $rows)),
        ];
        $this->line(json_encode(['summary' => $summary, 'services' => $rows], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $repair && array_intersect(['version_conflict', 'storage_conflict', 'credit_conflict'], array_keys($counts))
            ? self::FAILURE : self::SUCCESS;
    }

    private function publicationRow(array $mark, array $decision): array
    {
        return [
            'slug' => $mark['slug'], 'name' => $mark['name'], 'category' => $mark['category'],
            'original' => $mark['path'], 'dimensions' => $mark['dimensions'], 'validation' => 'valid',
            'source' => $mark['metadata']['source'], 'source_terms' => $mark['metadata']['terms'],
            'provenance' => $mark['metadata']['provenance'], 'validated_sha256' => $mark['sha256'],
            'decision' => $decision,
        ];
    }

    private function publish(array $input, User $operator, ImportCatalog $import, CatalogLogos $logos, InitialCatalogRights $rights, string $destination): int
    {
        $added = $import->runInitial($input['catalog'], $input['marks']);
        $results = [];
        $incomplete = false;
        foreach ($input['marks'] as $slug => $mark) {
            $decision = $rights->decision($mark);
            $entry = $this->publicationRow($mark, $decision);
            $decision['publish'] = $decision['destinations'][$destination] === 'eligible_with_credit';

            if ($incomplete) {
                $results[] = $entry + ['result' => 'not_processed'];
                continue;
            }
            if (isset($added['conflicts'][$slug])) {
                $results[] = $entry + ['result' => $added['conflicts'][$slug]];
                continue;
            }
            try {
                $results[] = $entry + $logos->installInitial($added['ids'][$slug], $operator, $mark, $decision);
            } catch (Throwable $failure) {
                $incomplete = true;
                $results[] = $entry + ['result' => 'interrupted', 'error_type' => $failure::class];
            }
        }

        $counts = array_count_values(array_column($results, 'result'));
        $complete = ! $incomplete && ! isset($counts['storage_conflict']);
        $summary = [
            'batch' => InitialCatalogInventory::BATCH, 'destination' => $destination,
            'operator_id' => $operator->id, 'finished_at' => now()->toIso8601String(), 'complete' => $complete,
            'added_categories' => $added['categories'], 'added_services' => $added['services'],
            'added_versions' => collect($results)->where('created', true)->count(),
            'reserved_without_import' => count($input['reserved']),
            'results' => $counts,
        ];
        if ($this->option('json')) {
            $this->line(json_encode(['summary' => $summary, 'services' => $results], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } else {
            $this->describeImport($added);
            foreach ($results as $row) {
                $this->line("{$row['slug']} · {$row['result']} · {$row['validated_sha256']}");
            }
            $this->line(json_encode($summary, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        }

        return $complete ? self::SUCCESS : self::FAILURE;
    }

    private function describeImport(array $counts): void
    {
        $this->info("Added categories: {$counts['categories']}; added services: {$counts['services']}.");
    }
}
