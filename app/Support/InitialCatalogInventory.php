<?php

/* Nota de aprendizaje. Verifica los manifiestos y originales antes de entregar versiones privadas al importador. */

namespace App\Support;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

final class InitialCatalogInventory
{
    public const BATCH = 'ADR-037 / FIX-0010';
    public const DIRECTORY = 'catalog-initial';
    public const NOVA_DIRECTORY = 'catalog-nova';

    private const SHA256 = [
        'catalog.json' => '8baa16d6b9ffb3cea71c01a71bde3b9d441bd76d8c09a740f3dace6786cf5510',
        'categories.json' => 'ee47645df025d4d20de72dd2606f4d81f3fae83d7e21d5e1504945ae7cd9d457',
        'services-150.json' => 'e0888aae469fa155fe7b4391c789898ba667abc0d80b52f1c1cf058171f20271',
        'fuentes-150.csv' => 'cc6bff0de6d533a9ea40645ed2596be55be778745cf0b0c5739e71c971410e20',
    ];

    public function __construct(private ReadCatalogPng $reader) {}

    public function readForProduction(string $path): array
    {
        return $this->readPackage($path, null, production: true);
    }

    /**
     * The optional distributed file is used only by the checkout's existing private review mode.
     * The installation mode reads all four sealed inputs from the private package.
     */
    public function read(string $path, ?string $distributedFile = null): array
    {
        return $this->readPackage($path, $distributedFile);
    }

    /** Lee el catálogo conciliado y prepara entradas verificadas. No escribe en MariaDB ni en el disco de la aplicación. */
    public function readNova(string $path, string $inventorySha): array
    {
        $root = realpath($path);
        if ($root === false || is_link($path) || ! is_dir($root)) {
            throw new RuntimeException('Falta el lote privado de Nova.');
        }

        $bytes = $this->readFile($this->file($root, 'catalogo-conciliado.json'), 4 * 1024 * 1024);
        if (! hash_equals($inventorySha, hash('sha256', $bytes))) {
            throw new RuntimeException('La huella del catálogo conciliado no coincide.');
        }

        $input = $this->json($bytes);
        $categories = array_values($input['categories'] ?? []);
        $slug = 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/D';
        $entries = $input['services'] ?? [];
        Validator::make(['categories' => $categories, 'services' => $entries], [
            'categories' => ['required','array','size:9'],
            'categories.*.slug' => ['required','string','max:80',$slug,'distinct:strict'],
            'services' => ['required','array','size:300','list'],
            'services.*.slug' => ['required','string','max:80',$slug,'distinct:strict'],
            'services.*.name' => ['required','string','max:160'],
            'services.*.category_slug' => ['required','string',Rule::in(array_column($categories, 'slug'))],
            'services.*.aliases' => ['present','array','max:20','list'],
            'services.*.aliases.*' => ['required','string','max:160'],
            'services.*.mark' => ['required','array'],
            'services.*.mark.sha256' => ['required','regex:/\A[a-f0-9]{64}\z/D','distinct:strict'],
            'services.*.mark.source_url' => ['required','url:https','max:500'],
            'services.*.mark.declared_terms' => ['present','nullable','string','max:500'],
            'services.*.mark.declared_author' => ['present','nullable','string','max:240'],
            'services.*.mark.provider' => ['required','string','max:80'],
            'services.*.mark.dimensions' => ['required','array','size:2','list'],
            'services.*.mark.dimensions.*' => ['required','integer','between:16,512'],
        ])->validate();

        $services = $marks = $aliases = [];
        foreach ($entries as $entry) {
            $key = $entry['slug'];
            $category = $entry['category_slug'];
            $mark = $entry['mark'];
            $relative = "logos/{$category}/{$key}.png";
            if (($mark['path'] ?? null) !== $relative) {
                throw new RuntimeException("La ruta del PNG difiere para {$key}.");
            }
            // Se conserva el original verificado, incluido el perfil de color admitido por el lector de PNG.
            $png = $this->readFile($this->file($root, $relative), 262144);
            if (! hash_equals($mark['sha256'], hash('sha256', $png))
                || $this->reader->readBytes($png, preserveColorProfile: true) !== $png
                || array_slice(getimagesizefromstring($png), 0, 2) !== $mark['dimensions']) {
                throw new RuntimeException("El PNG original no coincide para {$key}.");
            }
            $services[] = ['slug' => $key, 'name' => $entry['name'], 'category_slug' => $category];
            $aliases[$key] = $entry['aliases'];
            $marks[$key] = ['bytes' => $png, 'sha256' => $mark['sha256'], 'metadata' => [
                'source' => $mark['source_url'],
                'terms' => $mark['declared_terms'] ?? 'Pendiente de revisión de uso para esta versión y destino.',
                'attribution' => $mark['declared_author'],
                'provenance' => [
                    'batch' => 'TASK-0039 / Nova', 'inventory_sha256' => $inventorySha,
                    'input_sha256' => $mark['sha256'], 'provider' => $mark['provider'],
                    'terms_url' => $mark['terms_url'] ?? null, 'inventory_mark' => $mark,
                    'commercial_reference' => ['website' => $entry['website'], 'pricing' => $entry['pricing']],
                ],
            ]];
        }

        return ['catalog' => ['categories' => $categories, 'services' => $services], 'marks' => $marks, 'aliases' => $aliases];
    }

