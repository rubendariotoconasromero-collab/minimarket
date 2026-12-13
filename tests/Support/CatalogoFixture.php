<?php

namespace Tests\Support;

use App\Domain\Catalogo\LectorCatalogo;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

trait CatalogoFixture
{
    protected string $catalogoDir = '';

    /**
     * @param  list<array<string, string>>  $filas
     * @param  list<array<string, string>>|null  $licencias
     * @return array{archivo: string, imagenes: string, licencias: string}
     */
    protected function crearEntornoCatalogo(array $filas, ?array $licencias = null): array
    {
        $this->catalogoDir = storage_path('framework/testing/catalogo-'.Str::random(10));
        $imagenes = $this->catalogoDir.'/imagenes';
        File::ensureDirectoryExists($imagenes);

        $archivo = $this->catalogoDir.'/catalogo.csv';
        $this->escribirCsv($archivo, LectorCatalogo::COLUMNAS, array_map(
            fn (array $fila) => array_map(
                fn (string $columna) => $fila[$columna] ?? '',
                LectorCatalogo::COLUMNAS
            ),
            $filas
        ));

        foreach ($filas as $fila) {
            if ($fila['imagen_archivo'] === '') {
                continue;
            }

            $ruta = $imagenes.'/'.$fila['imagen_archivo'];
            if (! is_file($ruta)) {
                $this->escribirImagen($ruta);
            }
        }

        if ($licencias === null) {
            $licencias = [];
            foreach ($filas as $fila) {
                if ($fila['imagen_archivo'] === '') {
                    continue;
                }

                $licencias[] = [
                    'archivo' => $fila['imagen_archivo'],
                    'fuente' => 'Generada para pruebas',
                    'autor' => 'Equipo Minimarket',
                    'licencia' => 'Uso libre en este proyecto',
                    'url' => '',
                ];
            }
        }

        $archivoLicencias = $this->catalogoDir.'/LICENCIAS.csv';
        $this->escribirCsv(
            $archivoLicencias,
            ['archivo', 'fuente', 'autor', 'licencia', 'url'],
            array_map(fn (array $licencia) => [
                $licencia['archivo'] ?? '',
                $licencia['fuente'] ?? '',
                $licencia['autor'] ?? '',
                $licencia['licencia'] ?? '',
                $licencia['url'] ?? '',
            ], $licencias)
        );

        return ['archivo' => $archivo, 'imagenes' => $imagenes, 'licencias' => $archivoLicencias];
    }

    /**
     * @param  list<string>  $encabezado
     * @param  list<list<string|int|float>>  $filas
     */
    private function escribirCsv(string $archivo, array $encabezado, array $filas): void
    {
        $handle = fopen($archivo, 'wb');
        fputcsv($handle, $encabezado, ',', '"', '');

        foreach ($filas as $fila) {
            fputcsv($handle, $fila, ',', '"', '');
        }

        fclose($handle);
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    protected function filaCatalogo(array $overrides = []): array
    {
        $codigo = $overrides['codigo_barras'] ?? $this->codigoAleatorio();

        return array_merge([
            'codigo_barras' => $codigo,
            'descripcion' => 'Producto '.$codigo,
            'departamento' => 'Abarrotes',
            'proveedor' => 'Distribuidora Andina',
            'costo' => '5.50',
            'precio' => '7.50',
            'mayoreo' => '6.80',
            'tipo_venta' => 'unidad',
            'usa_inventario' => '1',
            'usa_vencimiento' => '0',
            'stock_inicial' => '24',
            'minimo' => '10',
            'maximo' => '100',
            'fecha_vencimiento' => '',
            'plu' => '',
            'imagen_archivo' => $codigo.'.png',
        ], $overrides);
    }

    protected function codigoAleatorio(): string
    {
        return '299'.str_pad((string) random_int(0, 999_999_999), 9, '0', STR_PAD_LEFT);
    }

    protected function escribirImagen(string $ruta, int $ancho = 800, int $alto = 800): void
    {
        File::ensureDirectoryExists(dirname($ruta));

        $imagen = imagecreatetruecolor($ancho, $alto);
        $color = imagecolorallocate($imagen, 30, 58, 138);
        imagefilledrectangle($imagen, 0, 0, $ancho, $alto, $color);
        imagepng($imagen, $ruta);
        imagedestroy($imagen);
    }

    protected function limpiarEntornoCatalogo(): void
    {
        if ($this->catalogoDir !== '') {
            File::deleteDirectory($this->catalogoDir);
        }
    }
}
