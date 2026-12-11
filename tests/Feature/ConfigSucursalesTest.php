<?php

namespace Tests\Feature;

use App\Models\Configuracion;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ConfigSucursalesTest extends TestCase
{
    use DatabaseTransactions;

    private Sucursal $actual;

    private Sucursal $otra;

    private User $admin;

    private User $cajeroSinPermiso;

    private User $cajeroFijo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actual = Sucursal::create(['nombre' => 'Central Test', 'activa' => true]);
        $this->otra = Sucursal::create(['nombre' => 'Norte Test', 'activa' => true]);

        Configuracion::create(['sucursal_id' => $this->actual->id, 'clave' => 'nombre_negocio', 'valor' => 'Minimarket Test']);
        Configuracion::create(['sucursal_id' => $this->actual->id, 'clave' => 'sincronizar_productos_nuevas_sucursales', 'valor' => '1']);
        Configuracion::create(['sucursal_id' => $this->actual->id, 'clave' => 'pin_administrativo', 'valor' => '9999']);

        $mk = fn (string $usuario, string $rol, ?int $sucursalId, array $permisos) => User::create([
            'nombre' => $usuario,
            'usuario' => $usuario,
            'password_hash' => Hash::make('x'),
            'rol' => $rol,
            'sucursal_id' => $sucursalId,
            'permisos' => $permisos,
            'activo' => true,
        ]);

        $this->admin = $mk('admin_cfg', 'admin', null, []);
        $this->cajeroSinPermiso = $mk('cajero_cfg0', 'cajero', $this->actual->id, []);
        $this->cajeroFijo = $mk('cajero_cfg1', 'cajero', $this->actual->id, ['ventas']);
    }

    private function comoAdmin(): self
    {
        $this->actingAs($this->admin)->withSession(['sucursal_id' => $this->actual->id]);

        return $this;
    }

    public function test_invitado_es_redirigido_al_login(): void
    {
        $this->get('/configuracion')->assertRedirect('/login');
    }

    public function test_cajero_sin_permiso_recibe_403(): void
    {
        $this->actingAs($this->cajeroSinPermiso)
            ->withSession(['sucursal_id' => $this->actual->id])
            ->get('/configuracion')
            ->assertForbidden();

        $this->actingAs($this->cajeroSinPermiso)
            ->withSession(['sucursal_id' => $this->actual->id])
            ->get('/sucursales')
            ->assertForbidden();
    }

    public function test_admin_ve_configuracion_de_su_sucursal(): void
    {
        $this->comoAdmin()
            ->get('/configuracion')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Configuracion/Index')
                ->where('config.nombre_negocio', 'Minimarket Test')
                ->where('sucursalActual', 'Central Test')
            );
    }

    public function test_prop_negocio_existe_con_y_sin_sesion(): void
    {
        $this->get('/login')->assertInertia(fn (Assert $page) => $page
            ->component('Auth/Login')
            ->has('negocio.nombre')
            ->has('negocio.logo'));

        $this->comoAdmin()->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('negocio.nombre', 'Minimarket Test')
            ->where('negocio.logo', ''));
    }

    public function test_guardar_configuracion_general_actualiza_claves(): void
    {
        $this->comoAdmin()->put('/configuracion/general', [
            'nombre_negocio' => 'Mi Tienda Nueva',
            'rfc_negocio' => '123456',
            'telefono_negocio' => '70000000',
            'direccion_negocio' => 'Calle Nueva 1',
            'moneda_simbolo' => 'Bs',
            'moneda_posicion' => 'antes',
            'moneda_decimales' => 2,
            'metodo_costeo' => 'costo_promedio',
            'alerta_vencimiento_meses' => 3,
            'pantalla_cliente_fit_mode' => 'contain',
            'pantalla_cliente_panel_pos_h' => 'izquierda',
            'pantalla_cliente_panel_pos_v' => 'arriba',
            'pin_administrativo' => '7777',
            'habilitar_vencimientos' => false,
            'habilitar_proveedores' => true,
            'permitir_venta_sin_stock' => true,
            'visor_imagen_habilitado' => false,
        ])->assertRedirect();

        $cfg = Configuracion::where('sucursal_id', $this->actual->id)->pluck('valor', 'clave');
        $this->assertSame('Mi Tienda Nueva', $cfg['nombre_negocio']);
        $this->assertSame('7777', $cfg['pin_administrativo']);
        $this->assertSame('0', $cfg['habilitar_vencimientos']);
        $this->assertSame('1', $cfg['habilitar_proveedores']);
        $this->assertSame('1', $cfg['permitir_venta_sin_stock']);
        $this->assertSame('costo_promedio', $cfg['metodo_costeo']);
        // La otra sucursal no debe tocarse.
        $this->assertSame(0, Configuracion::where('sucursal_id', $this->otra->id)->where('clave', 'nombre_negocio')->count());
    }

    public function test_guardar_general_multipart_como_la_ui(): void
    {
        $this->comoAdmin()->post('/configuracion/general', [
            '_method' => 'PUT',
            'nombre_negocio' => 'Minimarket Multipart',
            'moneda_simbolo' => 'Bs',
            'moneda_posicion' => 'antes',
            'moneda_decimales' => 2,
            'metodo_costeo' => 'ultimo_costo',
            'alerta_vencimiento_meses' => 1,
            'pantalla_cliente_fit_mode' => 'cover',
            'pantalla_cliente_panel_pos_h' => 'derecha',
            'pantalla_cliente_panel_pos_v' => 'abajo',
            'media_h_file' => UploadedFile::fake()->image('general.png'),
        ])->assertRedirect();

        $this->assertSame(
            'Minimarket Multipart',
            Configuracion::where('sucursal_id', $this->actual->id)->where('clave', 'nombre_negocio')->value('valor')
        );
    }

    public function test_guardar_impresora_multipart_como_la_ui(): void
    {
        Storage::fake('public');

        $this->comoAdmin()->post('/configuracion/impresora', [
            '_method' => 'PUT',
            'ticket_ancho' => '80',
            'ticket_encabezado' => 'Minimarket Multipart',
            'ticket_pie' => 'Gracias',
            'logo_file' => UploadedFile::fake()->image('logo.png'),
        ])->assertRedirect();

        $logo = Configuracion::where('sucursal_id', $this->actual->id)->where('clave', 'ticket_logo')->value('valor');
        $this->assertNotEmpty($logo);
        Storage::disk('public')->assertExists(ltrim((string) $logo, '/storage/'));
    }

    public function test_subir_media_pantalla_guarda_archivo(): void
    {
        Storage::fake('public');

        $this->comoAdmin()->put('/configuracion/general', [
            'moneda_simbolo' => 'Bs',
            'moneda_posicion' => 'antes',
            'moneda_decimales' => 2,
            'metodo_costeo' => 'ultimo_costo',
            'alerta_vencimiento_meses' => 1,
            'media_h_file' => UploadedFile::fake()->image('aviso.jpg'),
        ])->assertRedirect();

        $valor = Configuracion::where('sucursal_id', $this->actual->id)->where('clave', 'pantalla_cliente_media_h')->value('valor');
        $this->assertNotEmpty($valor);
        $this->assertTrue(Storage::disk('public')->exists(ltrim((string) $valor, '/storage/')));
    }

    public function test_crear_sucursal_copia_configuracion_y_catalogo(): void
    {
        $producto = Producto::create([
            'descripcion' => 'Prod Copia',
            'precio_costo' => 1,
            'precio_venta' => 2,
            'usa_inventario' => true,
            'activo' => true,
        ]);

        $this->comoAdmin()->post('/sucursales', [
            'nombre' => 'Sucursal Nueva',
            'direccion' => 'Calle 9',
            'telefono' => '555-9999',
        ])->assertRedirect(route('sucursales.index'));

        $nueva = Sucursal::where('nombre', 'Sucursal Nueva')->firstOrFail();
        $this->assertSame(
            'Minimarket Test',
            Configuracion::where('sucursal_id', $nueva->id)->where('clave', 'nombre_negocio')->value('valor')
        );
        $this->assertDatabaseHas('producto_sucursal', [
            'producto_id' => $producto->id,
            'sucursal_id' => $nueva->id,
            'stock' => 0,
        ]);
    }

    public function test_no_puede_desactivar_sucursal_actual_pero_si_otra(): void
    {
        $this->comoAdmin()->post("/sucursales/{$this->actual->id}/toggle")->assertRedirect();
        $this->assertTrue((bool) Sucursal::find($this->actual->id)->activa);

        $this->comoAdmin()->post("/sucursales/{$this->otra->id}/toggle")->assertRedirect();
        $this->assertFalse((bool) Sucursal::find($this->otra->id)->activa);
    }

    public function test_cambiar_sucursal_admin_si_cajero_fijo_no(): void
    {
        $this->comoAdmin()
            ->post('/sucursal-actual', ['sucursal_id' => $this->otra->id])
            ->assertRedirect()
            ->assertSessionHas('sucursal_id', $this->otra->id);

        $this->actingAs($this->cajeroFijo)
            ->withSession(['sucursal_id' => $this->actual->id])
            ->post('/sucursal-actual', ['sucursal_id' => $this->otra->id])
            ->assertForbidden();
    }
}
