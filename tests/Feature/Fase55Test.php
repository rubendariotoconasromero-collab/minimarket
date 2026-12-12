<?php

namespace Tests\Feature;

use App\Domain\Stock\StockService;
use App\Models\Configuracion;
use App\Models\OrdenCompra;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Fase55Test extends TestCase
{
    use DatabaseTransactions;

    private Sucursal $sucursal;

    private User $admin;

    private StockService $stock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stock = app(StockService::class);
        $this->sucursal = Sucursal::create(['nombre' => 'Central F55 ' . Str::random(5), 'activa' => true]);

        foreach ([
            'fondo_inicial_caja' => '250', 'permitir_venta_sin_stock' => '0', 'pin_administrativo' => '1234',
            'habilitar_puntos' => '1', 'puntos_por_monto' => '100000', 'puntos_otorgados' => '1',
            'valor_punto' => '1', 'tipo_descuento_punto' => 'monto', 'iva_porcentaje' => '13',
            'qr_simulado' => '1',
            'bascula_habilitada' => '1', 'bascula_etiquetas_prefijo' => '20', 'bascula_etiquetas_tipo' => 'peso',
        ] as $clave => $valor) {
            Configuracion::create(['sucursal_id' => $this->sucursal->id, 'clave' => $clave, 'valor' => $valor]);
        }

        $this->admin = User::create([
            'nombre' => 'Admin F55', 'usuario' => 'admin_f55', 'password_hash' => Hash::make('x'),
            'rol' => 'admin', 'permisos' => null, 'activo' => true,
        ]);
    }

    private function comoAdmin(): self
    {
        $this->actingAs($this->admin)->withSession(['sucursal_id' => $this->sucursal->id]);

        return $this;
    }

    public function test_costo_historico_no_cambia_si_luego_cambia_el_costo_actual(): void
    {
        $p = Producto::create([
            'descripcion' => 'Prod Costo ' . Str::random(5),
            'precio_costo' => 60, 'precio_venta' => 100, 'precio_mayoreo' => 90,
            'tipo_venta' => 'unidad', 'usa_inventario' => true, 'usa_vencimiento' => false, 'activo' => true,
        ]);
        $this->stock->mover($p->id, $this->sucursal->id, 5, 'entrada', '', '', $this->admin->id);

        $this->comoAdmin()->postJson('/api/ventas', [
            'sucursal_id' => $this->sucursal->id,
            'items' => [['producto_id' => $p->id, 'cantidad' => 1, 'precio' => 100, 'descuento' => 0]],
            'metodo_pago' => 'efectivo', 'pago_recibido' => 100,
        ])->assertOk();

        $item = DB::table('venta_items')->where('venta_id', \App\Models\Venta::first()->id)->first();
        $this->assertEqualsWithDelta(60.0, (float) $item->costo_unitario, 0.001);

        // El costo actual del producto cambia después de la venta…
        $p->update(['precio_costo' => 999]);

        // …pero la ganancia reportada usa el costo congelado (100 − 60 = 40).
        $this->comoAdmin()->get('/reportes?periodo=hoy')
            ->assertInertia(fn (Assert $page) => $page->component('Reportes/Index')
                ->where('kpis.ganancia_neta', 40)
                ->where('kpis.costo_vendido', 60));
    }

    public function test_exportar_orden_devuelve_csv(): void
    {
        $prov = \App\Models\Proveedor::create(['nombre' => 'Prov F55', 'activo' => true]);
        $p = Producto::create([
            'descripcion' => 'Prod Orden F55', 'precio_costo' => 4, 'precio_venta' => 8,
            'tipo_venta' => 'unidad', 'usa_inventario' => true, 'activo' => true,
        ]);
        $orden = OrdenCompra::create([
            'folio' => 'OC-00001', 'proveedor_id' => $prov->id,
            'sucursal_id' => $this->sucursal->id, 'usuario_id' => $this->admin->id,
            'estado' => 'pendiente', 'total' => 40,
        ]);
        DB::table('orden_items')->insert([
            'orden_id' => $orden->id, 'producto_id' => $p->id, 'cantidad' => 10, 'costo' => 4, 'subtotal' => 40,
        ]);

        $resp = $this->comoAdmin()->get("/compras/{$orden->id}/exportar");
        $resp->assertOk();
        $contenido = $resp->streamedContent();
        $this->assertStringContainsString('Prod Orden F55', $contenido);
        $this->assertStringContainsString('OC-00001', $contenido);
    }

    public function test_cola_offline_solo_admin(): void
    {
        $this->comoAdmin()->get('/cola-offline')
            ->assertInertia(fn (Assert $page) => $page->component('ColaOffline/Index'));

        $cajero = User::create([
            'nombre' => 'Cajero F55', 'usuario' => 'cajero_f55', 'password_hash' => Hash::make('x'),
            'rol' => 'cajero', 'sucursal_id' => $this->sucursal->id, 'permisos' => ['ventas'], 'activo' => true,
        ]);

        $this->actingAs($cajero)->withSession(['sucursal_id' => $this->sucursal->id])
            ->get('/cola-offline')->assertForbidden();
    }

    public function test_dashboard_expone_kpis_y_alertas(): void
    {
        $this->comoAdmin()->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->component('Dashboard')
                ->has('kpis.ventas_hoy_total')
                ->has('kpis.productos')
                ->has('stockBajoLista')
                ->has('porVencerLista')
                ->where('alertas.stock_bajo', fn ($v) => is_int($v))
                ->where('alertas.total', fn ($v) => is_int($v)));
    }

    public function test_sugeridos_ordena_por_mas_vendidos(): void
    {
        $mk = function (string $desc) {
            $p = Producto::create([
                'descripcion' => $desc, 'precio_costo' => 5, 'precio_venta' => 10, 'precio_mayoreo' => 9,
                'tipo_venta' => 'unidad', 'usa_inventario' => true, 'usa_vencimiento' => false, 'activo' => true,
            ]);
            $this->stock->mover($p->id, $this->sucursal->id, 50, 'entrada', '', '', $this->admin->id);

            return $p;
        };
        $pPoco = $mk('Sugerido Poco');
        $pTop = $mk('Sugerido Top');

        $venta = fn (Producto $p, int $cant) => $this->comoAdmin()->postJson('/api/ventas', [
            'sucursal_id' => $this->sucursal->id,
            'items' => [['producto_id' => $p->id, 'cantidad' => $cant, 'precio' => 10, 'descuento' => 0]],
            'metodo_pago' => 'efectivo', 'pago_recibido' => $cant * 10,
        ])->assertOk();

        $venta($pPoco, 1);
        $venta($pTop, 5);

        $resp = $this->comoAdmin()->getJson('/api/buscar-productos?sugeridos=1&limit=50')->assertOk();
        $ids = array_column($resp->json(), 'id');
        $this->assertLessThan(array_search($pPoco->id, $ids), array_search($pTop->id, $ids), 'El más vendido debe ir primero');
    }

    public function test_ventas_expone_config_bascula(): void
    {
        $this->comoAdmin()->get('/ventas')
            ->assertInertia(fn (Assert $page) => $page->component('Ventas/Index')
                ->where('posConfig.bascula_prefijo', '20')
                ->where('posConfig.bascula_tipo', 'peso')
                ->where('posConfig.bascula_habilitada', true));
    }

    public function test_peso_usa_destino_del_servidor_y_no_se_cachea(): void
    {
        config(['services.balanza.ip' => '192.168.1.6']);
        Http::preventStrayRequests();
        Http::fake(['http://192.168.1.6:5000/api/peso' => Http::response([
            'conectada' => true, 'estable' => true, 'gramos' => 36, 'lecturas' => 100, 'unidad' => 'kg',
        ])]);

        $this->getJson('/api/balanza/peso')->assertUnauthorized();
        Http::assertNothingSent();
        $response = $this->comoAdmin()->getJson('/api/balanza/peso?ip=127.0.0.1')
            ->assertOk()->assertJsonPath('peso', 0.036)->assertJsonPath('estable', true);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        Http::assertSentCount(1);
    }

    public function test_peso_rechaza_respuesta_invalida_y_conexion_fallida(): void
    {
        Http::fake(['*' => Http::sequence()->push(['gramos' => 36])->pushFailedConnection()]);
        $this->comoAdmin()->getJson('/api/balanza/peso')->assertStatus(502);
        $this->getJson('/api/balanza/peso')->assertStatus(503);
    }
}
