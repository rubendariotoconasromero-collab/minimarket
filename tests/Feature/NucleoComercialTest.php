<?php

namespace Tests\Feature;

use App\Domain\Stock\StockService;
use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\Gasto;
use App\Models\Producto;
use App\Models\ProductoComponente;
use App\Models\StockLote;
use App\Models\Sucursal;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class NucleoComercialTest extends TestCase
{
    use DatabaseTransactions;

    private Sucursal $sucursal;

    private User $admin;

    private User $cajero;

    private StockService $stock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stock = app(StockService::class);
        $this->sucursal = Sucursal::create(['nombre' => 'Central F3 ' . Str::random(5), 'activa' => true]);

        foreach ([
            'fondo_inicial_caja' => '250', 'permitir_venta_sin_stock' => '0', 'pin_administrativo' => '1234',
            'habilitar_puntos' => '1', 'puntos_por_monto' => '100', 'puntos_otorgados' => '1',
            'valor_punto' => '1', 'tipo_descuento_punto' => 'monto', 'iva_porcentaje' => '13',
            'qr_simulado' => '1',
        ] as $clave => $valor) {
            Configuracion::create(['sucursal_id' => $this->sucursal->id, 'clave' => $clave, 'valor' => $valor]);
        }

        $this->admin = User::create([
            'nombre' => 'Admin F3', 'usuario' => 'admin_f3', 'password_hash' => Hash::make('x'),
            'rol' => 'admin', 'permisos' => null, 'activo' => true,
        ]);
        $this->cajero = User::create([
            'nombre' => 'Cajero F3', 'usuario' => 'cajero_f3', 'password_hash' => Hash::make('x'),
            'rol' => 'cajero', 'sucursal_id' => $this->sucursal->id,
            'permisos' => ['ventas', 'pos', 'clientes', 'creditos', 'gastos', 'cierre_caja'],
            'activo' => true,
        ]);
    }

    private function comoAdmin(): self
    {
        $this->actingAs($this->admin)->withSession(['sucursal_id' => $this->sucursal->id]);

        return $this;
    }

    private function producto(float $precio = 10, float $stockInicial = 10): Producto
    {
        $p = Producto::create([
            'descripcion' => 'ProdF3 ' . Str::random(6),
            'precio_costo' => $precio * 0.6, 'precio_venta' => $precio, 'precio_mayoreo' => $precio * 0.9,
            'tipo_venta' => 'unidad', 'usa_inventario' => true, 'usa_vencimiento' => false, 'activo' => true,
        ]);
        if ($stockInicial > 0) {
            $this->stock->mover($p->id, $this->sucursal->id, $stockInicial, 'entrada', '', '', $this->admin->id);
        }

        return $p;
    }

    private function cliente(array $extra = []): Cliente
    {
        return Cliente::create(array_merge([
            'nombre' => 'Cliente ' . Str::random(6),
            'limite_credito' => 500, 'saldo_actual' => 0, 'puntos' => 0, 'activo' => true,
        ], $extra));
    }

    private function payloadVenta(Producto $p, array $extra = []): array
    {
        return array_merge([
            'items' => [['producto_id' => $p->id, 'cantidad' => 1, 'precio' => (float) $p->precio_venta, 'descuento' => 0]],
            'metodo_pago' => 'efectivo',
            'pago_recibido' => (float) $p->precio_venta,
        ], $extra);
    }

    public function test_permisos_del_nucleo(): void
    {
        $sinPermisos = User::create([
            'nombre' => 'Sin F3', 'usuario' => 'sin_f3', 'password_hash' => Hash::make('x'),
            'rol' => 'cajero', 'sucursal_id' => $this->sucursal->id, 'permisos' => [], 'activo' => true,
        ]);

        $this->actingAs($sinPermisos)->withSession(['sucursal_id' => $this->sucursal->id])
            ->get('/ventas')->assertForbidden();
        $this->actingAs($sinPermisos)->withSession(['sucursal_id' => $this->sucursal->id])
            ->get('/cierre-caja')->assertForbidden();

        $this->actingAs($this->cajero)->withSession(['sucursal_id' => $this->sucursal->id])
            ->get('/ventas')->assertOk();
        $this->actingAs($this->cajero)->withSession(['sucursal_id' => $this->sucursal->id])
            ->get('/pos')->assertOk();
    }

    public function test_venta_efectivo_descuenta_stock_puntos_y_abre_caja(): void
    {
        $p = $this->producto(60, 10);
        $c = $this->cliente();

        $resp = $this->comoAdmin()->postJson('/api/ventas', $this->payloadVenta($p, [
            'items' => [['producto_id' => $p->id, 'cantidad' => 2, 'precio' => 60, 'descuento' => 0]],
            'pago_recibido' => 130,
            'cliente_id' => $c->id,
        ]));

        $resp->assertOk()->assertJsonPath('folio', 'SC-00001');
        $this->assertEqualsWithDelta(10.0, (float) $resp->json('cambio'), 0.001);
        $this->assertSame(1, $resp->json('puntos_ganados'));
        $this->assertEqualsWithDelta(8.0, $this->stock->stockActual($p->id, $this->sucursal->id), 0.001);
        $this->assertSame(1, (int) $c->fresh()->puntos);

        $venta = Venta::firstOrFail();
        $this->assertEqualsWithDelta(120.0, (float) $venta->pago_efectivo, 0.001);
        $this->assertNotNull($venta->caja_turno_id);
        $this->assertDatabaseHas('caja_turnos', ['id' => $venta->caja_turno_id, 'fondo_inicial' => 250, 'estado' => 'abierta']);
    }

    public function test_venta_sin_stock_es_rechazada(): void
    {
        $p = $this->producto(10, 1);

        $this->comoAdmin()->postJson('/api/ventas', $this->payloadVenta($p, [
            'items' => [['producto_id' => $p->id, 'cantidad' => 5, 'precio' => 10, 'descuento' => 0]],
            'pago_recibido' => 50,
        ]))->assertStatus(422)->assertJsonPath('error', fn ($m) => str_contains((string) $m, 'Stock insuficiente'));

        $this->assertSame(0, Venta::count());
    }

    public function test_paquete_calcula_existencia_por_componentes_y_rechaza_si_falta_uno(): void
    {
        $arroz = $this->producto(7.5, 10);
        $aceite = $this->producto(10, 4);
        $fideo = $this->producto(8, 9);

        $canasta = Producto::create([
            'descripcion' => 'Canasta Test ' . Str::random(6),
            'precio_costo' => 25, 'precio_venta' => 22.5, 'precio_mayoreo' => 0,
            'tipo_venta' => 'paquete', 'usa_inventario' => true, 'usa_vencimiento' => false, 'activo' => true,
        ]);
        foreach ([$arroz, $aceite, $fideo] as $componente) {
            ProductoComponente::create([
                'paquete_id' => $canasta->id,
                'componente_id' => $componente->id,
                'cantidad' => 1,
            ]);
        }

        $this->assertEqualsWithDelta(4.0, $this->stock->disponibleParaVenta($canasta, $this->sucursal->id), 0.001);

        $resp = $this->comoAdmin()->getJson('/api/buscar-productos?q=' . urlencode($canasta->descripcion));
        $resp->assertOk();
        $fila = collect($resp->json())->firstWhere('id', $canasta->id);
        $this->assertNotNull($fila);
        $this->assertEqualsWithDelta(4.0, (float) $fila['existencia'], 0.001);
        $this->assertTrue($fila['existencia_calculada']);

        $this->comoAdmin()->postJson('/api/ventas', $this->payloadVenta($canasta))->assertOk();

        $this->assertEqualsWithDelta(9.0, $this->stock->stockActual($arroz->id, $this->sucursal->id), 0.001);
        $this->assertEqualsWithDelta(3.0, $this->stock->stockActual($aceite->id, $this->sucursal->id), 0.001);
        $this->assertEqualsWithDelta(8.0, $this->stock->stockActual($fideo->id, $this->sucursal->id), 0.001);

        $this->stock->mover($aceite->id, $this->sucursal->id, -3, 'ajuste', 'Prueba sin aceite', '', $this->admin->id);

        $resp = $this->comoAdmin()->getJson('/api/buscar-productos?q=' . urlencode($canasta->descripcion));
        $fila = collect($resp->json())->firstWhere('id', $canasta->id);
        $this->assertNotNull($fila);
        $this->assertEqualsWithDelta(0.0, (float) $fila['existencia'], 0.001);

        $this->comoAdmin()->postJson('/api/ventas', $this->payloadVenta($canasta))
            ->assertStatus(422)
            ->assertJsonPath('error', fn ($m) => str_contains((string) $m, 'Stock insuficiente'));
    }

    public function test_venta_a_credito_valida_limite_y_suma_saldo(): void
    {
        $p = $this->producto(60, 10);
        $c = $this->cliente(['limite_credito' => 100]);

        $this->comoAdmin()->postJson('/api/ventas', $this->payloadVenta($p, [
            'items' => [['producto_id' => $p->id, 'cantidad' => 2, 'precio' => 60, 'descuento' => 0]],
            'metodo_pago' => 'credito', 'pago_recibido' => 0, 'cliente_id' => $c->id,
        ]))->assertStatus(422);

        $c->update(['limite_credito' => 500]);
        $this->comoAdmin()->postJson('/api/ventas', $this->payloadVenta($p, [
            'items' => [['producto_id' => $p->id, 'cantidad' => 2, 'precio' => 60, 'descuento' => 0]],
            'metodo_pago' => 'credito', 'pago_recibido' => 0, 'cliente_id' => $c->id,
        ]))->assertOk();

        $this->assertEqualsWithDelta(120.0, (float) $c->fresh()->saldo_actual, 0.001);
    }

    public function test_venta_mixta_valida_suma_y_puntos_descuentan(): void
    {
        $p = $this->producto(100, 10);
        $c = $this->cliente(['puntos' => 10]);

        $this->comoAdmin()->postJson('/api/ventas', $this->payloadVenta($p, [
            'metodo_pago' => 'mixto',
            'pagos' => ['efectivo' => 40, 'qr' => 40, 'tarjeta' => 0, 'credito' => 0],
            'cliente_id' => $c->id,
        ]))->assertStatus(422);

        $resp = $this->comoAdmin()->postJson('/api/ventas', $this->payloadVenta($p, [
            'metodo_pago' => 'mixto',
            'pagos' => ['efectivo' => 50, 'qr' => 50, 'tarjeta' => 0, 'credito' => 0],
            'cliente_id' => $c->id,
            'qr_id' => 'SIM-MIXTO1',
        ]));
        $resp->assertOk();
        $venta = Venta::findOrFail($resp->json('venta_id'));
        $this->assertEqualsWithDelta(50.0, (float) $venta->pago_qr, 0.001);

        $p2 = $this->producto(50, 5);
        Cliente::whereKey($c->id)->update(['puntos' => 10]); // la venta mixta anterior le sumó +1 (evita modelo stale)
        $this->assertSame(10, (int) $c->fresh()->puntos);
        $resp2 = $this->comoAdmin()->postJson('/api/ventas', $this->payloadVenta($p2, [
            'pago_recibido' => 50, 'cliente_id' => $c->id, 'usar_puntos' => true,
        ]));
        $resp2->assertOk();
        $this->assertEqualsWithDelta(40.0, (float) $resp2->json('total'), 0.001);
    }

    public function test_devolucion_repone_stock_y_monto_proporcional(): void
    {
        $p = $this->producto(10, 10);
        $resp = $this->comoAdmin()->postJson('/api/ventas', $this->payloadVenta($p, [
            'items' => [['producto_id' => $p->id, 'cantidad' => 3, 'precio' => 10, 'descuento' => 0]],
            'pago_recibido' => 30,
        ]))->assertOk();

        $venta = Venta::findOrFail($resp->json('venta_id'));
        $item = $venta->items()->firstOrFail();
        $this->assertEqualsWithDelta(7.0, $this->stock->stockActual($p->id, $this->sucursal->id), 0.001);

        $respDev = $this->comoAdmin()->postJson("/api/ventas/{$venta->id}/devoluciones", [
            'venta_item_id' => $item->id, 'cantidad' => 1, 'motivo' => 'Cliente devolvió',
        ])->assertOk();
        $this->assertEqualsWithDelta(10.0, (float) $respDev->json('monto'), 0.001);

        $this->assertEqualsWithDelta(8.0, $this->stock->stockActual($p->id, $this->sucursal->id), 0.001);
    }

    public function test_cancelacion_requiere_pin_para_cajero_y_revierte(): void
    {
        $p = $this->producto(50, 5);
        $c = $this->cliente();
        $this->actingAs($this->cajero)->withSession(['sucursal_id' => $this->sucursal->id]);
        $resp = $this->postJson('/api/ventas', $this->payloadVenta($p, [
            'metodo_pago' => 'credito', 'pago_recibido' => 0, 'cliente_id' => $c->id,
            'sucursal_id' => $this->sucursal->id,
        ]))->assertOk();
        $venta = Venta::findOrFail($resp->json('venta_id'));
        $this->assertEqualsWithDelta(50.0, (float) $c->fresh()->saldo_actual, 0.001);

        $this->postJson("/api/ventas/{$venta->id}/cancelar", ['pin' => '0000'])
            ->assertStatus(403);

        $this->postJson("/api/ventas/{$venta->id}/cancelar", ['pin' => '1234'])
            ->assertOk();
        $this->assertSame('cancelada', $venta->fresh()->estado);
        $this->assertEqualsWithDelta(5.0, $this->stock->stockActual($p->id, $this->sucursal->id), 0.001);
        $this->assertEqualsWithDelta(0.0, (float) $c->fresh()->saldo_actual, 0.001);
    }

    public function test_caja_resumen_gasto_cierre_y_reapertura(): void
    {
        $p = $this->producto(120, 5);
        $this->comoAdmin()->postJson('/api/ventas', $this->payloadVenta($p, ['pago_recibido' => 120]))->assertOk();

        Gasto::create([
            'sucursal_id' => $this->sucursal->id, 'usuario_id' => $this->admin->id,
            'concepto' => 'Taxi test', 'monto' => 50, 'afecta_caja' => true,
        ]);

        $resumen = $this->postJson('/api/caja/resumen', [])->assertOk()->json('resumen');
        $this->assertEqualsWithDelta(320.0, (float) $resumen['efectivo_esperado'], 0.001);

        $cierre = $this->postJson('/api/caja/cerrar', ['efectivo_real' => 320])->assertOk();
        $this->assertEqualsWithDelta(0.0, (float) $cierre->json('diferencia'), 0.001);

        $this->postJson('/api/caja/abrir', ['fondo_inicial' => 200])
            ->assertOk()->assertJsonPath('turno.estado', 'abierta');
    }

    public function test_abono_reduce_saldo_y_no_excede(): void
    {
        $c = $this->cliente(['saldo_actual' => 120]);

        $this->comoAdmin()->post('/creditos/abonos', [
            'cliente_id' => $c->id, 'monto' => 200, 'metodo_pago' => 'efectivo',
        ])->assertSessionHasErrors('monto');

        $this->comoAdmin()->post('/creditos/abonos', [
            'cliente_id' => $c->id, 'monto' => 20, 'metodo_pago' => 'efectivo',
        ])->assertRedirect();
        $this->assertEqualsWithDelta(100.0, (float) $c->fresh()->saldo_actual, 0.001);
    }

    public function test_gasto_y_cliente_web(): void
    {
        $this->comoAdmin()->post('/clientes', [
            'nombre' => 'Cliente Web', 'telefono' => '70012345', 'limite_credito' => 300,
        ])->assertRedirect();
        $this->assertDatabaseHas('clientes', ['nombre' => 'Cliente Web']);

        $this->comoAdmin()->post('/gastos', [
            'concepto' => 'Gasto Web', 'monto' => 25, 'afecta_caja' => true,
        ])->assertRedirect();
        $this->assertDatabaseHas('gastos', ['concepto' => 'Gasto Web', 'sucursal_id' => $this->sucursal->id]);
    }

    public function test_qr_simulado_flujo_completo_y_venta(): void
    {
        $resp = $this->comoAdmin()->postJson('/api/qr/generar', ['monto' => 50, 'tipo' => 'dinamico'])->assertOk();
        $qrId = $resp->json('qr_id');
        $this->assertStringStartsWith('SIM-', $qrId);

        $this->postJson('/api/qr/simular', ['qr_id' => $qrId])->assertOk();
        $this->getJson('/api/qr/' . $qrId)->assertOk()->assertJsonPath('pagado', true);

        $p = $this->producto(50, 3);
        $this->postJson('/api/ventas', $this->payloadVenta($p, [
            'metodo_pago' => 'qr', 'pago_recibido' => 50, 'qr_id' => $qrId,
        ]))->assertOk();
    }

    public function test_pantalla_cliente_publico(): void
    {
        $this->comoAdmin()->postJson('/api/pantalla-cliente/sess_test_1', [
            'items' => [['descripcion' => 'Arroz', 'cantidad' => 2, 'precio' => 7.5, 'importe' => 15]],
            'total' => 15, 'cliente' => 'María',
        ])->assertOk();

        // Sin autenticación (nueva sesión de test en el mismo método no aplica
        // porque actingAs persiste; se verifica el contrato de lectura):
        $lectura = $this->getJson('/api/pantalla-cliente/sess_test_1')->assertOk();
        $this->assertEqualsWithDelta(15.0, (float) $lectura->json('total'), 0.001);
        $lectura->assertJsonPath('cliente', 'María');
    }

    public function test_producto_con_lote_venta_descuenta_fefo(): void
    {
        $p = $this->producto(10, 0);
        $p->update(['usa_vencimiento' => true]);
        $this->stock->mover($p->id, $this->sucursal->id, 5, 'entrada', '', '', $this->admin->id, '2026-09-01');
        $this->stock->mover($p->id, $this->sucursal->id, 5, 'entrada', '', '', $this->admin->id, '2026-06-01');

        $this->comoAdmin()->postJson('/api/ventas', $this->payloadVenta($p, [
            'items' => [['producto_id' => $p->id, 'cantidad' => 3, 'precio' => 10, 'descuento' => 0]],
            'pago_recibido' => 30,
        ]))->assertOk();

        $junio = StockLote::where('producto_id', $p->id)->where('fecha_vencimiento', '2026-06-01')->firstOrFail();
        $sept = StockLote::where('producto_id', $p->id)->where('fecha_vencimiento', '2026-09-01')->firstOrFail();
        $this->assertEqualsWithDelta(2.0, (float) $junio->cantidad, 0.001);
        $this->assertEqualsWithDelta(5.0, (float) $sept->cantidad, 0.001);
    }
}
