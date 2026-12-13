<?php

namespace App\Domain\Catalogo;

use InvalidArgumentException;

class LectorCatalogo
{
    /** @var list<string> */
    public const COLUMNAS = [
        'codigo_barras',
        'descripcion',
        'departamento',
        'proveedor',
        'costo',
        'precio',
        'mayoreo',
        'tipo_venta',
        'usa_inventario',
        'usa_vencimiento',
        'stock_inicial',
        'minimo',
        'maximo',
        'fecha_vencimiento',
        'plu',
        'imagen_archivo',
    ];

    /**
     * @return list<array<string, string>>
     */
    public function leer(string $archivo): array
    {
        if (! is_file($archivo) || ! is_readable($archivo)) {
            throw new InvalidArgumentException("No se puede leer el archivo: {$archivo}");
        }

        $handle = fopen($archivo, 'rb');
        if ($handle === false) {
            throw new InvalidArgumentException("No se puede abrir el archivo: {$archivo}");
        }

        try {
            $encabezado = $this->leerEncabezado($handle);
            $filas = [];
            $numero = 1;

            while (($valores = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $numero++;

                if ($this->filaVacia($valores)) {
                    continue;
                }

                if (count($valores) > count($encabezado)) {
                    throw new InvalidArgumentException(
                        "La fila {$numero} tiene más columnas que el encabezado."
                    );
                }

                $valores = array_pad($valores, count($encabezado), '');
                $fila = ['_linea' => (string) $numero];

                foreach ($encabezado as $indice => $columna) {
                    $fila[$columna] = trim((string) ($valores[$indice] ?? ''));
                }

                $filas[] = $fila;
            }

            return $filas;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  resource  $handle
     * @return list<string>
     */
    private function leerEncabezado($handle): array
    {
        $encabezado = fgetcsv($handle, 0, ',', '"', '');

        if ($encabezado === false) {
            throw new InvalidArgumentException('El archivo está vacío.');
        }

        $columnas = array_map(fn ($columna) => trim((string) $columna), $encabezado);
        $columnas[0] = preg_replace('/^\xEF\xBB\xBF/', '', $columnas[0]);

        if (count(array_unique($columnas)) !== count($columnas)) {
            throw new InvalidArgumentException('El encabezado tiene columnas repetidas.');
        }

        $faltantes = array_values(array_diff(self::COLUMNAS, $columnas));
        if ($faltantes !== []) {
            throw new InvalidArgumentException(
                'Faltan columnas obligatorias: '.implode(', ', $faltantes)
            );
        }

        $sobrantes = array_values(array_diff($columnas, self::COLUMNAS));
        if ($sobrantes !== []) {
            throw new InvalidArgumentException(
                'Columnas no reconocidas: '.implode(', ', $sobrantes)
            );
        }

        return $columnas;
    }

    /**
     * @param  list<string|null>  $valores
     */
    private function filaVacia(array $valores): bool
    {
        foreach ($valores as $valor) {
            if (trim((string) $valor) !== '') {
                return false;
            }
        }

        return true;
    }
}
