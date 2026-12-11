<?php

namespace Tests\Feature;

use App\Domain\Stock\StockService;
use App\Models\Configuracion;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class QaEndurecimientoTest extends TestCase
{
    use DatabaseTransactions;

    private Sucursal $sucursal;

    private User $admin;

    private StockService $stock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stock = app(StockService::class);
        $this->sucursal = Sucursal::create(['nombre' => 'Central QA ' . Str::random(5), 'activa' => true]);

        foreach ([
            'fondo_inicial_caja' => '250', 'permitir_venta_sin_stock' => '0', 'pin_administrativo' => '1234',
            'habilitar_puntos' => '1', 'puntos_por_monto' => '100', 'puntos_otorgados' => '1',
            'valor_punto' => '1', 'tipo_descuento_punto' => 'monto', 'iva_porcentaje' => '13',
            'qr_simulado' => '1',
        ] as $clave => $valor) {
            Configuracion::create(['sucursal_id' => $this->sucursal->id, 'clave' => $clave, 'valor' => $valor]);
        }

        $this->admin = User::create([
            'nombre' => 'Admin QA', 'usuario' => 'admin_qa', 'password_hash' => Hash::make('x'),
            'rol' => 'admin', 'permisos' => null, 'activo' => true,
        ]);
    }

    private function cajero(string $usuario, array $permisos): User
    {
        return User::create([
            'nombre' => $usuario, 'usuario' => $usuario, 'password_hash' => Hash::make('x'),
            'rol' => 'cajero', 'sucursal_id' => $this->sucursal->id,
            'permisos' => $permisos, 'activo' => true,
        ]);
    }

    private function comoAdmin(): self
    {
        $this->actingAs($this->admin)->withSession(['sucursal_id' => $this->sucursal->id]);

        return $this;
    }

    public function test_cabeceras_de_seguridad(): void
    {
        $resp = $this->get('/login');
        $resp->assertOk();
        $resp->assertHeader('X-Content-Type-Options', 'nosniff');
        $resp->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $resp->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_matriz_de_permisos_en_todas_las_rutas(): void
    {
        $sinPermisos = $this->cajero('sin_qa', []);
        $rutas = [
            '/ventas', '/pos', '/clientes', '/creditos', '/gastos', '/cierre-caja',
            '/productos', '/inventario', '/ajustes-inventario', '/cotizaciones',
            '/facturas', '/compras', '/traslados', '/bajas', '/etiquetas',
            '/reportes', '/configuracion', '/sucursales',
        ];

        foreach ($rutas as $ruta) {
            $this->actingAs($sinPermisos)->withSession(['sucursal_id' => $this->sucursal->id])
                ->get($ruta)->assertForbidden();
            $this->comoAdmin()->get($ruta)->assertOk();
        }
    }

    public function test_busqueda_resiste_inyeccion_sql(): void
    {
        $p = Producto::create([
            'descripcion' => 'Arroz QA', 'precio_costo' => 1, 'precio_venta' => 2,
            'tipo_venta' => 'unidad', 'usa_inventario' => true, 'activo' => true,
        ]);

        $resp = $this->comoAdmin()->getJson("/api/buscar-productos?q=" . urlencode("'; DROP TABLE productos; --"));
        $resp->assertOk();
        $this->assertSame(0, count($resp->json()));
        $this->assertNotNull($p->fresh(), 'La tabla productos debe seguir existiendo');
    }

    public function test_subida_imagen_invalida_es_rechazada(): void
    {
        $archivo = UploadedFile::fake()->createWithContent('mal.txt', 'esto no es imagen');

        $this->comoAdmin()->post('/productos', [
            'descripcion' => 'Prod Img Test',
            'precio_costo' => 1, 'precio_venta' => 2, 'precio_mayoreo' => 0,
            'tipo_venta' => 'unidad', 'imagen_file' => $archivo,
        ])->assertSessionHasErrors('imagen_file');
    }

    public function test_rate_limit_en_login(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->from('/login')
                ->post('/login', ['usuario' => 'admin_qa', 'contrasena' => 'incorrecta'])
                ->assertRedirect('/login')
                ->assertSessionHasErrors('usuario');
        }

        // El sexto intento (incluso con la clave correcta) debe bloquearse sin autenticar
        $this->from('/login')
            ->post('/login', ['usuario' => 'admin_qa', 'contrasena' => 'x'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('usuario');
        $this->assertGuest();
    }

    public function test_concurrencia_dos_cajeros_folios_unicos_y_stock(): void
    {
        $p = Producto::create([
            'descripcion' => 'Concurrencia QA', 'precio_costo' => 5, 'precio_venta' => 10,
            'precio_mayoreo' => 9, 'tipo_venta' => 'unidad', 'usa_inventario' => true,
            'usa_vencimiento' => false, 'activo' => true,
        ]);
        $this->stock->mover($p->id, $this->sucursal->id, 3, 'entrada', '', '', $this->admin->id);

        $cajero1 = $this->cajero('caja_qa1', ['ventas', 'cierre_caja']);
        $cajero2 = $this->cajero('caja_qa2', ['ventas', 'cierre_caja']);

        $payload = fn (int $cant) => [
            'sucursal_id' => $this->sucursal->id,
            'items' => [['producto_id' => $p->id, 'cantidad' => $cant, 'precio' => 10, 'descuento' => 0]],
            'metodo_pago' => 'efectivo', 'pago_recibido' => $cant * 10,
        ];

        $r1 = $this->actingAs($cajero1)->withSession(['sucursal_id' => $this->sucursal->id])
            ->postJson('/api/ventas', $payload(2))->assertOk();
        $r2 = $this->actingAs($cajero2)->withSession(['sucursal_id' => $this->sucursal->id])
            ->postJson('/api/ventas', $payload(1))->assertOk();

        $this->assertNotSame($r1->json('folio'), $r2->json('folio'), 'Los folios de dos cajas no deben colisionar');
        $this->assertEqualsWithDelta(0.0, $this->stock->stockActual($p->id, $this->sucursal->id), 0.001);

        // Una tercera venta ya no puede pasar: stock agotado, sin folio quemado ni venta creada
        $this->actingAs($cajero1)->withSession(['sucursal_id' => $this->sucursal->id])
            ->postJson('/api/ventas', $payload(1))->assertStatus(422);
        $this->assertSame(2, \App\Models\Venta::count());
    }

    public function test_comando_backup_crea_dump(): void
    {
        $ruta = storage_path('app/backups/test-qa-backup.sql');
        @unlink($ruta);

        try {
            $code = Artisan::call('minimarket:backup', ['--path' => $ruta]);
            $this->assertSame(0, $code);
            $this->assertFileExists($ruta);
            $this->assertStringContainsString('CREATE TABLE', (string) file_get_contents($ruta));
        } finally {
            @unlink($ruta);
        }
    }
}
