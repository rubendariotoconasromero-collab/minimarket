<?php

namespace Tests\Feature;

use App\Domain\Stock\StockService;
use App\Models\Configuracion;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ReportesConfigTest extends TestCase
{
    use DatabaseTransactions;

    private Sucursal $sucursal;

    private User $admin;

    private StockService $stock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stock = app(StockService::class);
        $this->sucursal = Sucursal::create(['nombre' => 'Central F5 ' . Str::random(5), 'activa' => true]);

        foreach ([
            'fondo_inicial_caja' => '250', 'permitir_venta_sin_stock' => '0', 'pin_administrativo' => '1234',
            'habilitar_puntos' => '1', 'puntos_por_monto' => '100', 'puntos_otorgados' => '1',
            'valor_punto' => '1', 'tipo_descuento_punto' => 'monto', 'iva_porcentaje' => '13',
            'qr_simulado' => '1', 'qr_cuenta' => 'CTA-TEST', 'ticket_ancho' => '80',
        ] as $clave => $valor) {
            Configuracion::create(['sucursal_id' => $this->sucursal->id, 'clave' => $clave, 'valor' => $valor]);
        }

        $this->admin = User::create([
            'nombre' => 'Admin F5', 'usuario' => 'admin_f5', 'password_hash' => Hash::make('x'),
            'rol' => 'admin', 'permisos' => null, 'activo' => true,
        ]);
    }

    private function comoAdmin(): self
    {
        $this->actingAs($this->admin)->withSession(['sucursal_id' => $this->sucursal->id]);

        return $this;
    }

    private function cfg(string $clave, ?int $sucursalId = null): ?string
    {
        $v = Configuracion::where('sucursal_id', $sucursalId ?? $this->sucursal->id)->where('clave', $clave)->value('valor');

        return $v === null ? null : (string) $v;
    }

    private function productoConVenta(float $precio = 100, float $costo = 60): Producto
    {
        $p = Producto::create([
            'descripcion' => 'ProdF5 ' . Str::random(6),
            'precio_costo' => $costo, 'precio_venta' => $precio, 'precio_mayoreo' => $precio * 0.9,
            'tipo_venta' => 'unidad', 'usa_inventario' => true, 'usa_vencimiento' => false, 'activo' => true,
        ]);
        $this->stock->mover($p->id, $this->sucursal->id, 10, 'entrada', '', '', $this->admin->id);

        $this->comoAdmin()->postJson('/api/ventas', [
            'sucursal_id' => $this->sucursal->id,
            'items' => [['producto_id' => $p->id, 'cantidad' => 1, 'precio' => $precio, 'descuento' => 0]],
            'metodo_pago' => 'efectivo', 'pago_recibido' => $precio,
        ])->assertOk();

        return $p;
    }

    public function test_reportes_resumen_kpis_y_graficos(): void
    {
        $p = $this->productoConVenta(100, 60);
        \App\Models\Gasto::create([
            'sucursal_id' => $this->sucursal->id, 'usuario_id' => $this->admin->id,
            'concepto' => 'Test F5', 'monto' => 20, 'afecta_caja' => true,
        ]);

        $this->comoAdmin()->get('/reportes?periodo=hoy')
            ->assertInertia(fn (Assert $page) => $page->component('Reportes/Index')
                ->where('kpis.total_ventas', 100)
                ->where('kpis.ganancia_neta', 20)
                ->where('kpis.ticket_promedio', 100)
                ->where('kpis.proyeccion_mensual', 3000)
                ->where('chart.metodoData.0', 100)
                ->has('masVendidos', 1));
    }

    public function test_reportes_tabs_ventas_vendidos_qr_y_exportaciones(): void
    {
        $p = $this->productoConVenta(50, 30);

        $this->comoAdmin()->get('/reportes?tab=ventas&periodo=hoy')
            ->assertInertia(fn (Assert $page) => $page->where('tab', 'ventas')->has('ventasDetalle', 1));

        $this->comoAdmin()->get('/reportes?tab=vendidos&periodo=hoy')
            ->assertInertia(fn (Assert $page) => $page->where('tab', 'vendidos')->has('vendidosDetalle', 1));

        $respVentas = $this->comoAdmin()->get('/reportes/exportar-ventas?periodo=hoy');
        $respVentas->assertOk();
        $this->assertStringContainsString('SC-00001', $respVentas->streamedContent());

        $respVendidos = $this->comoAdmin()->get('/reportes/exportar-vendidos?periodo=hoy');
        $respVendidos->assertOk();
        $this->assertStringContainsString($p->descripcion, $respVendidos->streamedContent());

        // QR: genera + simula + cobro, luego aparece en la pestaña QR
        $qrId = $this->postJson('/api/qr/generar', ['monto' => 10, 'tipo' => 'dinamico'])->assertOk()->json('qr_id');
        $this->postJson('/api/qr/simular', ['qr_id' => $qrId])->assertOk();

        $this->comoAdmin()->get('/reportes?tab=qr&periodo=hoy')
            ->assertInertia(fn (Assert $page) => $page->where('tab', 'qr')->has('qrDetalle', 1));
    }

    public function test_reportes_permiso_denegado(): void
    {
        $cajero = User::create([
            'nombre' => 'Sin F5', 'usuario' => 'sin_f5', 'password_hash' => Hash::make('x'),
            'rol' => 'cajero', 'sucursal_id' => $this->sucursal->id, 'permisos' => [], 'activo' => true,
        ]);

        $this->actingAs($cajero)->withSession(['sucursal_id' => $this->sucursal->id])
            ->get('/reportes')->assertForbidden();
    }

    public function test_configuracion_impresora_puntos_facturacion_bascula(): void
    {
        $this->comoAdmin()->put('/configuracion/impresora', [
            'ticket_ancho' => '58', 'ticket_encabezado' => 'Tienda X', 'ticket_pie' => 'Vuelva pronto',
            'mostrar_logo_ticket' => true, 'imprimir_cierre_auto' => false,
        ])->assertRedirect();
        $this->assertSame('58', $this->cfg('ticket_ancho'));
        $this->assertSame('Tienda X', $this->cfg('ticket_encabezado'));
        $this->assertSame('1', $this->cfg('mostrar_logo_ticket'));
        $this->assertSame('0', $this->cfg('imprimir_cierre_auto'));

        $this->comoAdmin()->put('/configuracion/puntos', [
            'habilitar_puntos' => true, 'puntos_por_monto' => 50, 'puntos_otorgados' => 2,
            'valor_punto' => 0.5, 'tipo_descuento_punto' => 'porcentaje',
        ])->assertRedirect();
        $this->assertSame('50', $this->cfg('puntos_por_monto'));
        $this->assertSame('porcentaje', $this->cfg('tipo_descuento_punto'));

        $this->comoAdmin()->put('/configuracion/facturacion', ['iva_porcentaje' => 13])
            ->assertRedirect();
        $this->assertSame('13', $this->cfg('iva_porcentaje'));

        $this->comoAdmin()->put('/configuracion/bascula', [
            'bascula_habilitada' => true, 'bascula_modelo' => 'Torrey MFQ',
            'bascula_puerto' => 'COM2', 'bascula_etiquetas_prefijo' => '2', 'bascula_etiquetas_tipo' => 'peso',
        ])->assertRedirect();
        $this->assertSame('Torrey MFQ', $this->cfg('bascula_modelo'));
        $this->assertSame('peso', $this->cfg('bascula_etiquetas_tipo'));
    }

    public function test_configuracion_cajeros_crud_y_permisos(): void
    {
        $this->comoAdmin()->post('/configuracion/cajeros', [
            'nombre' => 'Cajero Nuevo', 'usuario' => 'nuevo_f5', 'password' => 'secret',
            'rol' => 'cajero', 'sucursal_id' => $this->sucursal->id, 'permisos' => ['ventas', 'pos'],
        ])->assertRedirect();

        $u = User::where('usuario', 'nuevo_f5')->firstOrFail();
        $this->assertSame(['ventas', 'pos'], $u->permisos);
        $this->assertTrue($u->tienePermiso('ventas'));
        $this->assertFalse($u->tienePermiso('productos'));

        $this->comoAdmin()->put("/configuracion/cajeros/{$u->id}", [
            'nombre' => 'Cajero Admin', 'usuario' => 'nuevo_f5', 'rol' => 'admin', 'permisos' => [],
        ])->assertRedirect();
        $this->assertNull($u->fresh()->permisos);
        $this->assertTrue($u->fresh()->tienePermiso('configuracion'));

        $this->comoAdmin()->delete("/configuracion/cajeros/{$u->id}")->assertRedirect();
        $this->assertFalse((bool) $u->fresh()->activo);
    }

    public function test_configuracion_qr_y_estatico(): void
    {
        $this->comoAdmin()->put('/configuracion/pagos-qr', [
            'qr_habilitado' => true, 'qr_simulado' => true, 'qr_voz_alerta' => true, 'qr_bip_alerta' => false,
            'qr_tipo_preferido' => 'estatico', 'qr_cuenta' => 'CTA-999', 'qr_moneda' => 'BOB',
            'qr_username' => 'userbanco', 'qr_password' => 'clavebanco',
        ])->assertRedirect();
        $this->assertSame('CTA-999', $this->cfg('qr_cuenta'));
        $this->assertSame('0', $this->cfg('qr_bip_alerta'));

        $this->comoAdmin()->post('/configuracion/pagos-qr/estatico')->assertRedirect();
        $this->assertStringContainsString('MINIMARKET-ESTATICO|CTA-999|BOB', (string) $this->cfg('qr_estatico_payload'));
        $this->assertNotEmpty($this->cfg('qr_estatico_id'));
        $this->assertDatabaseHas('qr_pagos', ['qr_id' => $this->cfg('qr_estatico_id'), 'tipo' => 'estatico']);
    }

    public function test_datos_sincronizar_y_reiniciar(): void
    {
        $p = $this->productoConVenta(10, 6);
        $otra = Sucursal::create(['nombre' => 'Otra F5 ' . Str::random(5), 'activa' => true]);

        $this->comoAdmin()->post('/configuracion/sincronizar')->assertRedirect();
        $this->assertDatabaseHas('producto_sucursal', ['producto_id' => $p->id, 'sucursal_id' => $otra->id, 'stock' => 0]);

        $this->comoAdmin()->post('/configuracion/reiniciar-inventario', ['motivo_reset' => 'Test'])
            ->assertRedirect();
        $this->assertEqualsWithDelta(0.0, $this->stock->stockActual($p->id, $this->sucursal->id), 0.001);
    }

    public function test_limpiar_conservando_requiere_pin_y_conserva_catalogo(): void
    {
        $p = $this->productoConVenta(10, 6);
        $this->assertSame(1, Venta::count());

        $this->comoAdmin()->post('/configuracion/limpiar', ['pin_confirmacion' => '0000'])
            ->assertSessionHasErrors('pin_confirmacion');
        $this->assertSame(1, Venta::count());

        $this->comoAdmin()->post('/configuracion/limpiar', ['pin_confirmacion' => '1234'])
            ->assertRedirect(route('configuracion.index', ['tab' => 'datos']));
        $this->assertSame(0, Venta::count());
        $this->assertNotNull($p->fresh());
        $this->assertEqualsWithDelta(0.0, $this->stock->stockActual($p->id, $this->sucursal->id), 0.001);
    }

    public function test_idempotencia_offline_mismo_uuid_no_duplica(): void
    {
        $p = Producto::create([
            'descripcion' => 'Idem ' . Str::random(6), 'precio_costo' => 5, 'precio_venta' => 10,
            'precio_mayoreo' => 9, 'tipo_venta' => 'unidad', 'usa_inventario' => true,
            'usa_vencimiento' => false, 'activo' => true,
        ]);
        $this->stock->mover($p->id, $this->sucursal->id, 10, 'entrada', '', '', $this->admin->id);

        $payload = [
            'sucursal_id' => $this->sucursal->id,
            'items' => [['producto_id' => $p->id, 'cantidad' => 2, 'precio' => 10, 'descuento' => 0]],
            'metodo_pago' => 'efectivo', 'pago_recibido' => 20,
            'client_uuid' => 'uuid-test-' . Str::random(8),
        ];

        $r1 = $this->comoAdmin()->postJson('/api/ventas', $payload)->assertOk();
        $r2 = $this->postJson('/api/ventas', $payload)->assertOk();

        $this->assertSame($r1->json('venta_id'), $r2->json('venta_id'));
        $this->assertTrue((bool) $r2->json('duplicada'));
        $this->assertSame(1, Venta::count());
        $this->assertEqualsWithDelta(8.0, $this->stock->stockActual($p->id, $this->sucursal->id), 0.001);
    }
}
