<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\MuestraErroresCatalogo;
use App\Domain\Catalogo\ImportadorCatalogo;
use App\Domain\Catalogo\ValidadorCatalogo;
use Illuminate\Console\Command;
use Throwable;

class CatalogoImportar extends Command
{
    use MuestraErroresCatalogo;

    protected $signature = 'catalogo:importar
        {--file= : Ruta del CSV del catálogo}
        {--images= : Carpeta de imágenes}
        {--licencias= : Ruta del archivo de licencias}
        {--sucursal= : ID de la sucursal destino}
        {--esperados= : Cantidad exacta de productos esperados}
        {--permitir-sin-imagen : Permite filas sin imagen}
        {--dry-run : Valida y muestra el resultado sin escribir}
        {--force : Permite ejecutar en producción}';

    protected $description = 'Importa el catálogo inicial de forma idempotente y sin sobrescribir datos';

    public function handle(ValidadorCatalogo $validador, ImportadorCatalogo $importador): int
    {
        $sucursal = $this->option('sucursal');

        if ($sucursal === null || ! ctype_digit((string) $sucursal)) {
            $this->error('Indica la sucursal destino con --sucursal=ID.');

            return self::FAILURE;
        }

        if (app()->environment('production') && ! $this->option('force') && ! $this->option('dry-run')) {
            $this->error('Estás en producción. Respalda la base y storage, y vuelve a ejecutar con --force.');

            return self::FAILURE;
        }

        $esperados = $this->option('esperados');
        if ($esperados !== null && ! ctype_digit((string) $esperados)) {
            $this->error('La opción --esperados debe ser un número entero.');

            return self::FAILURE;
        }

        $archivo = $this->option('file') ?: database_path('data/catalogo_minisuper_bolivia.csv');
        $imagenes = $this->option('images') ?: database_path('data/catalogo-imagenes');
        $licencias = $this->option('licencias') ?: database_path('data/LICENCIAS.csv');

        $validacion = $validador->validar(
            $archivo,
            $imagenes,
            $licencias,
            $esperados !== null ? (int) $esperados : null,
            (bool) $this->option('permitir-sin-imagen'),
        );

        if (! $validacion->esValido()) {
            $this->error('El catálogo no pasó la validación. No se importó nada.');
            $this->mostrarErroresCatalogo($validacion->errores);

            return self::FAILURE;
        }

        try {
            $resultado = $importador->importar(
                $validacion,
                $imagenes,
                (int) $sucursal,
                (bool) $this->option('dry-run'),
            );
        } catch (Throwable $e) {
            $this->error('No se importó nada: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Concepto', 'Cantidad'], [
            [$resultado->dryRun ? 'Productos a crear' : 'Productos creados', $resultado->creados],
            ['Productos omitidos (ya existían)', $resultado->omitidos],
            [$resultado->dryRun ? 'Departamentos a crear' : 'Departamentos creados', $resultado->departamentosCreados],
            [$resultado->dryRun ? 'Proveedores a crear' : 'Proveedores creados', $resultado->proveedoresCreados],
            [$resultado->dryRun ? 'Imágenes a copiar' : 'Imágenes copiadas', $resultado->imagenesCopiadas],
            [$resultado->dryRun ? 'Imágenes a reutilizar' : 'Imágenes reutilizadas', $resultado->imagenesReutilizadas],
            [$resultado->dryRun ? 'Lotes a crear' : 'Lotes creados', $resultado->lotesCreados],
            [$resultado->dryRun ? 'Movimientos de Kardex a crear' : 'Movimientos de Kardex', $resultado->movimientosKardex],
        ]);

        if ($resultado->datosDistintos !== []) {
            $this->warn('Estos códigos ya existían con datos distintos y no se modificaron:');

            foreach (array_slice($resultado->datosDistintos, 0, 10) as $codigo) {
                $this->line(' - '.$codigo);
            }

            if (count($resultado->datosDistintos) > 10) {
                $this->line(' ... y '.(count($resultado->datosDistintos) - 10).' más.');
            }
        }

        if ($resultado->dryRun) {
            $this->info('Simulación completada: no se escribió en la base ni en storage.');
        } else {
            $this->info('Importación completada.');
        }

        return self::SUCCESS;
    }
}
