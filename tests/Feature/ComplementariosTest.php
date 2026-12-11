<?php

namespace Tests\Feature;

use App\Domain\Stock\StockService;
use App\Models\Configuracion;
use App\Models\Producto;
use App\Models\StockLote;
use App\Models\Sucursal;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ComplementariosTest extends TestCase
{
    use DatabaseTransactions;

    private Sucursal $sucursal;

    private Sucursal $otra;

    private User $admin;

    private StockService $stock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stock = app(StockService::class);
        $this->sucursal = Sucursal::create(['nombre' => 'Central F4 ' . Str::random(5), 'activa' => true]);
        $this->otra = Sucursal::create(['nombre' => 'Otra F4 ' . Str::random(5), 'activa' => true]);

        foreach ([
            'fondo_inicial_caja' => '250', 'permitir_venta_sin_stock' => '0', 'pin_administrativo' => '1234',
            'habilitar_puntos' => '1', 'puntos_por_monto' => '100', 'puntos_otorgados' => '1',
            'valor_punto' => '1', 'tipo_descuento_punto' => 'monto', 'iva_porcentaje' => '13',
            'qr_simulado' => '1', 'metodo_costeo' => 'ultimo_costo',
            'ticket_encabezado' => 'Mi Tienda', 'ticket_pie' => 'Gracias!', 'ticket_ancho' => '80',
        ] as $clave => $valor) {
            Configuracion::create(['sucursal_id' => $this->sucursal->id, 'clave' => $clave, 'valor' => $valor]);
        }

        $this->admin = User::create([
            'nombre' => 'Admin F4', 'usuario' => 'admin_f4', 'password_hash' => Hash::make('x'),
            'rol' => 'admin', 'permisos' => null, 'activo' => true,
        ]);
    }

    private function comoAdmin(): self
    {
        $this->actingAs($this->admin)->withSession(['sucursal_id' => $this->sucursal->id]);

        return $this;
    }

    private function producto(array $extra = [], float $stockInicial = 0, ?string $fechaLote = null): Producto
    {
        $p = Producto::create(array_merge([
            'descripcion' => 'ProdF4 ' . Str::random(6),
            'precio_costo' => 5, 'precio_venta' => 10, 'precio_mayoreo' => 9,
            'tipo_venta' => 'unidad', 'usa_inventario' => true, 'usa_vencimiento' => false, 'activo' => true,
        ], $extra));
        if ($stockInicial > 0) {
            $this->stock->mover($p->id, $this->sucursal->id, $stockInicial, 'entrada', '', '', $this->admin->id, $fechaLote);
        }

        return $p;
    }

    public function test_cotizacion_crear_imprimir_y_convertir_a_venta(): void
    {
        $p = $this->producto([], 10);

        $items = [['producto_id' => $p->id, 'descripcion' => $p->descripcion, 'cantidad' => 2, 'precio' => 10, 'descuento' => 0, 'tipo_precio' => 'normal']];
        $this->comoAdmin()->post('/cotizaciones', [
            'items_json' => json_encode($items),
            'cliente_id' => 0, 'cliente_nombre' => 'Cliente Cot',
            'vigencia_dias' => 7, 'condiciones' => 'Pago contra entrega',
            'descuento_tipo' => 'monto', 'descuento_global' => 3,
        ])->assertRedirect();

        $cot = \App\Models\Cotizacion::where('cliente_nombre', 'Cliente Cot')->firstOrFail();
        $this->assertSame('COT-00001', $cot->folio);
        $this->assertEqualsWithDelta(17.0, (float) $cot->total, 0.001);

        // Vista de impresión
        $this->comoAdmin()->get("/cotizaciones?tab=historial&id={$cot->id}")
            ->assertInertia(fn (Assert $page) => $page->component('Cotizaciones/Index')
                ->where('cotVer.id', $cot->id)->has('cotItemsVer', 1));

        // Vender -> carga en Ventas -> la venta marca la cotización como vendida
        $this->comoAdmin()->post("/cotizaciones/{$cot->id}/vender")
            ->assertRedirect(route('ventas.index', ['cotizacion' => $cot->id]));

        $resp = $this->postJson('/api/ventas', [
            'sucursal_id' => $this->sucursal->id,
            'items' => [['producto_id' => $p->id, 'cantidad' => 2, 'precio' => 10, 'descuento' => 0]],
            'metodo_pago' => 'efectivo', 'pago_recibido' => 17, 'descuento_global' => 3,
            'cotizacion_id' => $cot->id,
        ])->assertOk();

        $this->assertSame('vendida', $cot->fresh()->estado);
        $this->assertSame($resp->json('venta_id'), (int) $cot->fresh()->venta_id);
    }

    public function test_facturas_lista_y_ticket_imprimible(): void
    {
        $p = $this->producto([], 5);
        $resp = $this->comoAdmin()->postJson('/api/ventas', [
            'sucursal_id' => $this->sucursal->id,
            'items' => [['producto_id' => $p->id, 'cantidad' => 1, 'precio' => 10, 'descuento' => 0]],
            'metodo_pago' => 'efectivo', 'pago_recibido' => 20,
        ])->assertOk();
        $ventaId = $resp->json('venta_id');

        $this->comoAdmin()->get("/facturas?ticket_print={$ventaId}")
            ->assertInertia(fn (Assert $page) => $page->component('Facturas/Index')
                ->where('ticket.id', $ventaId)
                ->where('ticket.config.encabezado', 'Mi Tienda')
                ->has('ticketItems', 1));
    }

    public function test_compra_directa_actualiza_stock_y_costo(): void
    {
        $p = $this->producto(['precio_costo' => 5], 2);
        $prov = \App\Models\Proveedor::create(['nombre' => 'Prov F4', 'activo' => true]);

        $this->comoAdmin()->post('/compras/directa', [
            'proveedor_id' => $prov->id, 'notas' => 'test',
            'items_json' => json_encode([['producto_id' => $p->id, 'cantidad' => 10, 'costo' => 6]]),
        ])->assertRedirect(route('compras.index', ['tab' => 'recibidas']));

        $this->assertEqualsWithDelta(12.0, $this->stock->stockActual($p->id, $this->sucursal->id), 0.001);
        $this->assertEqualsWithDelta(6.0, (float) $p->fresh()->precio_costo, 0.001);
        $this->assertDatabaseHas('compras', ['proveedor_id' => $prov->id, 'sucursal_id' => $this->sucursal->id]);
    }

    public function test_orden_manual_y_recepcion_parcial(): void
    {
        $p = $this->producto(['precio_costo' => 4], 1);
        $prov = \App\Models\Proveedor::create(['nombre' => 'Prov Ord', 'activo' => true]);

        $this->comoAdmin()->post('/compras/orden-manual', [
            'proveedor_id' => $prov->id,
            'items_json' => json_encode([['producto_id' => $p->id, 'cantidad' => 10, 'costo' => 4]]),
        ])->assertRedirect(route('compras.index', ['tab' => 'ordenes']));

        $orden = \App\Models\OrdenCompra::where('proveedor_id', $prov->id)->firstOrFail();
        $this->assertSame('OC-00001', $orden->folio);
        $itemId = \Illuminate\Support\Facades\DB::table('orden_items')->where('orden_id', $orden->id)->value('id');

        $this->comoAdmin()->post("/compras/{$orden->id}/recibir", ['rec_' . $itemId => 6])
            ->assertRedirect(route('compras.index', ['tab' => 'recibidas']));

        $this->assertSame('recibida', $orden->fresh()->estado);
        $this->assertEqualsWithDelta(7.0, $this->stock->stockActual($p->id, $this->sucursal->id), 0.001);
    }

    public function test_orden_desde_sugeridas(): void
    {
        $p = $this->producto([], 1);
        $this->stock->asegurarProductoSucursal($p->id, $this->sucursal->id);
        \Illuminate\Support\Facades\DB::table('producto_sucursal')
            ->where('producto_id', $p->id)->where('sucursal_id', $this->sucursal->id)
            ->update(['minimo' => 10, 'maximo' => 50]);
        $prov = \App\Models\Proveedor::create(['nombre' => 'Prov Sug', 'activo' => true]);

        $this->comoAdmin()->post('/compras/generar-orden', [
            'proveedor_id' => $prov->id, 'sel' => [$p->id], 'cantidad_' . $p->id => 20,
        ])->assertRedirect(route('compras.index', ['tab' => 'ordenes']));

        $this->assertDatabaseHas('ordenes_compra', ['proveedor_id' => $prov->id, 'sucursal_id' => $this->sucursal->id]);
    }

    public function test_paquete_no_aparece_en_sugeridas_pero_agotado_sin_minimo_si(): void
    {
        $paquete = $this->producto([
            'descripcion' => 'Paquete Bajo ' . Str::random(5),
            'tipo_venta' => 'paquete',
        ]);
        $this->stock->asegurarProductoSucursal($paquete->id, $this->sucursal->id);
        DB::table('producto_sucursal')
            ->where('producto_id', $paquete->id)->where('sucursal_id', $this->sucursal->id)
            ->update(['minimo' => 1, 'maximo' => 10]);

        $agotado = $this->producto(['descripcion' => 'Agotado sin minimo ' . Str::random(5)]);
        $this->stock->asegurarProductoSucursal($agotado->id, $this->sucursal->id);

        $this->comoAdmin()->get('/compras')->assertInertia(fn (Assert $page) => $page
            ->where('sugeridas', function ($rows) use ($paquete, $agotado) {
                $ids = collect($rows)->pluck('id');

                return $ids->doesntContain($paquete->id) && $ids->contains($agotado->id);
            }));

        $this->comoAdmin()->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('alertas.stock_bajo', 0));

        $this->comoAdmin()->get('/inventario?filter=low_stock')->assertInertia(fn (Assert $page) => $page
            ->where('existencias.data', function ($rows) use ($paquete, $agotado) {
                $ids = collect($rows)->pluck('id');

                return $ids->doesntContain($paquete->id) && $ids->doesntContain($agotado->id);
            }));
    }

    public function test_traslado_enviar_recibir_con_perdida_y_lotes(): void
    {
        $p = $this->producto(['usa_vencimiento' => true], 0);
        $this->stock->mover($p->id, $this->sucursal->id, 5, 'entrada', '', '', $this->admin->id, '2026-05-01');
        $this->stock->mover($p->id, $this->sucursal->id, 5, 'entrada', '', '', $this->admin->id, '2026-09-01');

        $this->comoAdmin()->post('/traslados', [
            'sucursal_destino_id' => $this->otra->id,
            'enviar_ahora' => true, 'auto_recibir' => false,
            'comentarios' => 'test',
            'items_json' => json_encode([['producto_id' => $p->id, 'cantidad' => 7]]),
        ])->assertRedirect(route('traslados.index', ['tab' => 'historial']));

        // Origen: FEFO consumió 5 del lote mayo + 2 del lote septiembre.
        $this->assertEqualsWithDelta(3.0, $this->stock->stockActual($p->id, $this->sucursal->id), 0.001);

        $traslado = \App\Models\Traslado::firstOrFail();
        $itemId = \Illuminate\Support\Facades\DB::table('traslado_items')->where('traslado_id', $traslado->id)->value('id');

        // Destino recibe 6 de 7 (pérdida 1) — como la sesión sigue en Central,
        // la recepción se valida contra el destino cambiando la sucursal de sesión.
        $this->actingAs($this->admin)->withSession(['sucursal_id' => $this->otra->id]);
        $this->post("/traslados/{$traslado->id}/recibir", ['rec_' . $itemId => 6])
            ->assertRedirect();

        $this->assertSame('recibido', $traslado->fresh()->estado);
        // Destino: lote mayo 5 + lote septiembre 1 (en orden de consumo)
        $loteMayo = StockLote::where('producto_id', $p->id)->where('sucursal_id', $this->otra->id)
            ->where('fecha_vencimiento', '2026-05-01')->first();
        $loteSept = StockLote::where('producto_id', $p->id)->where('sucursal_id', $this->otra->id)
            ->where('fecha_vencimiento', '2026-09-01')->first();
        $this->assertEqualsWithDelta(5.0, (float) ($loteMayo?->cantidad ?? 0), 0.001);
        $this->assertEqualsWithDelta(1.0, (float) ($loteSept?->cantidad ?? 0), 0.001);
        $this->assertEqualsWithDelta(6.0, $this->stock->stockActual($p->id, $this->otra->id), 0.001);
    }

    public function test_traslado_cancelado_repone_origen(): void
    {
        $p = $this->producto([], 10);

        $this->comoAdmin()->post('/traslados', [
            'sucursal_destino_id' => $this->otra->id,
            'enviar_ahora' => true, 'auto_recibir' => false,
            'items_json' => json_encode([['producto_id' => $p->id, 'cantidad' => 4]]),
        ])->assertRedirect();

        $traslado = \App\Models\Traslado::firstOrFail();
        $this->assertEqualsWithDelta(6.0, $this->stock->stockActual($p->id, $this->sucursal->id), 0.001);

        $this->comoAdmin()->post("/traslados/{$traslado->id}/cancelar")->assertRedirect();
        $this->assertSame('cancelado', $traslado->fresh()->estado);
        $this->assertEqualsWithDelta(10.0, $this->stock->stockActual($p->id, $this->sucursal->id), 0.001);
    }

    public function test_baja_vencido_por_lote_y_comercial_contra_excedente(): void
    {
        $p = $this->producto(['usa_vencimiento' => true, 'precio_costo' => 5, 'precio_venta' => 8], 0);
        $this->stock->mover($p->id, $this->sucursal->id, 5, 'entrada', '', '', $this->admin->id, '2026-01-01');
        $lote = StockLote::where('producto_id', $p->id)->firstOrFail();

        // Baja vencido por lote
        $this->comoAdmin()->post('/bajas', [
            'producto_id' => $p->id, 'stock_lote_id' => $lote->id, 'cantidad' => 2,
            'tipo_baja' => 'vencido', 'basado_en' => 'costo', 'motivo' => 'Vencido test',
        ])->assertRedirect();
        $this->assertEqualsWithDelta(3.0, (float) $lote->fresh()->cantidad, 0.001);

        // Comercial sin excedente -> error
        $this->comoAdmin()->post('/bajas', [
            'producto_id' => $p->id, 'cantidad' => 1, 'tipo_baja' => 'comercial',
            'basado_en' => 'costo', 'motivo' => 'Merma',
        ])->assertSessionHasErrors('cantidad');
        // La transacción revirtió la salida: el lote sigue en 3
        $this->assertEqualsWithDelta(3.0, (float) $lote->fresh()->cantidad, 0.001);

        // Con excedente (cierre con diferencia +100)
        \App\Models\CajaTurno::create([
            'sucursal_id' => $this->sucursal->id, 'usuario_id' => $this->admin->id,
            'estado' => 'cerrada', 'fondo_inicial' => 250,
            'efectivo_esperado' => 250, 'efectivo_real' => 350, 'diferencia' => 100,
            'fecha_apertura' => now(), 'fecha_cierre' => now(),
        ]);

        $this->comoAdmin()->post('/bajas', [
            'producto_id' => $p->id, 'cantidad' => 2, 'tipo_baja' => 'comercial',
            'basado_en' => 'costo', 'motivo' => 'Merma comercial',
        ])->assertRedirect();

        $this->assertEqualsWithDelta(1.0, (float) $lote->fresh()->cantidad, 0.001);
        $this->assertDatabaseHas('bajas', ['producto_id' => $p->id, 'monto_excedente_usado' => 10]);
    }

    public function test_paginas_complementarias_renderizan_y_permisos(): void
    {
        $sinPermiso = User::create([
            'nombre' => 'Sin F4', 'usuario' => 'sin_f4', 'password_hash' => Hash::make('x'),
            'rol' => 'cajero', 'sucursal_id' => $this->sucursal->id, 'permisos' => [], 'activo' => true,
        ]);

        $this->actingAs($sinPermiso)->withSession(['sucursal_id' => $this->sucursal->id])
            ->get('/cotizaciones')->assertForbidden();
        $this->actingAs($sinPermiso)->withSession(['sucursal_id' => $this->sucursal->id])
            ->get('/compras')->assertForbidden();

        foreach ([
            '/cotizaciones' => 'Cotizaciones/Index',
            '/facturas' => 'Facturas/Index',
            '/compras' => 'Compras/Index',
            '/traslados' => 'Traslados/Index',
            '/bajas' => 'Bajas/Index',
            '/etiquetas' => 'Etiquetas/Index',
        ] as $url => $componente) {
            $this->comoAdmin()->get($url)
                ->assertInertia(fn (Assert $page) => $page->component($componente));
        }
    }
}
