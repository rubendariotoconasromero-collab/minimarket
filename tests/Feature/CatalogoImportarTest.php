<?php

namespace Tests\Feature;

use App\Domain\Catalogo\ImportadorCatalogo;
use App\Domain\Catalogo\ResultadoImportacion;
use App\Domain\Catalogo\ResultadoValidacion;
use App\Domain\Catalogo\ValidadorCatalogo;
use App\Models\MovimientoKardex;
use App\Models\Producto;
use App\Models\ProductoSucursal;
use App\Models\StockLote;
use App\Models\Sucursal;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\Console\Command\Command;
use Tests\Support\CatalogoFixture;
use Tests\TestCase;

class CatalogoImportarTest extends TestCase
{
    use CatalogoFixture;
    use DatabaseTransactions;

    private Sucursal $sucursal;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::disk('public')->makeDirectory('uploads/productos');

        $this->sucursal = Sucursal::create([
            'nombre' => 'Catálogo '.Str::random(8),
            'activa' => true,
        ]);
    }

    protected function tearDown(): void
    {
        $this->limpiarEntornoCatalogo();
        parent::tearDown();
    }

    public function test_importa_productos_con_imagen_stock_lotes_y_kardex(): void
    {
        $filas = $this->filasDePrueba();
        $entorno = $this->crearEntornoCatalogo($filas);

        $resultado = $this->importar($entorno);

        $this->assertSame(3, $resultado->creados);
        $this->assertSame(0, $resultado->omitidos);
        $this->assertSame(1, $resultado->departamentosCreados);
        $this->assertSame(1, $resultado->proveedoresCreados);
        $this->assertSame(3, $resultado->imagenesCopiadas);
        $this->assertSame(2, $resultado->lotesCreados);
        $this->assertSame(3, $resultado->movimientosKardex);

        $productoIds = [];

        foreach ($filas as $fila) {
            $producto = Producto::query()
                ->where('codigo_barras', $fila['codigo_barras'])
                ->firstOrFail();
            $productoIds[] = $producto->id;

            $this->assertSame('/storage/uploads/productos/'.$fila['imagen_archivo'], $producto->imagen);
            Storage::disk('public')->assertExists('uploads/productos/'.$fila['imagen_archivo']);

            $stock = ProductoSucursal::query()
                ->where('producto_id', $producto->id)
                ->where('sucursal_id', $this->sucursal->id)
                ->firstOrFail();

            $this->assertSame((float) $fila['stock_inicial'], $stock->stock);
            $this->assertSame((float) $fila['minimo'], $stock->minimo);
            $this->assertSame((float) $fila['maximo'], $stock->maximo);
        }

        $perecible = Producto::query()
            ->where('codigo_barras', $filas[1]['codigo_barras'])
            ->firstOrFail();

        $this->assertSame(1, StockLote::query()->where('producto_id', $perecible->id)->count());

        $this->assertSame(3, MovimientoKardex::query()
            ->where('sucursal_id', $this->sucursal->id)
            ->whereIn('producto_id', $productoIds)
            ->where('tipo', 'inicial')
            ->count());
    }

    public function test_la_segunda_importacion_no_duplica_ni_sobrescribe(): void
    {
        $filas = $this->filasDePrueba();
        $entorno = $this->crearEntornoCatalogo($filas);

        $primera = $this->importar($entorno);
        $segunda = $this->importar($entorno);

        $this->assertSame(3, $primera->creados);
        $this->assertSame(0, $segunda->creados);
        $this->assertSame(3, $segunda->omitidos);
        $this->assertSame([], $segunda->datosDistintos);
        $this->assertSame(3, Producto::query()
            ->whereIn('codigo_barras', array_column($filas, 'codigo_barras'))
            ->count());
        $this->assertSame(3, count(Storage::disk('public')->allFiles('uploads/productos')));
    }

    public function test_no_sobrescribe_un_producto_existente(): void
    {
        $filas = $this->filasDePrueba();
        $entorno = $this->crearEntornoCatalogo($filas);

        $existente = Producto::create([
            'codigo_barras' => $filas[0]['codigo_barras'],
            'descripcion' => 'Producto existente',
            'precio_costo' => 1,
            'precio_venta' => 99,
            'precio_mayoreo' => 0,
            'tipo_venta' => 'unidad',
            'usa_inventario' => true,
            'usa_vencimiento' => false,
            'activo' => true,
        ]);

        $resultado = $this->importar($entorno);

        $this->assertSame(2, $resultado->creados);
        $this->assertSame(1, $resultado->omitidos);
        $this->assertSame([$filas[0]['codigo_barras']], $resultado->datosDistintos);

        $existente->refresh();

        $this->assertSame('Producto existente', $existente->descripcion);
        $this->assertEquals(99.0, $existente->precio_venta);
        $this->assertFalse(ProductoSucursal::query()->where('producto_id', $existente->id)->exists());
    }

    public function test_el_comando_no_importa_si_falta_una_imagen(): void
    {
        $filas = $this->filasDePrueba();
        $entorno = $this->crearEntornoCatalogo($filas);
        File::delete($entorno['imagenes'].'/'.$filas[1]['imagen_archivo']);

        $exit = Artisan::call('catalogo:importar', [
            '--file' => $entorno['archivo'],
            '--images' => $entorno['imagenes'],
            '--licencias' => $entorno['licencias'],
            '--sucursal' => $this->sucursal->id,
        ]);

        $this->assertSame(Command::FAILURE, $exit);
        $this->assertSame(0, Producto::query()
            ->whereIn('codigo_barras', array_column($filas, 'codigo_barras'))
            ->count());
        $this->assertSame([], Storage::disk('public')->allFiles('uploads/productos'));
    }

    public function test_el_comando_en_dry_run_no_escribe(): void
    {
        $filas = $this->filasDePrueba();
        $entorno = $this->crearEntornoCatalogo($filas);

        $exit = Artisan::call('catalogo:importar', [
            '--file' => $entorno['archivo'],
            '--images' => $entorno['imagenes'],
            '--licencias' => $entorno['licencias'],
            '--sucursal' => $this->sucursal->id,
            '--dry-run' => true,
        ]);

        $output = Artisan::output();

        $this->assertSame(Command::SUCCESS, $exit, $output);
        $this->assertStringContainsString('Simulación completada', $output);
        $this->assertSame(0, Producto::query()
            ->whereIn('codigo_barras', array_column($filas, 'codigo_barras'))
            ->count());
        $this->assertSame([], Storage::disk('public')->allFiles('uploads/productos'));
    }

    public function test_el_comando_exige_el_total_esperado(): void
    {
        $filas = $this->filasDePrueba();
        $entorno = $this->crearEntornoCatalogo($filas);

        $exit = Artisan::call('catalogo:importar', [
            '--file' => $entorno['archivo'],
            '--images' => $entorno['imagenes'],
            '--licencias' => $entorno['licencias'],
            '--sucursal' => $this->sucursal->id,
            '--esperados' => count($filas) + 1,
        ]);

        $this->assertSame(Command::FAILURE, $exit);
        $this->assertSame(0, Producto::query()
            ->whereIn('codigo_barras', array_column($filas, 'codigo_barras'))
            ->count());
    }

    public function test_el_comando_importa_un_producto_sin_imagen_si_se_permite(): void
    {
        $fila = $this->filaCatalogo(['imagen_archivo' => '']);
        $entorno = $this->crearEntornoCatalogo([$fila]);

        $exit = Artisan::call('catalogo:importar', [
            '--file' => $entorno['archivo'],
            '--images' => $entorno['imagenes'],
            '--licencias' => $entorno['licencias'],
            '--sucursal' => $this->sucursal->id,
            '--permitir-sin-imagen' => true,
        ]);

        $this->assertSame(Command::SUCCESS, $exit, Artisan::output());

        $producto = Producto::query()
            ->where('codigo_barras', $fila['codigo_barras'])
            ->firstOrFail();

        $this->assertSame('', $producto->imagen);
        $this->assertSame([], Storage::disk('public')->allFiles('uploads/productos'));
    }

    public function test_no_sobrescribe_una_imagen_distinta_existente(): void
    {
        $filas = $this->filasDePrueba();
        $entorno = $this->crearEntornoCatalogo($filas);

        $destino = 'uploads/productos/'.$filas[0]['imagen_archivo'];
        Storage::disk('public')->put($destino, 'contenido distinto');

        try {
            $this->importar($entorno);
            $this->fail('Se esperaba una excepción por imagen existente.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('Ya existe una imagen distinta', $e->getMessage());
        }

        $this->assertSame('contenido distinto', Storage::disk('public')->get($destino));
        $this->assertSame(0, Producto::query()
            ->whereIn('codigo_barras', array_column($filas, 'codigo_barras'))
            ->count());
    }

    /**
     * @return list<array<string, string>>
     */
    private function filasDePrueba(): array
    {
        $departamento = 'Abarrotes '.Str::random(6);
        $proveedor = 'Proveedor '.Str::random(6);
        $comun = ['departamento' => $departamento, 'proveedor' => $proveedor];

        $normal = $this->filaCatalogo(array_merge($comun, [
            'descripcion' => 'Arroz de prueba '.Str::random(4),
            'stock_inicial' => '24',
        ]));

        $perecible = $this->filaCatalogo(array_merge($comun, [
            'descripcion' => 'Leche de prueba '.Str::random(4),
            'usa_vencimiento' => '1',
            'fecha_vencimiento' => now()->addMonth()->format('Y-m-d'),
            'stock_inicial' => '10',
        ]));

        $codigoGranel = (string) random_int(90000, 99999);
        while (Producto::query()->where('codigo_barras', $codigoGranel)->exists()) {
            $codigoGranel = (string) random_int(90000, 99999);
        }

        $granel = $this->filaCatalogo(array_merge($comun, [
            'codigo_barras' => $codigoGranel,
            'descripcion' => 'Producto a granel '.Str::random(4),
            'tipo_venta' => 'granel',
            'plu' => $codigoGranel,
            'usa_vencimiento' => '1',
            'fecha_vencimiento' => now()->addMonth()->format('Y-m-d'),
            'stock_inicial' => '8',
        ]));

        return [$normal, $perecible, $granel];
    }

    /**
     * @param  array{archivo: string, imagenes: string, licencias: string}  $entorno
     */
    private function validar(array $entorno): ResultadoValidacion
    {
        return app(ValidadorCatalogo::class)->validar(
            $entorno['archivo'],
            $entorno['imagenes'],
            $entorno['licencias'],
        );
    }

    /**
     * @param  array{archivo: string, imagenes: string, licencias: string}  $entorno
     */
    private function importar(array $entorno, bool $dryRun = false): ResultadoImportacion
    {
        return app(ImportadorCatalogo::class)->importar(
            $this->validar($entorno),
            $entorno['imagenes'],
            $this->sucursal->id,
            $dryRun,
        );
    }
}
