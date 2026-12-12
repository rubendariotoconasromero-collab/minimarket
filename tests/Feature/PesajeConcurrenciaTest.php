<?php

namespace Tests\Feature;

use App\Domain\Stock\StockService;
use App\Models\Pesaje;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PesajeConcurrenciaTest extends TestCase
{
    // Dos procesos necesitan ver las mismas filas confirmadas, fuera de DatabaseTransactions.
    public function test_dos_cajas_simultaneas_solo_descontaran_una_bolsa(): void
    {
        $this->assertSame('minimarket_laravel_test', DB::scalar('SELECT DATABASE()'));
        $sucursal = Sucursal::create(['nombre' => 'Carrera '.Str::random(8), 'activa' => true]);
        $id = $sucursal->id;
        $procesos = [];
        try {
            $producto = Producto::create(['descripcion' => 'Pollo', 'tipo_venta' => 'granel', 'activo' => true, 'precio_venta' => 21]);
            $cajas = [];
            foreach ([1, 2] as $n) {
                $cajas[] = User::create([
                    'nombre' => 'Caja '.$n, 'usuario' => Str::random(12), 'password_hash' => 'sin acceso',
                    'sucursal_id' => $id, 'rol' => 'cajero', 'activo' => true, 'permisos' => ['ventas'],
                ]);
            }
            $stock = app(StockService::class);
            $stock->mover($producto->id, $id, 10, 'entrada', '', '', $cajas[0]->id);
            $bolsa = Pesaje::create([
                'client_uuid' => (string) Str::uuid(), 'sucursal_id' => $id, 'producto_id' => $producto->id,
                'descripcion' => 'Pollo', 'operador_id' => $cajas[0]->id, 'operador' => 'Prueba', 'fecha' => now(),
                'gramos' => 70, 'precio_kg' => 21, 'importe' => 1.47, 'estado' => 'pendiente',
            ]);
            $bolsa->update(['codigo' => '98'.str_pad($bolsa->id, 10, '0', STR_PAD_LEFT)]);
            $worker = <<<'PHP'
                require 'vendor/autoload.php';
                $app = require 'bootstrap/app.php';
                $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
                if (Illuminate\Support\Facades\DB::scalar('SELECT DATABASE()') !== 'minimarket_laravel_test') exit(2);
                $caja = App\Models\User::findOrFail($argv[1]);
                $datos = json_decode($argv[2], true, flags: JSON_THROW_ON_ERROR);
                echo "listo\n";
                try {
                    app(App\Domain\Ventas\VentasService::class)->cobrar($datos, $caja);
                    echo 'ok';
                } catch (DomainException $e) {
                    echo $e->getMessage();
                }
                PHP;
            // Hacer esperar a ambas conexiones en la misma sucursal antes de soltarlas.
            DB::beginTransaction();
            Sucursal::lockForUpdate()->findOrFail($id);
            foreach ($cajas as $caja) {
                $datos = [
                    'client_uuid' => (string) Str::uuid(), 'sucursal_id' => $id, 'metodo_pago' => 'efectivo', 'pago_recibido' => 2,
                    'items' => [['producto_id' => $producto->id, 'pesaje_codigo' => $bolsa->codigo, 'cantidad' => 0.07, 'precio' => 21]],
                ];
                $proceso = new Process([PHP_BINARY, '-r', $worker, $caja->id, json_encode($datos)], base_path(), [
                    'APP_ENV' => 'testing', 'DB_DATABASE' => 'minimarket_laravel_test', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
                ]);
                $procesos[] = $proceso;
                $proceso->start();
            }
            foreach ($procesos as $proceso) {
                $this->assertTrue($proceso->waitUntil(fn ($tipo, $salida) => str_contains($salida, 'listo')), $proceso->getErrorOutput());
            }
            DB::commit();
            $resultados = [];
            foreach ($procesos as $proceso) {
                $this->assertSame(0, $proceso->wait(), $proceso->getErrorOutput());
                $resultados[] = trim(Str::after($proceso->getOutput(), 'listo'));
            }
            $this->assertContains('ok', $resultados);
            $this->assertStringContainsString('ya cobrada', implode(' ', $resultados));
            $this->assertSame(1, DB::table('ventas')->where('sucursal_id', $id)->count());
            $this->assertSame(1, DB::table('movimientos_kardex')->where('sucursal_id', $id)->where('cantidad', '<', 0)->count());
            $this->assertEquals(9.93, $stock->stockActual($producto->id, $id));
            $this->assertSame('cobrado', $bolsa->refresh()->estado);
        } finally {
            if (DB::transactionLevel()) {
                DB::rollBack();
            }
            foreach ($procesos as $proceso) {
                $proceso->stop();
            }
            DB::table('pesajes')->where('sucursal_id', $id)->delete();
            DB::table('venta_items')->whereIn('venta_id', DB::table('ventas')->where('sucursal_id', $id)->select('id'))->delete();
            foreach (['ventas', 'caja_turnos', 'movimientos_kardex', 'producto_sucursal', 'usuarios'] as $tabla) {
                DB::table($tabla)->where('sucursal_id', $id)->delete();
            }
            if (isset($producto)) {
                $producto->delete();
            }
            $sucursal->delete();
        }
    }
}
