<?php

namespace Tests\Feature;

use App\Domain\Stock\StockService;
use App\Models\Configuracion;
use App\Models\Departamento;
use App\Models\Pesaje;
use App\Models\Producto;
use App\Models\Promocion;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PesajeTest extends TestCase
{
    use DatabaseTransactions;

    private Sucursal $sucursal;

    private User $operador;

    private Producto $producto;

    private array $datos;

    private array $peso = [
        'conectada' => true, 'estable' => true, 'gramos' => 1250, 'unidad' => 'kg', 'lecturas' => 20,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.balanza.ip' => '192.0.2.1']);
        Http::preventStrayRequests();
        Http::fake(['http://192.0.2.1:5000/api/peso' => fn () => Http::response($this->peso)]);

        $this->sucursal = Sucursal::create(['nombre' => 'Central pesaje', 'activa' => true]);
        Configuracion::create(['sucursal_id' => $this->sucursal->id, 'clave' => 'bascula_habilitada', 'valor' => '1']);
        Configuracion::create(['sucursal_id' => $this->sucursal->id, 'clave' => 'pesaje_emision', 'valor' => '1']);
        $this->operador = $this->usuario(['pesaje']);
        $this->producto = Producto::create([
            'descripcion' => 'Carne de res', 'precio_venta' => 65, 'tipo_venta' => 'granel', 'activo' => true,
        ]);
        app(StockService::class)->mover($this->producto->id, $this->sucursal->id, 10, 'entrada', '', '', $this->operador->id);
        $this->datos = [
            'sucursal_id' => $this->sucursal->id, 'producto_id' => $this->producto->id,
            'gramos' => 1250, 'precio_kg' => '65.00', 'client_uuid' => (string) Str::uuid(),
        ];
    }

    private function usuario(array $permisos): User
    {
        return User::create([
            'nombre' => 'Operador', 'usuario' => Str::random(12), 'password_hash' => 'sin acceso',
            'sucursal_id' => $this->sucursal->id, 'rol' => 'cajero', 'activo' => true, 'permisos' => $permisos,
        ]);
    }

    private function emitir(): string
    {
        return $this->actingAs($this->operador)->postJson('/api/pesajes', $this->datos)
            ->assertCreated()->json('codigo');
    }

    public function test_la_pantalla_solo_muestra_categorias_de_granel_de_la_sucursal_sin_abrir_caja(): void
    {
        $this->get('/pesaje')->assertRedirect(route('login'));
        $this->actingAs($this->usuario(['ventas']))->get('/pesaje')->assertForbidden();
        $carnes = Departamento::create(['nombre' => 'Carnes '.Str::random(6)]);
        $otro = Departamento::create(['nombre' => 'Otros '.Str::random(6)]);
        $this->producto->update(['departamento_id' => $carnes->id]);
        Producto::create(['descripcion' => 'Sin asignar', 'tipo_venta' => 'granel', 'departamento_id' => $otro->id]);
        $this->actingAs($this->operador)->get('/pesaje')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Pesaje/Index')
                ->where('habilitada', true)->has('departamentos', 1)->where('departamentos.0.id', $carnes->id));
        $this->getJson('/api/pesajes/productos?q=Carne&departamento_id='.$carnes->id)->assertJsonCount(1);
        $this->getJson('/api/pesajes/productos?page=2')->assertExactJson([]);
        $this->getJson('/api/pesajes/productos?departamento_id='.$otro->id)->assertExactJson([]);
        $this->assertDatabaseCount('caja_turnos', 0);
        Http::assertNothingSent();
    }

    public function test_pausa_de_sucursal_impide_nuevas_bolsas_pero_conserva_historial_recuperacion_y_cobro(): void
    {
        $codigo = $this->emitir();
        $admin = $this->usuario([]);
        $admin->update(['rol' => 'admin']);
        $this->actingAs($admin)->put('/configuracion/bascula', [
            'bascula_puerto' => 'usb', 'bascula_habilitada' => true, 'pesaje_emision' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->operador)->get('/pesaje')->assertInertia(fn (Assert $page) => $page
            ->where('habilitada', true)->where('emision', false));
        $this->postJson('/api/pesajes', $this->datos)->assertOk()->assertJsonPath('codigo', $codigo);
        $this->postJson('/api/pesajes', ['client_uuid' => (string) Str::uuid()] + $this->datos)->assertConflict();
        Http::assertSentCount(1);
        $this->getJson('/api/pesajes/'.$codigo)->assertOk();
        $this->actingAs($this->usuario(['ventas']))->getJson('/api/ventas/pesajes/'.$codigo)->assertOk();
        $this->postJson('/api/ventas', $this->cobro($codigo))->assertOk();
        $this->assertDatabaseCount('pesajes', 1);
    }

    public function test_operador_exclusivo_inicia_en_la_balanza(): void
    {
        $this->operador->update(['password_hash' => Hash::make('prueba')]);
        $this->post('/login', ['usuario' => $this->operador->usuario, 'contrasena' => 'prueba'])
            ->assertRedirect('/pesaje');
    }

    public function test_caja_lee_el_pesaje_original_sin_operador_balanza_ni_movimientos(): void
    {
        $ruta = '/api/ventas/pesajes/';
        $this->getJson($ruta.'980006')->assertUnauthorized();
        $this->peso['gramos'] = $this->datos['gramos'] = 70;
        $this->producto->update(['descripcion' => 'Pollo entero 1 kg', 'precio_venta' => 21]);
        $this->datos['precio_kg'] = '21.00';
        $codigo = $this->emitir();
        $this->getJson($ruta.$codigo)->assertForbidden();
        $this->producto->update(['descripcion' => 'Nombre nuevo', 'precio_venta' => 30]);
        $kardex = DB::table('movimientos_kardex')->count();
        foreach (['ventas', 'pos'] as $permiso) {
            $this->actingAs($this->usuario([$permiso]))->getJson($ruta.$codigo)
                ->assertOk()->assertExactJson([
                    'tipo' => 'pesaje', 'estado' => 'pendiente', 'codigo' => $codigo,
                    'producto_id' => $this->producto->id, 'descripcion' => 'Pollo entero 1 kg',
                    'gramos' => 70, 'precio_kg' => '21.00', 'importe' => '1.47',
                ]);
            $this->getJson('/api/pesajes/'.$codigo)->assertForbidden();
        }
        Http::assertSentCount(1);
        $this->assertDatabaseCount('movimientos_kardex', $kardex);
        $this->assertDatabaseCount('ventas', 0);
        $this->assertDatabaseCount('caja_turnos', 0);
        $this->assertDatabaseCount('pesaje_eventos', 1);
        $this->assertDatabaseHas('pesajes', ['codigo' => $codigo, 'estado' => 'pendiente']);
    }

    public function test_caja_informa_estados_y_aisla_sucursales_sin_revelar_datos(): void
    {
        $codigo = $this->emitir();
        $ruta = '/api/ventas/pesajes/'.$codigo;
        $otra = Sucursal::create(['nombre' => 'Segunda', 'activa' => true]);
        $cajero = $this->usuario(['ventas']);
        $cajero->update(['sucursal_id' => $otra->id]);
        $this->actingAs($cajero)->getJson($ruta)->assertForbidden()
            ->assertJsonPath('message', "La etiqueta $codigo pertenece a otra sucursal.")
            ->assertJsonMissingPath('producto_id');
        $this->getJson($ruta.'?sucursal_id='.$this->sucursal->id)->assertConflict();
        $this->actingAs($this->usuario(['pos']));
        Pesaje::where('codigo', $codigo)->update(['estado' => 'anulado']);
        $this->getJson($ruta)->assertConflict()->assertJsonPath('message', "La etiqueta $codigo está anulada.");
        Pesaje::where('codigo', $codigo)->update(['estado' => 'cobrado']);
        $this->getJson($ruta)->assertConflict()->assertJsonPath('message', "La etiqueta $codigo ya fue cobrada.");
    }

    public function test_un_folio_inexistente_no_coincide_con_productos_parecidos(): void
    {
        $this->actingAs($this->usuario(['pos']));
        $this->producto->update(['codigo_barras' => '19800010']);
        $this->getJson('/api/ventas/pesajes/980001')->assertNotFound()
            ->assertJsonPath('message', 'No existe la etiqueta 980001.');
        $this->getJson('/api/ventas/pesajes/98001')->assertNotFound();
        $this->getJson('/api/ventas/pesajes/9812345678901')->assertNotFound();
        $this->producto->update(['codigo_barras' => '98987654']);
        $this->getJson('/api/ventas/pesajes/98987654')->assertOk()
            ->assertExactJson(['tipo' => 'producto', 'codigo' => '98987654']);
        $this->getJson('/api/buscar-productos?exacto=1&q=989876')->assertExactJson([]);
        $this->getJson('/api/buscar-productos?exacto=1&q=98987654')->assertJsonCount(1);
    }

    public function test_cobro_etiquetado_requiere_identificador_de_reintento(): void
    {
        $codigo = $this->emitir();
        $this->actingAs($this->usuario(['ventas']))->postJson('/api/ventas', [
            'items' => [[
                'producto_id' => $this->producto->id, 'cantidad' => 1.250, 'precio' => 65, 'pesaje_codigo' => $codigo,
            ]],
            'metodo_pago' => 'efectivo', 'pago_recibido' => 100,
        ])->assertUnprocessable()->assertJsonValidationErrors('client_uuid');
        $this->assertDatabaseCount('ventas', 0);
        $this->assertDatabaseHas('pesajes', ['codigo' => $codigo, 'estado' => 'pendiente']);
    }

    private function cobro(string $codigo): array
    {
        return [
            'client_uuid' => (string) Str::uuid(), 'sucursal_id' => $this->sucursal->id,
            'items' => [[
                'producto_id' => $this->producto->id, 'cantidad' => $this->datos['gramos'] / 1000,
                'precio' => (float) $this->datos['precio_kg'], 'pesaje_codigo' => $codigo,
            ]],
            'metodo_pago' => 'efectivo', 'pago_recibido' => 100,
        ];
    }

    public function test_ticket_mixto_recupera_venta_y_conserva_folio_al_devolver_y_cancelar(): void
    {
        $this->peso['gramos'] = $this->datos['gramos'] = 70;
        $this->producto->update(['descripcion' => 'Pollo entero 1 kg', 'precio_venta' => 21]);
        $this->datos['precio_kg'] = '21.00';
        $codigo = $this->emitir();
        $this->producto->update(['descripcion' => 'Otro nombre', 'precio_venta' => 30]);
        $leche = Producto::create(['descripcion' => 'Leche', 'precio_venta' => 6.50, 'tipo_venta' => 'unidad', 'usa_inventario' => false]);
        $venta = $this->cobro($codigo);
        $venta['items'][] = ['producto_id' => $leche->id, 'cantidad' => 1, 'precio' => 6.5];
        $venta['pago_recibido'] = 10;
        $caja = $this->usuario(['ventas']);
        $otra = $this->usuario(['pos']);
        foreach ([$caja, $otra] as $usuario) {
            $this->actingAs($usuario)->postJson('/api/ventas/validar-pesajes', $venta)->assertOk()->assertJsonPath('subtotal', 7.97);
        }
        $this->assertDatabaseCount('caja_turnos', 0);
        $respuesta = $this->actingAs($caja)->postJson('/api/ventas', $venta)->assertOk()
            ->assertJson(['total' => 7.97, 'cambio' => 2.03, 'duplicada' => false])->json();
        $id = $respuesta['venta_id'];
        $this->postJson('/api/ventas', $venta)->assertOk()->assertJson(['venta_id' => $id, 'duplicada' => true]);
        $this->postJson('/api/ventas', ['pago_recibido' => 15] + $venta)->assertUnprocessable();
        $this->actingAs($otra)->postJson('/api/ventas', $this->cobro($codigo))->assertUnprocessable();
        $this->postJson('/api/ventas/validar-pesajes', $venta)->assertUnprocessable();
        $this->assertDatabaseCount('ventas', 1);
        $this->assertDatabaseCount('venta_items', 2);
        $detalle = $this->getJson("/api/ventas/$id")->assertOk()->assertJsonMissingPath('hash_solicitud')
            ->assertJsonFragment(['pesaje_codigo' => $codigo, 'descripcion' => 'Pollo entero 1 kg'])->json('items');
        $linea = collect($detalle)->firstWhere('pesaje_codigo', $codigo)['id'];
        $this->assertDatabaseHas('pesajes', ['codigo' => $codigo, 'estado' => 'cobrado', 'venta_item_id' => $linea]);
        $this->actingAs($this->usuario(['facturas']))->get('/facturas?ticket_print='.$id)
            ->assertOk()->assertInertia(fn (Assert $page) => $page->where('ticketItems.0.pesaje_codigo', $codigo)
                ->where('ticket.id', $id)->missing('ticket.hash_solicitud'));
        $this->actingAs($otra);
        $stock = fn () => app(StockService::class)->stockActual($this->producto->id, $this->sucursal->id);
        $this->assertEquals(9.93, $stock());
        $this->postJson("/api/ventas/$id/devoluciones", ['venta_item_id' => $linea, 'cantidad' => 0.070])
            ->assertOk()->assertJsonPath('monto', 1.47);
        $this->assertEquals(10, $stock());
        $this->getJson('/api/ventas/pesajes/'.$codigo)->assertConflict();
        $otra->update(['rol' => 'admin']);
        $this->postJson("/api/ventas/$id/cancelar")->assertOk();
        $this->assertEquals(10, $stock());
        $this->postJson('/api/ventas', $this->cobro($codigo))->assertUnprocessable();
        $this->actingAs($this->operador)->getJson('/api/pesajes?estado=cobrado&fecha='.today()->toDateString().'&operador_id='.$this->operador->id)
            ->assertOk()->assertJsonPath('data.0.ticket_folio', $respuesta['folio'])->assertJsonPath('data.0.venta_estado', 'cancelada')
            ->assertJsonPath('resumen.cobrado.gramos', '70')->assertJsonPath('resumen.cobrado.importe', '1.47');
        $this->getJson('/api/pesajes?estado=pendiente')->assertJsonCount(0, 'data');
        $this->postJson("/api/pesajes/$codigo/imprimir")->assertConflict();
    }

    public function test_rechaza_datos_alterados_repetidos_y_stock_insuficiente_sin_cobro_parcial(): void
    {
        $venta = $this->cobro($this->emitir());
        $this->datos['client_uuid'] = (string) Str::uuid();
        $segunda = $this->cobro($this->emitir());
        $this->actingAs($this->usuario(['pos']));
        foreach (['precio' => 1, 'gramos' => 1, 'importe' => 1, 'cantidad' => 1, 'descuento' => 1, 'producto_id' => 0] as $campo => $valor) {
            $copia = $venta;
            $copia['items'][0][$campo] = $valor;
            $this->postJson('/api/ventas', $copia)->assertUnprocessable();
        }
        $venta['items'][] = $venta['items'][0];
        $this->postJson('/api/ventas', $venta)->assertUnprocessable();
        $venta['items'][1] = $segunda['items'][0];
        $venta['pago_recibido'] = 200;
        app(StockService::class)->mover($this->producto->id, $this->sucursal->id, -8, 'salida', '', '', $this->operador->id);
        $this->postJson('/api/ventas', $venta)->assertUnprocessable();
        $this->assertDatabaseCount('ventas', 0);
        $this->assertSame(2, Pesaje::where('estado', 'pendiente')->count());
    }

    public function test_fallo_despues_del_descuento_revierte_stock_turno_y_folios(): void
    {
        $venta = $this->cobro($this->emitir());
        $this->datos['client_uuid'] = (string) Str::uuid();
        $venta['items'][] = $this->cobro($this->emitir())['items'][0];
        $venta['pago_recibido'] = 200;
        $cajero = $this->usuario(['ventas']);
        $evento = 'eloquent.updated: '.Pesaje::class;
        $contador = 0;
        \Illuminate\Support\Facades\Event::listen($evento, function () use (&$contador) {
            if (++$contador === 2) {
                throw new \DomainException('Interrupción de prueba');
            }
        });
        $this->actingAs($cajero)->postJson('/api/ventas', $venta)->assertUnprocessable()
            ->assertJsonPath('error', 'Interrupción de prueba');
        $this->assertDatabaseCount('ventas', 0);
        $this->assertDatabaseCount('venta_items', 0);
        $this->assertDatabaseCount('caja_turnos', 0);
        $this->assertSame(2, Pesaje::where('estado', 'pendiente')->whereNull('venta_item_id')->count());
        $this->assertEquals(10, app(StockService::class)->stockActual($this->producto->id, $this->sucursal->id));
        $this->postJson('/api/ventas', $venta)->assertOk()->assertJsonPath('total', 162.5);
        $this->assertSame(2, Pesaje::where('estado', 'cobrado')->count());
    }

    public function test_pago_qr_dinamico_exige_monto_confirmado_y_no_permite_otro_cobro(): void
    {
        Configuracion::create(['sucursal_id' => $this->sucursal->id, 'clave' => 'qr_simulado', 'valor' => '1']);
        $venta = $this->cobro($this->emitir());
        $this->datos['client_uuid'] = (string) Str::uuid();
        $otra = $this->cobro($this->emitir());
        $this->actingAs($this->usuario(['pos']));
        $venta['metodo_pago'] = 'qr';
        $qr = $this->postJson('/api/qr/generar', ['tipo' => 'dinamico', 'monto' => 81.25])->assertOk()->json('qr_id');
        $venta['qr_id'] = $qr;
        $this->postJson('/api/ventas', $venta)->assertUnprocessable();
        $this->postJson('/api/qr/simular', ['qr_id' => $qr])->assertOk();
        $this->postJson('/api/ventas', ['descuento_global' => 1] + $venta)->assertUnprocessable();
        $this->postJson('/api/ventas', $venta)->assertOk()->assertJsonPath('total', 81.25);
        $this->postJson('/api/ventas', $venta)->assertOk()->assertJsonPath('duplicada', true);
        $this->postJson('/api/ventas', ['metodo_pago' => 'qr', 'qr_id' => $qr] + $otra)->assertUnprocessable();
        $this->assertDatabaseCount('ventas', 1);
        $this->assertSame(1, Pesaje::where('estado', 'pendiente')->count());
    }

    public function test_reintento_devuelve_el_mismo_folio_sin_turno_venta_ni_movimiento(): void
    {
        $movimientos = DB::table('movimientos_kardex')->count();
        $codigo = $this->emitir();
        $this->assertMatchesRegularExpression('/^98(?:[0-9]{2}){2,7}$/', $codigo);
        $this->assertNotContains($codigo, ['980001', '980002']);
        $this->peso['conectada'] = false;
        $this->producto->update(['precio_venta' => 70, 'descripcion' => 'Otra descripción']);
        $this->postJson('/api/pesajes', $this->datos)->assertOk()->assertJson([
            'codigo' => $codigo, 'operador_id' => $this->operador->id, 'descripcion' => 'Carne de res',
            'gramos' => 1250, 'precio_kg' => '65.00', 'importe' => '81.25', 'estado' => 'pendiente',
        ])->assertJsonMissingPath('client_uuid');
        $this->postJson('/api/pesajes', ['gramos' => 1249] + $this->datos)->assertConflict();
        Http::assertSentCount(1);
        $this->assertDatabaseCount('pesajes', 1);
        $this->assertDatabaseCount('pesaje_eventos', 1);
        $this->assertDatabaseCount('ventas', 0);
        $this->assertDatabaseCount('caja_turnos', 0);
        $this->assertDatabaseCount('movimientos_kardex', $movimientos);
        $this->assertSame(10.0, app(StockService::class)->stockActual($this->producto->id, $this->sucursal->id));
    }

    public function test_solo_pesaje_no_autoriza_cobrar_y_ventas_no_autoriza_pesar(): void
    {
        $this->getJson('/api/pesajes')->assertUnauthorized();
        $this->actingAs($this->usuario(['ventas']))->postJson('/api/pesajes', $this->datos)->assertForbidden();
        $this->getJson('/api/pesajes/productos')->assertForbidden();
        $this->actingAs($this->operador)->getJson('/api/balanza/peso')->assertOk()->assertJsonPath('gramos', 1250);
        foreach (['/api/ventas', '/api/caja/abrir', '/api/caja/cerrar', '/api/qr/generar'] as $url) {
            $this->postJson($url)->assertForbidden();
        }
        $this->get('/ventas')->assertForbidden();
        $this->get('/pos')->assertForbidden();
        $this->getJson('/api/buscar-productos?all=1')->assertForbidden();
        $this->getJson('/api/productos/'.$this->producto->id)->assertForbidden();
    }

    public function test_el_catalogo_no_reutiliza_un_folio_emitido(): void
    {
        $codigo = $this->emitir();
        $this->actingAs($this->usuario(['productos']))->post('/productos', [
            'descripcion' => 'Producto', 'codigo_barras' => $codigo, 'tipo_venta' => 'unidad',
            'precio_costo' => 1, 'precio_venta' => 2,
        ])->assertSessionHasErrors('codigo_barras');
        $csv = UploadedFile::fake()->createWithContent('productos.csv', "$codigo,Producto,1,2,2,1\n");
        $this->post('/productos/importar', ['archivo' => $csv])->assertRedirect();
        $this->assertDatabaseMissing('productos', ['codigo_barras' => $codigo]);
    }

    public function test_el_administrador_puede_crear_un_operador_sin_ventas(): void
    {
        $admin = $this->usuario([]);
        $admin->update(['rol' => 'admin']);
        $this->actingAs($admin)->post('/configuracion/cajeros', [
            'nombre' => 'Carnicería', 'usuario' => 'carniceria_prueba', 'rol' => 'cajero',
            'password' => Str::random(20), 'sucursal_id' => $this->sucursal->id, 'permisos' => ['pesaje'],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $operador = User::where('usuario', 'carniceria_prueba')->firstOrFail();
        $this->assertSame(['pesaje'], $operador->permisos);
        $this->actingAs($operador)->postJson('/api/pesajes', $this->datos)->assertCreated();
        $this->postJson('/api/ventas')->assertForbidden();
    }

    public function test_aislamiento_de_operadores_y_sucursales(): void
    {
        $codigo = $this->emitir();
        $otro = $this->usuario(['pesaje']);
        $this->actingAs($otro)->getJson('/api/pesajes')->assertJsonCount(0, 'data');
        $this->getJson("/api/pesajes/$codigo")->assertNotFound();
        $this->postJson('/api/pesajes', $this->datos)->assertConflict();
        $otra = Sucursal::create(['nombre' => 'Otra', 'activa' => true]);
        $this->postJson('/api/pesajes', ['sucursal_id' => $otra->id] + $this->datos)->assertConflict();
        $this->withSession(['sucursal_id' => $otra->id])->getJson('/api/pesajes')->assertForbidden();
        $otro->update(['sucursal_id' => $otra->id, 'permisos' => ['pesaje', 'pesaje_anular']]);
        $this->getJson('/api/pesajes/productos')->assertExactJson([]);
        $this->postJson("/api/pesajes/$codigo/anular", ['motivo' => 'Error'])->assertNotFound();
        $this->assertDatabaseHas('pesajes', ['codigo' => $codigo, 'estado' => 'pendiente']);
    }

    public function test_solo_granel_activo_de_la_sucursal_y_precio_con_promocion(): void
    {
        $unidad = Producto::create(['descripcion' => 'Pan', 'tipo_venta' => 'unidad', 'activo' => true]);
        app(StockService::class)->asegurarProductoSucursal($unidad->id, $this->sucursal->id);
        Promocion::create(['producto_id' => $this->producto->id, 'tipo' => 'monto', 'valor' => 5, 'activa' => true]);
        $this->actingAs($this->operador)->getJson('/api/pesajes/productos')
            ->assertJsonCount(1)->assertJsonPath('0.precio_kg', 60)->assertJsonMissingPath('0.precio_costo');
        $this->postJson('/api/pesajes', ['producto_id' => $unidad->id] + $this->datos)
            ->assertUnprocessable()->assertJsonValidationErrors('producto_id');
        $this->postJson('/api/pesajes', $this->datos)->assertConflict()->assertJsonPath('precio_kg', 60);
        $this->assertDatabaseCount('pesajes', 0);
        $this->postJson('/api/pesajes', ['precio_kg' => 60, 'importe' => 1, 'estado' => 'cobrado'] + $this->datos)
            ->assertCreated()->assertJsonPath('importe', '75.00')->assertJsonPath('estado', 'pendiente');
        $this->producto->update(['activo' => false]);
        $this->getJson('/api/pesajes/productos')->assertExactJson([]);
    }

    public function test_no_emite_con_peso_invalido_o_distinto(): void
    {
        $this->actingAs($this->operador);
        $original = $this->peso;
        foreach ([['estable' => false], ['conectada' => false], ['lecturas' => 0], ['gramos' => 0], ['gramos' => -2]] as $error) {
            $this->peso = $error + $original;
            $this->postJson('/api/pesajes', $this->datos)->assertUnprocessable()->assertJsonValidationErrors('gramos');
        }
        $this->peso = ['gramos' => 1251] + $original;
        $this->postJson('/api/pesajes', $this->datos)->assertConflict()->assertJsonPath('gramos', 1251);
        $this->postJson('/api/pesajes', ['client_uuid' => ''] + $this->datos)->assertUnprocessable();
        $this->assertDatabaseCount('pesajes', 0);
        $this->assertDatabaseCount('pesaje_eventos', 0);
    }

    public function test_bolsas_distintas_y_redondeo_de_medio_centavo(): void
    {
        $this->datos['gramos'] = $this->peso['gramos'] = 1;
        $primera = $this->emitir();
        $this->datos['client_uuid'] = (string) Str::uuid();
        $segunda = $this->emitir();
        $this->assertNotSame($primera, $segunda);
        $this->getJson('/api/pesajes?estado=pendiente')->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.importe', '0.07');
        Pesaje::where('codigo', $segunda)->update(['estado' => 'cobrado']);
        $this->actingAs($this->usuario(['pesaje', 'pesaje_anular', 'pesaje_reimprimir']));
        foreach (['reimprimir', 'anular'] as $accion) {
            $this->postJson("/api/pesajes/$segunda/$accion", ['motivo' => 'Prueba'])->assertConflict();
        }
    }

    public function test_impresion_reimpresion_y_anulacion_auditadas_sin_reactivar_folio(): void
    {
        $codigo = $this->emitir();
        $ruta = "/api/pesajes/$codigo";
        $this->postJson("$ruta/imprimir")->assertOk();
        $this->postJson("$ruta/imprimir")->assertConflict();
        $this->postJson("$ruta/reimprimir")->assertForbidden();
        $this->postJson("$ruta/anular")->assertForbidden();

        $this->producto->update(['precio_venta' => 99]);
        $suplente = $this->usuario(['pesaje', 'pesaje_reimprimir']);
        $this->actingAs($suplente)->postJson("$ruta/reimprimir")->assertUnprocessable();
        $this->postJson("$ruta/reimprimir", ['motivo' => 'Papel atascado'])->assertOk()
            ->assertJson(['codigo' => $codigo, 'gramos' => 1250, 'precio_kg' => '65.00', 'importe' => '81.25']);
        $this->postJson("$ruta/anular")->assertForbidden();

        $supervisor = $this->usuario(['pesaje', 'pesaje_anular']);
        $this->actingAs($supervisor)->postJson("$ruta/anular", ['motivo' => ' '])->assertUnprocessable();
        $this->postJson("$ruta/anular", ['motivo' => 'Bolsa devuelta'])->assertOk()->assertJsonPath('estado', 'anulado');
        $this->postJson("$ruta/anular", ['motivo' => 'Otra vez'])->assertConflict();
        $this->actingAs($suplente)->postJson("$ruta/reimprimir", ['motivo' => 'No válido'])->assertConflict();
        $this->actingAs($this->operador)->postJson('/api/pesajes', $this->datos)->assertOk()->assertJsonPath('estado', 'anulado');
        $this->getJson($ruta)->assertOk()->assertJsonCount(4, 'eventos')
            ->assertJsonPath('eventos.1.tipo', 'intento_impresion')
            ->assertJsonPath('eventos.2.usuario_id', $suplente->id)
            ->assertJsonPath('eventos.2.motivo', 'Papel atascado')
            ->assertJsonPath('eventos.3.usuario_id', $supervisor->id)
            ->assertJsonPath('eventos.3.tipo', 'anulacion');
        Http::assertSentCount(1);
    }
}
