<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\MuestraErroresCatalogo;
use App\Domain\Catalogo\ValidadorCatalogo;
use Illuminate\Console\Command;

class CatalogoValidar extends Command
{
    use MuestraErroresCatalogo;

    protected $signature = 'catalogo:validar
        {--file= : Ruta del CSV del catálogo}
        {--images= : Carpeta de imágenes}
        {--licencias= : Ruta del archivo de licencias}
        {--esperados= : Cantidad exacta de productos esperados}
        {--permitir-sin-imagen : Permite filas sin imagen}';

    protected $description = 'Valida el CSV, las imágenes y las licencias del catálogo inicial';

    public function handle(ValidadorCatalogo $validador): int
    {
        $archivo = $this->option('file') ?: database_path('data/catalogo_minisuper_bolivia.csv');
        $imagenes = $this->option('images') ?: database_path('data/catalogo-imagenes');
        $licencias = $this->option('licencias') ?: database_path('data/LICENCIAS.csv');
        $esperados = $this->option('esperados');

        if ($esperados !== null && ! ctype_digit((string) $esperados)) {
            $this->error('La opción --esperados debe ser un número entero.');

            return self::FAILURE;
        }

        $resultado = $validador->validar(
            $archivo,
            $imagenes,
            $licencias,
            $esperados !== null ? (int) $esperados : null,
            (bool) $this->option('permitir-sin-imagen'),
        );

        $this->info('Productos: '.count($resultado->filas));

        if ($resultado->porDepartamento !== []) {
            $filas = [];
            foreach ($resultado->porDepartamento as $departamento => $cantidad) {
                $filas[] = [$departamento, $cantidad];
            }
            $this->table(['Departamento', 'Productos'], $filas);
        }

        foreach ($resultado->advertencias as $advertencia) {
            $this->warn($advertencia);
        }

        if ($resultado->esValido()) {
            $this->info('Catálogo válido.');

            return self::SUCCESS;
        }

        $this->mostrarErroresCatalogo($resultado->errores);

        return self::FAILURE;
    }
}
