<?php

namespace App\Support;

use RuntimeException;

final class InitialCatalogInventory
{
    public const BATCH = 'ADR-037 / FIX-0010';
    public const DIRECTORY = 'catalog-initial';

    private const SHA256 = [
        'catalog.json' => '8baa16d6b9ffb3cea71c01a71bde3b9d441bd76d8c09a740f3dace6786cf5510',
        'categories.json' => 'ee47645df025d4d20de72dd2606f4d81f3fae83d7e21d5e1504945ae7cd9d457',
        'services-150.json' => 'e0888aae469fa155fe7b4391c789898ba667abc0d80b52f1c1cf058171f20271',
        'fuentes-150.csv' => 'cc6bff0de6d533a9ea40645ed2596be55be778745cf0b0c5739e71c971410e20',
    ];

    public function __construct(private ReadCatalogPng $reader, private InitialCatalogRights $rights) {}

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

        $marks = $reserved = [];
        foreach ($rows as $row) {
            $slug = $row['slug'];
            $entry = $distributed[$slug] ?? null;
            $source = $sources[$slug] ?? null;
            $origin = $row['logo_source'];
            if (isset($marks[$slug]) || isset($reserved[$slug]) || $entry === null || $source === null || $entry['name'] !== $row['name']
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
            // Both the rights decision and the expected digest come from the sealed inventory.
            if ($production && $this->rights->decision($mark)['destinations']['production'] !== 'eligible_with_credit') {
                $reserved[$slug] = $hash;
                continue;
            }

            $original = $this->readFile($this->file($root, $row['logo']), 262144);
            if (! hash_equals($hash, hash('sha256', $original))) {
                throw new RuntimeException("Private PNG digest mismatch for {$slug}.");
            }
            $bytes = $this->reader->readBytes($original);
            if (array_slice(getimagesizefromstring($bytes), 0, 2) !== $mark['dimensions']) {
                throw new RuntimeException("Private PNG dimensions do not match for {$slug}.");
            }
            $mark['sha256'] = hash('sha256', $bytes);
            if ($production && $this->rights->decision($mark)['destinations']['production'] !== 'eligible_with_credit') {
                throw new RuntimeException("The validated PNG is not approved for production: {$slug}.");
            }
            $marks[$slug] = $mark + ['bytes' => $bytes];
        }

        return ['catalog' => $catalog, 'marks' => $marks, 'reserved' => $reserved];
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
