<?php

/* Nota de aprendizaje. El operador selecciona la identidad del lote privado. El comando solo se habilita en Nova local. */

namespace App\Console\Commands;

use App\Models\User;
use App\Services\CatalogLogos;
use App\Services\ImportCatalog;
use App\Support\InitialCatalogInventory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ImportNovaCatalog extends Command
{
    protected $signature = 'zanev:catalog-import-nova {--as= : ID del operador de catálogo} {--sha256= : Huella del inventario conciliado}';

    protected $description = 'Importa el catálogo conciliado de Nova y conserva los originales en revisión privada';

    public function handle(InitialCatalogInventory $inventory, ImportCatalog $import, CatalogLogos $logos): int
    {
        $sha = $this->option('sha256');
        $id = (string) $this->option('as');
        if (! $this->isNova() || ! is_string($sha) || ! preg_match('/\A[a-f0-9]{64}\z/D', $sha)
            || ! preg_match('/\A[1-9][0-9]{0,15}\z/D', $id)) {
            $this->error('Indica el operador y el SHA-256 en un entorno Nova local.');

            return self::FAILURE;
        }

        // El proceso web necesita leer los mismos archivos privados con los permisos del almacenamiento local.
        $storage = Storage::disk('local')->path('.');
        if (! function_exists('posix_geteuid') || posix_geteuid() === 0 || posix_geteuid() !== @fileowner($storage)) {
            $this->error('Ejecuta la importación con el usuario propietario del almacenamiento web de Nova.');

            return self::FAILURE;
        }

        try {
            // Se verifica el destino efectivo y el permiso antes de leer un archivo del lote.
            $actual = DB::selectOne('SELECT DATABASE() AS target')->target;
            if ($actual !== DB::connection()->getDatabaseName()) {
                throw new \RuntimeException('La base efectiva difiere de Nova.');
            }
            $operator = User::find($id);
            if (! $operator?->hasAccessPermission('manage-catalog')) {
                $this->error('Se requiere un operador activo y verificado con gestión de catálogo.');

                return self::FAILURE;
            }
            $bundle = $inventory->readNova(Storage::disk('local')->path(InitialCatalogInventory::NOVA_DIRECTORY), $sha);
            $result = $logos->queueNova($import, $bundle, $operator);
        } catch (Throwable $failure) {
            // Los errores inesperados se acotan al tipo. Evita imprimir consultas o rutas privadas.
            $message = get_class($failure) === \RuntimeException::class ? $failure->getMessage() : $failure::class;
            $this->error('La importación de Nova no se completó. '.$message);

            return self::FAILURE;
        }

        $this->line(json_encode(['inventory_sha256' => $sha] + $result, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }

    private function isNova(): bool
    {
        return app()->environment('local') && config('app.name') === 'ZanevSpace Nova'
            && config('app.url') === 'http://127.0.0.1:8195'
            && DB::connection()->getDriverName() === 'mariadb' && DB::connection()->getConfig('host') === 'nova-db'
            && in_array(DB::connection()->getDatabaseName(), ['zanevspace_nova_dev', 'zanevspace_nova_qa'], true);
    }
}