    private function readPackage(string $path, ?string $distributedFile, bool $production = false): array
    {
        $root = realpath($path);
        if ($root === false || is_link($path) || ! is_dir($root)) {
            throw new RuntimeException('The private catalog package directory is unavailable.');
        }

        $catalog = $this->json($this->sealed('catalog.json', $distributedFile ?? $this->file($root, 'catalog.json')));
        $categories = $this->json($this->sealed('categories.json', $this->file($root, 'categories.json')));
        $rows = $this->json($this->sealed('services-150.json', $this->file($root, 'services-150.json')));
        $sources = $this->sources($this->sealed('fuentes-150.csv', $this->file($root, 'fuentes-150.csv')));
        $distributed = array_column($catalog['services'], null, 'slug');
        $categoryMap = array_column($catalog['categories'], null, 'slug');
        if (count($distributed) !== 150 || count($catalog['services']) !== 150 || count($rows) !== 150
            || count($sources) !== 150 || count($categoryMap) !== 9 || count($catalog['categories']) !== 9
            || count($categories) !== 9 || count(array_unique(array_column($categories, 'slug'))) !== 9) {
            throw new RuntimeException('The catalog, categories and source inventories have inconsistent counts.');
        }
        foreach ($categories as $category) {
            $entry = $categoryMap[$category['slug']] ?? null;
            if ($entry === null || $entry['name_es'] !== $category['name'] || $entry['sort_order'] !== $category['sort_order']
                || $category['active'] !== true) {
                throw new RuntimeException('The category inventory does not match the distributed catalog.');
            }
        }

        $marks = [];
        foreach ($rows as $row) {
            $slug = $row['slug'];
            $entry = $distributed[$slug] ?? null;
            $source = $sources[$slug] ?? null;
            $origin = $row['logo_source'];
            if (isset($marks[$slug]) || $entry === null || $source === null || $entry['name'] !== $row['name']
                || $entry['category_slug'] !== $row['category_slug'] || ! isset($categoryMap[$row['category_slug']])
                || $source['servicio'] !== $row['name'] || $source['origen'] !== $origin['source_url']
                || $source['proveedor'] !== $origin['provider'] || $source['tipo'] !== $origin['asset_kind']
                || $source['licencia / estado'] !== $origin['license_status']
                || $row['logo'] !== 'logos/'.$row['category_slug'].'/'.$slug.'.png'
                || ! preg_match('#\Alogos/[a-z0-9-]+/[a-z0-9-]+\.png\z#D', $row['logo'])
                || ! filter_var($origin['source_url'], FILTER_VALIDATE_URL) || ! str_starts_with($origin['source_url'], 'https://')
                || strlen($origin['source_url']) > 500 || blank($origin['license_status']) || mb_strlen($origin['license_status']) > 500
                || mb_strlen($source['autor declarado']) > 240
                || ($source['condiciones / licencia URL'] !== '' && ! filter_var($source['condiciones / licencia URL'], FILTER_VALIDATE_URL))) {
                throw new RuntimeException("Catalog inventory identity or provenance mismatch for {$slug}.");
            }
            $hash = $row['logo_sha256'];
            if (! hash_equals($source['sha256 archivo'], $hash)) {
                throw new RuntimeException("Sealed PNG digests disagree for {$slug}.");
            }
            $mark = [
                'slug' => $slug,
                'name' => $entry['name'],
                'category' => $entry['category_slug'],
                'path' => $row['logo'],
                'dimensions' => $row['logo_dimensions'],
                'sha256' => $hash,
                'metadata' => [
                    'source' => $origin['source_url'],
                    'terms' => $origin['license_status'],
                    'attribution' => $source['autor declarado'] ?: null,
                    'provenance' => array_filter([
                        'input_sha256' => $hash,
                        'author' => $source['autor declarado'],
                        'terms_url' => $source['condiciones / licencia URL'],
                        'source_page' => $source['página de fuente'],
                        'publisher_site' => $origin['publisher_site'] ?? null,
                        'provider' => $origin['provider'],
                        'asset_kind' => $origin['asset_kind'],
                        'retrieved_on' => $origin['retrieved_on'] ?? null,
                        'transformation' => $origin['transformation'] ?? null,
                        'source_file_sha256' => $origin['input_sha256'] ?? null,
                        'source_note' => $source['nota'] ?: ($origin['note'] ?? null),
                    ], fn ($value) => filled($value)),
                ],
            ];
            $original = $this->readFile($this->file($root, $row['logo']), 262144);
            if (! hash_equals($hash, hash('sha256', $original))) {
                throw new RuntimeException("Private PNG digest mismatch for {$slug}.");
            }
            $bytes = $this->reader->readBytes($original, preserveColorProfile: $production);
            if (array_slice(getimagesizefromstring($bytes), 0, 2) !== $mark['dimensions']) {
                throw new RuntimeException("Private PNG dimensions do not match for {$slug}.");
            }
            $mark['sha256'] = hash('sha256', $bytes);
            if ($production) {
                if (! hash_equals($hash, $mark['sha256'])) {
                    throw new RuntimeException("The validated PNG differs from the original for {$slug}.");
                }
                $mark['metadata']['provenance']['owner_authorization'] = InitialCatalogRights::restrictedApproval($slug, $hash);
            }
            $marks[$slug] = $mark + ['bytes' => $bytes];
        }

        return ['catalog' => $catalog, 'marks' => $marks, 'reserved' => []];
    }

