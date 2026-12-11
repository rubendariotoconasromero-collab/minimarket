<?php

namespace Tests\Feature;

use App\Domain\Stock\StockService;
use App\Exceptions\StockInsuficienteException;
use App\Models\MovimientoKardex;
use App\Models\Producto;
use App\Models\ProductoComponente;
use App\Models\StockLote;
use App\Models\Sucursal;
use App\Support\FolioService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class StockFoliosTest extends TestCase
{
    use DatabaseTransactions;

    private StockService $stock;

    private Sucursal $sucursal;

    private int $usuarioId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stock = app(StockService::class);
        $this->sucursal = Sucursal::create([
            'nombre' => 'Sucursal Test ' . Str::random(6),
            'activa' => true,
        ]);
        $this->usuarioId = (int) DB::table('usuarios')->insertGetId([
            'nombre' => 'Stock Test',
            'usuario' => 'stock_' . Str::random(6),
            'password_hash' => 'x',
            'rol' => 'cajero',
            'activo' => 1,
        ]);
    }

    private function producto(bool $usaVencimiento = false, string $tipo = 'unidad', bool $usaInventario = true): Producto
    {
        return Producto::create([
            'descripcion' => 'Prod ' . Str::random(8),
            'precio_costo' => 5,
            'precio_venta' => 8,
            'precio_mayoreo' => 7,
            'tipo_venta' => $tipo,
            'usa_inventario' => $usaInventario,
            'usa_vencimiento' => $usaVencimiento,
            'activo' => true,
        ]);
    }

    public function test_entrada_con_lote_suma_lote_stock_y_kardex(): void
    {
        $p = $this->producto(usaVencimiento: true);

        $this->stock->mover($p->id, $this->sucursal->id, 10, 'entrada', 'Compra', 'C-1', $this->usuarioId, '2027-01-01');
        $this->stock->mover($p->id, $this->sucursal->id, 5, 'entrada', 'Compra', 'C-2', $this->usuarioId, '2027-01-01');

        $this->assertEqualsWithDelta(15.0, $this->stock->stockActual($p->id, $this->sucursal->id), 0.001);

        $lote = StockLote::where('producto_id', $p->id)->first();
        $this->assertNotNull($lote);
        $this->assertEqualsWithDelta(15.0, (float) $lote->cantidad, 0.001, 'La misma fecha debe fusionar el lote');

        $kardex = MovimientoKardex::where('producto_id', $p->id)->orderBy('id')->get();
        $this->assertCount(2, $kardex);
        $this->assertEqualsWithDelta(10.0, (float) $kardex[0]->stock_nuevo, 0.001);
        $this->assertEqualsWithDelta(15.0, (float) $kardex[1]->stock_nuevo, 0.001);
        $this->assertNotNull($kardex[0]->stock_lote_id);
    }

    public function test_salida_descuenta_fefo_primero_el_lote_mas_proximo_a_vencer(): void
    {
        $p = $this->producto(usaVencimiento: true);
        $this->stock->mover($p->id, $this->sucursal->id, 5, 'entrada', '', '', $this->usuarioId, '2026-06-01');
        $this->stock->mover($p->id, $this->sucursal->id, 5, 'entrada', '', '', $this->usuarioId, '2026-01-15');

        $this->stock->mover($p->id, $this->sucursal->id, -7, 'venta', 'Venta', 'V-1', $this->usuarioId);

        $enero = StockLote::where('producto_id', $p->id)->where('fecha_vencimiento', '2026-01-15')->first();
        $junio = StockLote::where('producto_id', $p->id)->where('fecha_vencimiento', '2026-06-01')->first();
        $this->assertEqualsWithDelta(0.0, (float) $enero->cantidad, 0.001);
        $this->assertEqualsWithDelta(3.0, (float) $junio->cantidad, 0.001);
        $this->assertSame('2026-06-01', $this->stock->proximoVencimiento($p->id, $this->sucursal->id));

        $salidas = MovimientoKardex::where('producto_id', $p->id)->where('tipo', 'venta')->orderBy('id')->get();
        $this->assertCount(2, $salidas, 'FEFO debe generar un asiento Kardex por lote consumido');
        $this->assertEqualsWithDelta(-5.0, (float) $salidas[0]->cantidad, 0.001);
        $this->assertEqualsWithDelta(-2.0, (float) $salidas[1]->cantidad, 0.001);
    }

    public function test_salida_sin_stock_lanza_excepcion_y_no_mueve_nada(): void
    {
        $p = $this->producto();
        $this->stock->mover($p->id, $this->sucursal->id, 2, 'entrada', '', '', $this->usuarioId);

        try {
            $this->stock->mover($p->id, $this->sucursal->id, -5, 'venta', 'Venta', '', $this->usuarioId);
            $this->fail('Debió lanzar StockInsuficienteException');
        } catch (StockInsuficienteException $e) {
            $this->assertEqualsWithDelta(2.0, $e->disponible, 0.001);
            $this->assertEqualsWithDelta(5.0, $e->solicitado, 0.001);
        }

        $this->assertEqualsWithDelta(2.0, $this->stock->stockActual($p->id, $this->sucursal->id), 0.001);
        $this->assertSame(0, MovimientoKardex::where('producto_id', $p->id)->where('tipo', 'venta')->count());
    }

    public function test_sin_vencimiento_no_crea_lotes(): void
    {
        $p = $this->producto();
        $this->stock->mover($p->id, $this->sucursal->id, 10, 'entrada', '', '', $this->usuarioId);
        $this->stock->mover($p->id, $this->sucursal->id, -3, 'venta', 'Venta', '', $this->usuarioId);

        $this->assertEqualsWithDelta(7.0, $this->stock->stockActual($p->id, $this->sucursal->id), 0.001);
        $this->assertSame(0, StockLote::where('producto_id', $p->id)->count());
    }

    public function test_paquete_descuenta_sus_componentes(): void
    {
        $a = $this->producto();
        $b = $this->producto();
        $paquete = $this->producto(tipo: 'paquete');
        ProductoComponente::create(['paquete_id' => $paquete->id, 'componente_id' => $a->id, 'cantidad' => 2]);
        ProductoComponente::create(['paquete_id' => $paquete->id, 'componente_id' => $b->id, 'cantidad' => 1]);

        $this->stock->mover($a->id, $this->sucursal->id, 20, 'entrada', '', '', $this->usuarioId);
        $this->stock->mover($b->id, $this->sucursal->id, 20, 'entrada', '', '', $this->usuarioId);

        $this->assertTrue($this->stock->hayStockSuficiente($paquete, $this->sucursal->id, 3));
        $this->assertFalse($this->stock->hayStockSuficiente($paquete, $this->sucursal->id, 11));

        $this->stock->descontarParaVenta($paquete, $this->sucursal->id, 2, 'V-9', $this->usuarioId);

        $this->assertEqualsWithDelta(16.0, $this->stock->stockActual($a->id, $this->sucursal->id), 0.001);
        $this->assertEqualsWithDelta(18.0, $this->stock->stockActual($b->id, $this->sucursal->id), 0.001);
        $this->assertEqualsWithDelta(0.0, $this->stock->stockActual($paquete->id, $this->sucursal->id), 0.001);
    }

    public function test_folio_es_correlativo_por_sucursal(): void
    {
        $folios = app(FolioService::class);

        DB::table('ventas')->insert([
            'folio' => $folios->siguiente('SC', 'ventas', $this->sucursal->id),
            'sucursal_id' => $this->sucursal->id,
            'cajero_id' => $this->usuarioId,
            'metodo_pago' => 'efectivo',
            'total' => 1,
        ]);

        $this->assertSame('SC-00002', $folios->siguiente('SC', 'ventas', $this->sucursal->id));
    }

    public function test_folio_traslado_usa_sucursal_origen(): void
    {
        $otra = Sucursal::create(['nombre' => 'Otra ' . Str::random(6), 'activa' => true]);
        $folios = app(FolioService::class);

        DB::table('traslados')->insert([
            'folio' => null,
            'sucursal_origen_id' => $this->sucursal->id,
            'sucursal_destino_id' => $otra->id,
            'estado' => 'enviado',
            'usuario_id' => $this->usuarioId,
        ]);

        $this->assertSame('TR-00002', $folios->siguiente('TR', 'traslados', $this->sucursal->id, 'sucursal_origen_id'));
        $this->assertSame('TR-00001', $folios->siguiente('TR', 'traslados', $otra->id, 'sucursal_origen_id'));
    }
}
