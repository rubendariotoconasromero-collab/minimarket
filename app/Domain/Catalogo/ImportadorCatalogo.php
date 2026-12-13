<?php

namespace App\Domain\Catalogo;

use App\Domain\Stock\StockService;
use App\Models\Departamento;
use App\Models\Pesaje;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Sucursal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class ImportadorCatalogo
{
    private const DISCO = 'public';

    private const CARPETA_IMAGENES = 'uploads/productos';

    public function __construct(private StockService $stock) {}

    public function importar(
        ResultadoValidacion $validacion,
        string $directorioImagenes,
        int $sucursalId,
        bool $dryRun = false,
    ): ResultadoImportacion {
        if (! $validacion->esValido()) {
            throw new InvalidArgumentException('El catálogo tiene errores de validación; no se puede importar.');
        }

        $sucursal = Sucursal::query()->find($sucursalId);
        if (! $sucursal) {
            throw new InvalidArgumentException("No existe la sucursal {$sucursalId}.");
        }

        if (! $sucursal->activa) {
            throw new InvalidArgumentException("La sucursal {$sucursalId} está inactiva.");
        }

        if ($validacion->filas === []) {
            throw new InvalidArgumentException('El catálogo no contiene productos.');
        }

        $resultado = new ResultadoImportacion;
        $resultado->dryRun = $dryRun;

        $codigos = array_column($validacion->filas, 'codigo_barras');
        $existentes = Producto::query()
            ->whereIn('codigo_barras', $codigos)
            ->get()
            ->keyBy('codigo_barras');

        $nuevas = $this->separarNuevas($validacion->filas, $existentes, $resultado);
        $this->verificarConflictosDePesaje(array_column($nuevas, 'codigo_barras'));

        $this->verificarImagenes($nuevas, $directorioImagenes, $resultado);
        $departamentosNuevos = $this->contarDepartamentosNuevos($nuevas);
        $proveedoresNuevos = $this->contarProveedoresNuevos($nuevas);

        if ($dryRun) {
            $resultado->creados = count($nuevas);
            $resultado->departamentosCreados = $departamentosNuevos;
            $resultado->proveedoresCreados = $proveedoresNuevos;
            $this->contarStockSinEscribir($nuevas, $resultado);

            return $resultado;
        }

        $this->ejecutarImportacion($nuevas, $directorioImagenes, $sucursalId, $resultado);

        return $resultado;
    }

    /**
     * @param  list<string>  $codigos
     */
    private function verificarConflictosDePesaje(array $codigos): void
    {
        $conflictos = Pesaje::query()
            ->whereIn('codigo', $codigos)
            ->pluck('codigo')
            ->all();

        if ($conflictos !== []) {
            throw new InvalidArgumentException(
                'Estos códigos ya están usados por etiquetas de pesaje: '.implode(', ', array_slice($conflictos, 0, 10))
            );
        }
    }

    /**
     * @param  list<array<string, string>>  $filas
     * @param  Collection<string, Producto>  $existentes
     * @return list<array<string, string>>
     */
    private function separarNuevas(array $filas, Collection $existentes, ResultadoImportacion $resultado): array
    {
        $nuevas = [];

        foreach ($filas as $fila) {
            $producto = $existentes->get($fila['codigo_barras']);

            if ($producto === null) {
                $nuevas[] = $fila;

                continue;
            }

            $resultado->omitidos++;
            $resultado->omitidosCodigos[] = $fila['codigo_barras'];

            if ($this->difiere($fila, $producto)) {
                $resultado->datosDistintos[] = $fila['codigo_barras'];
            }
        }

        return $nuevas;
    }

    /**
     * @param  list<array<string, string>>  $filas
     */
    private function verificarImagenes(array $filas, string $directorioImagenes, ResultadoImportacion $resultado): void
    {
        foreach ($filas as $fila) {
            if ($fila['imagen_archivo'] === '') {
                continue;
            }

            $origen = $this->rutaImagen($directorioImagenes, $fila['imagen_archivo']);
            $destino = self::CARPETA_IMAGENES.'/'.$fila['imagen_archivo'];

            if (! is_file($origen)) {
                throw new InvalidArgumentException("No existe la imagen {$fila['imagen_archivo']}.");
            }

            if (Storage::disk(self::DISCO)->exists($destino)) {
                $hashDestino = hash('sha256', (string) Storage::disk(self::DISCO)->get($destino));
                $hashOrigen = hash_file('sha256', $origen);

                if ($hashOrigen === false || $hashDestino !== $hashOrigen) {
                    throw new InvalidArgumentException(
                        "Ya existe una imagen distinta en {$destino}. No se sobrescribe."
                    );
                }

                $resultado->imagenesReutilizadas++;

                continue;
            }

            $resultado->imagenesCopiadas++;
        }
    }

    /**
     * @param  list<array<string, string>>  $filas
     */
    private function contarDepartamentosNuevos(array $filas): int
    {
        $existentes = Departamento::query()
            ->pluck('nombre')
            ->map(fn (string $nombre) => mb_strtolower($nombre))
            ->all();

        $requeridos = array_unique(array_map(
            fn (array $fila) => mb_strtolower($fila['departamento']),
            $filas
        ));

        return count(array_diff($requeridos, $existentes));
    }

    /**
     * @param  list<array<string, string>>  $filas
     */
    private function contarProveedoresNuevos(array $filas): int
    {
        $existentes = Proveedor::query()
            ->pluck('nombre')
            ->map(fn (string $nombre) => mb_strtolower($nombre))
            ->all();

        $requeridos = array_unique(array_map(
            fn (array $fila) => mb_strtolower($fila['proveedor']),
            $filas
        ));

        return count(array_diff($requeridos, $existentes));
    }

    /**
     * @param  list<array<string, string>>  $filas
     */
    private function contarStockSinEscribir(array $filas, ResultadoImportacion $resultado): void
    {
        foreach ($filas as $fila) {
            if ($fila['usa_inventario'] !== '1' || (float) $fila['stock_inicial'] <= 0) {
                continue;
            }

            $resultado->movimientosKardex++;

            if ($fila['usa_vencimiento'] === '1') {
                $resultado->lotesCreados++;
            }
        }
    }

    /**
     * @param  list<array<string, string>>  $filas
     */
    private function ejecutarImportacion(
        array $filas,
        string $directorioImagenes,
        int $sucursalId,
        ResultadoImportacion $resultado,
    ): void {
        $copiadas = [];

        try {
            DB::transaction(function () use ($filas, $directorioImagenes, $sucursalId, $resultado, &$copiadas) {
                foreach ($filas as $fila) {
                    if (Producto::query()->where('codigo_barras', $fila['codigo_barras'])->exists()) {
                        $resultado->omitidos++;
                        $resultado->omitidosCodigos[] = $fila['codigo_barras'];

                        continue;
                    }

                    $departamento = Departamento::firstOrCreate(['nombre' => $fila['departamento']]);
                    $proveedor = Proveedor::firstOrCreate(
                        ['nombre' => $fila['proveedor']],
                        ['activo' => true, 'disponible_global' => true]
                    );

                    if ($departamento->wasRecentlyCreated) {
                        $resultado->departamentosCreados++;
                    }

                    if ($proveedor->wasRecentlyCreated) {
                        $resultado->proveedoresCreados++;
                    }

                    $imagen = '';
                    if ($fila['imagen_archivo'] !== '') {
                        $destino = self::CARPETA_IMAGENES.'/'.$fila['imagen_archivo'];
                        if (! Storage::disk(self::DISCO)->exists($destino)) {
                            $copiadas[] = $destino;
                            $contenido = file_get_contents($this->rutaImagen($directorioImagenes, $fila['imagen_archivo']));
                            if ($contenido === false || ! Storage::disk(self::DISCO)->put($destino, $contenido)) {
                                throw new RuntimeException("No se pudo copiar la imagen {$fila['imagen_archivo']}.");
                            }
                        }
                        $imagen = '/storage/'.$destino;
                    }

                    $producto = Producto::create([
                        'codigo_barras' => $fila['codigo_barras'],
                        'descripcion' => $fila['descripcion'],
                        'departamento_id' => $departamento->id,
                        'proveedor_id' => $proveedor->id,
                        'precio_costo' => (float) $fila['costo'],
                        'precio_venta' => (float) $fila['precio'],
                        'precio_mayoreo' => $fila['mayoreo'] === '' ? 0 : (float) $fila['mayoreo'],
                        'tipo_venta' => $fila['tipo_venta'],
                        'usa_inventario' => $fila['usa_inventario'] === '1',
                        'usa_vencimiento' => $fila['usa_vencimiento'] === '1',
                        'imagen' => $imagen,
                        'activo' => true,
                    ]);

                    $productoSucursal = $this->stock->asegurarProductoSucursal((int) $producto->id, $sucursalId);
                    $productoSucursal->minimo = (float) $fila['minimo'];
                    $productoSucursal->maximo = (float) $fila['maximo'];
                    $productoSucursal->save();

                    $cantidad = (float) $fila['stock_inicial'];
                    if ($producto->usa_inventario && $cantidad > 0) {
                        $this->stock->mover(
                            (int) $producto->id,
                            $sucursalId,
                            $cantidad,
                            'inicial',
                            'Carga inicial de catálogo',
                            'CATALOGO',
                            null,
                            $fila['fecha_vencimiento'] !== '' ? $fila['fecha_vencimiento'] : null,
                        );

                        $resultado->movimientosKardex++;

                        if ($producto->usa_vencimiento) {
                            $resultado->lotesCreados++;
                        }
                    }

                    $resultado->creados++;
                }
            });
        } catch (Throwable $e) {
            foreach ($copiadas as $destino) {
                Storage::disk(self::DISCO)->delete($destino);
            }

            throw $e;
        }
    }

    /**
     * @param  array<string, string>  $fila
     */
    private function difiere(array $fila, Producto $producto): bool
    {
        $imagenEsperada = $fila['imagen_archivo'] === ''
            ? ''
            : '/storage/'.self::CARPETA_IMAGENES.'/'.$fila['imagen_archivo'];

        return $fila['descripcion'] !== $producto->descripcion
            || abs((float) $fila['costo'] - (float) $producto->precio_costo) > 0.0001
            || abs((float) $fila['precio'] - (float) $producto->precio_venta) > 0.0001
            || abs(($fila['mayoreo'] === '' ? 0.0 : (float) $fila['mayoreo']) - (float) $producto->precio_mayoreo) > 0.0001
            || $fila['tipo_venta'] !== $producto->tipo_venta
            || ($fila['usa_inventario'] === '1') !== (bool) $producto->usa_inventario
            || ($fila['usa_vencimiento'] === '1') !== (bool) $producto->usa_vencimiento
            || $producto->imagen !== $imagenEsperada;
    }

    private function rutaImagen(string $directorio, string $archivo): string
    {
        return rtrim($directorio, '/\\').DIRECTORY_SEPARATOR.$archivo;
    }
}