    private function json(string $bytes): array
    {
        return json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
    }

    private function sealed(string $name, string $path): string
    {
        $bytes = $this->readFile($path, 524288);
        if (! hash_equals(self::SHA256[$name], hash('sha256', $bytes))) {
            throw new RuntimeException("Sealed catalog input does not match: {$name}.");
        }

        return $bytes;
    }

    private function readFile(string $path, int $limit): string
    {
        $bytes = is_file($path) && ! is_link($path) ? @file_get_contents($path, length: $limit + 1) : false;
        if (! is_string($bytes) || strlen($bytes) > $limit) {
            throw new RuntimeException('Unreadable or oversized catalog input: '.basename($path));
        }

        return $bytes;
    }

    private function file(string $root, string $name): string
    {
        $path = $root;
        foreach (explode('/', $name) as $component) {
            $path .= DIRECTORY_SEPARATOR.$component;
            if (is_link($path)) {
                throw new RuntimeException("A linked catalog input is not allowed: {$name}.");
            }
        }
        $resolved = realpath($path);
        if ($resolved === false || ! str_starts_with($resolved, $root.DIRECTORY_SEPARATOR) || ! is_file($resolved)) {
            throw new RuntimeException("The private catalog input is missing: {$name}.");
        }

        return $resolved;
    }

    private function sources(string $bytes): array
    {
        $csv = fopen('php://temp', 'w+b');
        fwrite($csv, $bytes);
        rewind($csv);
        try {
            $header = fgetcsv($csv, escape: '');
            $columns = ['slug','servicio','proveedor','tipo','origen','página de fuente','autor declarado',
                'licencia / estado','condiciones / licencia URL','nota','sha256 archivo'];
            if ($header !== $columns) {
                throw new RuntimeException('Unexpected columns in the private source inventory.');
            }
            $sources = [];
            while (($row = fgetcsv($csv, escape: '')) !== false) {
                if (count($row) !== count($header) || isset($sources[$row[0]])) {
                    throw new RuntimeException('Invalid or repeated row in the private source inventory.');
                }
                $sources[$row[0]] = array_combine($header, $row);
            }

            return $sources;
        } finally {
            fclose($csv);
        }
    }
}
