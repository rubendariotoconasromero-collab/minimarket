<?php

namespace Tests\Feature;

use App\Domain\Stock\StockService;
use App\Models\Producto;
use App\Models\ProductoComponente;
use App\Models\StockLote;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductosInventarioTest extends TestCase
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
        $this->sucursal = Sucursal::create(['nombre' => 'Central P2 ' . Str::random(5), 'activa' => true]);
        $this->admin = User::create([
            'nombre' => 'Admin P2', 'usuario' => 'admin_p2', 'password_hash' => Hash::make('x'),
            'rol' => 'admin', 'permisos' => null, 'activo' => true,
        ]);
        $this->cajero = User::create([
            'nombre' => 'Cajero P2', 'usuario' => 'cajero_p2', 'password_hash' => Hash::make('x'),
            'rol' => 'cajero', 'sucursal_id' => $this->sucursal->id, 'permisos' => [], 'activo' => true,
        ]);
    }

    private function comoAdmin(): self
    {
        $this->actingAs($this->admin)->withSession(['sucursal_id' => $this->sucursal->id]);

        return $this;
    }

    private function producto(array $extra = []): Producto
    {
        return Producto::create(array_merge([
            'descripcion' => 'Prod ' . Str::random(8),
            'precio_costo' => 5, 'precio_venta' => 8, 'precio_mayoreo' => 7,
            'tipo_venta' => 'unidad', 'usa_inventario' => true, 'usa_vencimiento' => false, 'activo' => true,
        ], $extra));
    }

    public function test_cajero_sin_permiso_no_accede_a_productos_ni_inventario(): void
    {
        $this->actingAs($this->cajero)->withSession(['sucursal_id' => $this->sucursal->id])
            ->get('/productos')->assertForbidden();
        $this->actingAs($this->cajero)->withSession(['sucursal_id' => $this->sucursal->id])
            ->get('/inventario')->assertForbidden();
        $this->actingAs($this->cajero)->withSession(['sucursal_id' => $this->sucursal->id])
            ->get('/ajustes-inventario')->assertForbidden();
    }

    public function test_crear_producto_unidad_con_stock_inicial(): void
    {
        $this->comoAdmin()->post('/productos', [
            'descripcion' => 'Arroz Test',
            'codigo_barras' => 'TEST-' . Str::random(6),
            'precio_costo' => 5, 'precio_venta' => 7.5, 'precio_mayoreo' => 6.8,
            'tipo_venta' => 'unidad', 'usa_inventario' => true, 'usa_vencimiento' => false,
            'existencia' => 10, 'minimo' => 2, 'maximo' => 100,
        ])->assertRedirect(route('productos.index'));

        $p = Producto::where('descripcion', 'Arroz Test')->firstOrFail();
        $this->assertEqualsWithDelta(10.0, $this->stock->stockActual($p->id, $this->sucursal->id), 0.001);
        $this->assertSame(0, StockLote::where('producto_id', $p->id)->count());
        $this->assertDatabaseHas('movimientos_kardex', ['producto_id' => $p->id, 'tipo' => 'inicial']);
    }

    public function test_producto_con_vencimiento_exige_fecha_de_lote_inicial(): void
    {
        $this->comoAdmin()->post('/productos', [
            'descripcion' => 'Leche Sin Fecha',
            'precio_costo' => 4, 'precio_venta' => 6, 'precio_mayoreo' => 0,
            'tipo_venta' => 'unidad', 'usa_inventario' => true, 'usa_vencimiento' => true,
            'existencia' => 5,
        ])->assertSessionHasErrors('fecha_vencimiento_inicial');
    }

    public function test_crear_producto_con_lote_y_precios_extra(): void
    {
        $this->comoAdmin()->post('/productos', [
            'descripcion' => 'Leche Test',
            'precio_costo' => 4, 'precio_venta' => 6.5, 'precio_mayoreo' => 5.8,
            'tipo_venta' => 'unidad', 'usa_inventario' => true, 'usa_vencimiento' => true,
            'existencia' => 20, 'fecha_vencimiento_inicial' => '2027-02-01',
            'minimo' => 5, 'maximo' => 60,
            'precios_extra' => [['nombre' => 'Caja x12', 'multiplicador' => 12, 'precio' => 70]],
        ])->assertRedirect(route('productos.index'));

        $p = Producto::where('descripcion', 'Leche Test')->firstOrFail();
        $lote = StockLote::where('producto_id', $p->id)->first();
        $this->assertNotNull($lote);
        $this->assertEqualsWithDelta(20.0, (float) $lote->cantidad, 0.001);
        $this->assertSame('2027-02-01', $lote->fecha_vencimiento->format('Y-m-d'));
        $this->assertDatabaseHas('producto_precios_extra', [
            'producto_id' => $p->id, 'nombre' => 'Caja x12', 'precio' => 70,
        ]);
    }

    public function test_crear_paquete_con_componentes_y_actualizarlo(): void
    {
        $a = $this->producto(['descripcion' => 'Comp A']);
        $b = $this->producto(['descripcion' => 'Comp B']);

        $this->comoAdmin()->post('/productos', [
            'descripcion' => 'Paquete Test',
            'precio_costo' => 12, 'precio_venta' => 18, 'precio_mayoreo' => 16,
            'tipo_venta' => 'paquete', 'usa_inventario' => true,
            'componentes' => [
                ['componente_id' => $a->id, 'cantidad' => 2],
                ['componente_id' => $b->id, 'cantidad' => 1],
            ],
        ])->assertRedirect(route('productos.index'));

        $paq = Producto::where('descripcion', 'Paquete Test')->firstOrFail();
        $this->assertSame(2, $paq->componentes()->count());

        $this->comoAdmin()->put("/productos/{$paq->id}", [
            'descripcion' => 'Paquete Test v2',
            'precio_costo' => 13, 'precio_venta' => 19, 'precio_mayoreo' => 17,
            'tipo_venta' => 'paquete', 'usa_inventario' => true,
            'componentes' => [['componente_id' => $b->id, 'cantidad' => 3]],
            'precios_extra' => [['nombre' => 'Promo pack', 'multiplicador' => 1, 'precio' => 15]],
        ])->assertRedirect(route('productos.index'));

        $paq->refresh();
        $this->assertSame('Paquete Test v2', $paq->descripcion);
        $this->assertSame(1, $paq->componentes()->count());
        $this->assertDatabaseHas('producto_precios_extra', ['producto_id' => $paq->id, 'nombre' => 'Promo pack']);
    }

    public function test_paquetes_muestran_stock_calculado_en_productos_e_inventario(): void
    {
        $a = $this->producto(['descripcion' => 'Comp Stock A ' . Str::random(4)]);
        $b = $this->producto(['descripcion' => 'Comp Stock B ' . Str::random(4)]);
        $this->stock->mover($a->id, $this->sucursal->id, 10, 'entrada', '', '', $this->admin->id);
        $this->stock->mover($b->id, $this->sucursal->id, 4, 'entrada', '', '', $this->admin->id);

        $paquete = $this->producto([
            'descripcion' => 'Paquete Stock ' . Str::random(4),
            'tipo_venta' => 'paquete',
        ]);
        $this->stock->asegurarProductoSucursal($paquete->id, $this->sucursal->id);
        ProductoComponente::create(['paquete_id' => $paquete->id, 'componente_id' => $a->id, 'cantidad' => 1]);
        ProductoComponente::create(['paquete_id' => $paquete->id, 'componente_id' => $b->id, 'cantidad' => 1]);

        $this->comoAdmin()->get('/productos?q=' . urlencode($paquete->descripcion))
            ->assertInertia(fn (Assert $page) => $page
                ->where('productos.data.0.stock', fn ($v) => (float) $v === 4.0)
                ->where('productos.data.0.stock_calculado', true));

        $this->comoAdmin()->get('/inventario?q=' . urlencode($paquete->descripcion))
            ->assertInertia(fn (Assert $page) => $page
                ->where('existencias.data.0.stock', fn ($v) => (float) $v === 4.0)
                ->where('existencias.data.0.stock_calculado', true));
    }

    public function test_editar_producto_multipart_como_la_ui(): void
    {
        $p = $this->producto(['descripcion' => 'Editar Multipart', 'precio_venta' => 10]);

        $this->comoAdmin()->post("/productos/{$p->id}", [
            '_method' => 'PUT',
            'descripcion' => 'Editar Multipart',
            'precio_costo' => 5,
            'precio_venta' => 7.8,
            'precio_mayoreo' => 0,
            'tipo_venta' => 'unidad',
            'usa_inventario' => 1,
            'usa_vencimiento' => 0,
            'imagen_file' => UploadedFile::fake()->image('producto.png'),
        ])->assertRedirect(route('productos.index'));

        $this->assertEqualsWithDelta(7.8, (float) $p->fresh()->precio_venta, 0.001);
        $this->assertNotEmpty($p->fresh()->imagen);
    }

    public function test_desactivar_y_activar_producto(): void
    {
        $p = $this->producto();
        $this->comoAdmin()->delete("/productos/{$p->id}")->assertRedirect();
        $this->assertFalse((bool) $p->fresh()->activo);

        $this->comoAdmin()->post("/productos/{$p->id}/activar")->assertRedirect();
        $this->assertTrue((bool) $p->fresh()->activo);
    }

    public function test_promocion_aplica_en_buscador(): void
    {
        $p = $this->producto(['descripcion' => 'PromoProd', 'precio_venta' => 100]);
        DB::table('promociones')->insert([
            'producto_id' => $p->id, 'tipo' => 'porcentaje', 'valor' => 10, 'activa' => 1,
            'fecha_inicio' => null, 'fecha_fin' => null,
        ]);

        $resp = $this->comoAdmin()->getJson('/api/buscar-productos?q=PromoProd');
        $resp->assertOk();
        $this->assertEqualsWithDelta(90.0, (float) $resp->json('0.precio_venta'), 0.001);
    }

    public function test_importar_csv_crea_producto_con_stock(): void
    {
        $codigo = 'IMP-' . Str::random(6);
        $archivo = UploadedFile::fake()->createWithContent('productos.csv',
            "codigo_barras,descripcion,precio_costo,precio_venta,precio_mayoreo,stock_inicial\n{$codigo},Importado Test,3,5,4.5,15\n");

        $this->comoAdmin()->post('/productos/importar', ['archivo' => $archivo])
            ->assertRedirect()
            ->assertSessionHas('success');

        $p = Producto::where('codigo_barras', $codigo)->firstOrFail();
        $this->assertEqualsWithDelta(15.0, $this->stock->stockActual($p->id, $this->sucursal->id), 0.001);
    }

    public function test_exportar_productos_devuelve_csv(): void
    {
        $p = $this->producto(['descripcion' => 'ExportableUno']);

        $resp = $this->comoAdmin()->get('/productos/exportar');
        $resp->assertOk();
        $this->assertStringContainsString('ExportableUno', $resp->streamedContent());
    }

    public function test_departamentos_y_proveedores_crud_basico(): void
    {
        $this->comoAdmin()->post('/departamentos', ['nombre' => 'Depto Test'])->assertRedirect();
        $this->assertDatabaseHas('departamentos', ['nombre' => 'Depto Test']);

        $this->comoAdmin()->post('/proveedores', ['nombre' => 'Prov Test', 'telefono' => '777'])->assertRedirect();
        $this->assertDatabaseHas('proveedores', ['nombre' => 'Prov Test']);
    }

    public function test_inventario_movimiento_y_ajuste_masivo(): void
    {
        $p = $this->producto();
        $this->stock->mover($p->id, $this->sucursal->id, 5, 'entrada', '', '', $this->admin->id);

        $this->comoAdmin()->post('/inventario/movimientos', [
            'producto_id' => $p->id, 'tipo' => 'entrada', 'cantidad' => 5, 'motivo' => 'Reposicion',
        ])->assertRedirect();
        $this->assertEqualsWithDelta(10.0, $this->stock->stockActual($p->id, $this->sucursal->id), 0.001);

        $this->comoAdmin()->post('/inventario/ajuste-masivo', [
            'cantidades' => [$p->id => 8],
        ])->assertRedirect();
        $this->assertEqualsWithDelta(8.0, $this->stock->stockActual($p->id, $this->sucursal->id), 0.001);
        $this->assertDatabaseHas('ajustes', ['sucursal_id' => $this->sucursal->id, 'tipo' => 'ajuste_masivo']);
    }

    public function test_conteo_fisico_por_lote_y_lote_nuevo(): void
    {
        $p = $this->producto(['usa_vencimiento' => true]);
        $this->stock->mover($p->id, $this->sucursal->id, 10, 'entrada', '', '', $this->admin->id, '2026-06-01');
        $lote = StockLote::where('producto_id', $p->id)->firstOrFail();

        $items = [
            ['producto_id' => $p->id, 'stock_lote_id' => $lote->id, 'stock_nuevo' => 7],
            ['producto_id' => $p->id, 'stock_lote_id' => null, 'fecha_vencimiento' => '2027-01-01', 'stock_nuevo' => 4],
        ];

        $this->comoAdmin()->post('/ajustes-inventario/conteo', [
            'motivo' => 'Conteo test',
            'items_json' => json_encode($items),
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertEqualsWithDelta(7.0, (float) $lote->fresh()->cantidad, 0.001);
        $this->assertDatabaseHas('stock_lotes', ['producto_id' => $p->id, 'fecha_vencimiento' => '2027-01-01', 'cantidad' => 4]);
        $this->assertEqualsWithDelta(11.0, $this->stock->stockActual($p->id, $this->sucursal->id), 0.001);
    }

    public function test_excel_ajuste_por_codigo(): void
    {
        $p = $this->producto(['codigo_barras' => 'EXC-' . Str::random(5)]);
        $this->stock->mover($p->id, $this->sucursal->id, 2, 'entrada', '', '', $this->admin->id);

        $archivo = UploadedFile::fake()->createWithContent('ajuste.csv', "{$p->codigo_barras},9\n");
        $this->comoAdmin()->post('/ajustes-inventario/excel', ['archivo' => $archivo])
            ->assertRedirect()->assertSessionHas('success');

        $this->assertEqualsWithDelta(9.0, $this->stock->stockActual($p->id, $this->sucursal->id), 0.001);
    }

    public function test_kardex_del_producto(): void
    {
        $p = $this->producto();
        $this->stock->mover($p->id, $this->sucursal->id, 3, 'entrada', 'Compra', '', $this->admin->id);

        $this->comoAdmin()->get("/productos/{$p->id}/kardex")
            ->assertInertia(fn (Assert $page) => $page
                ->component('Productos/Kardex')
                ->where('producto.id', $p->id)
                ->has('movimientos.data', 1)
            );
    }
}
