<?php

namespace Tests\Feature;

use App\Support\CargaInicial;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ProduccionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Tests\TestCase;

class CargaInicialTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->limpiarBase();
    }

    private function limpiarBase(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach (['usuarios', 'configuraciones', 'sucursales', 'gastos_categorias', 'departamentos'] as $tabla) {
                DB::table($tabla)->delete();
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    /** @param array<string, mixed> $overrides */
    private function configurarProduccion(array $overrides = []): void
    {
        config(array_merge([
            'app.env' => 'production',
            'minimarket.carga_inicial' => 'produccion',
            'minimarket.negocio.nombre' => 'Minimarket de Prueba',
            'minimarket.negocio.nit' => '123456789',
            'minimarket.negocio.direccion' => 'Calle de Prueba 123',
            'minimarket.negocio.telefono' => '70000000',
            'minimarket.sucursal.nombre' => 'Sucursal Principal de Prueba',
            'minimarket.admin.nombre' => 'Admin de Prueba',
            'minimarket.admin.usuario' => 'adminprueba',
            'minimarket.admin.password' => 'ClaveSegura2026!',
            'minimarket.admin.pin' => '8642',
            'minimarket.admin.fondo_inicial_caja' => '0',
        ], $overrides));
    }

    public function test_produccion_en_base_vacia_crea_solo_lo_operativo(): void
    {
        $antes = [
            'productos' => DB::table('productos')->count(),
            'clientes' => DB::table('clientes')->count(),
            'ventas' => DB::table('ventas')->count(),
        ];
        $this->configurarProduccion();

        $this->seed(ProduccionSeeder::class);

        $this->assertSame(1, DB::table('sucursales')->count());
        $sucursal = DB::table('sucursales')->first();
        $this->assertSame('Sucursal Principal de Prueba', $sucursal->nombre);
        $this->assertSame('Calle de Prueba 123', $sucursal->direccion);

        $admin = DB::table('usuarios')->where('usuario', 'adminprueba')->first();
        $this->assertNotNull($admin);
        $this->assertSame('admin', $admin->rol);
        $this->assertNull($admin->sucursal_id);
        $this->assertTrue(Hash::check('ClaveSegura2026!', $admin->password_hash));

        $config = DB::table('configuraciones')->where('sucursal_id', $sucursal->id)->pluck('valor', 'clave');
        $this->assertCount(38, $config);
        $this->assertSame('Minimarket de Prueba', $config['nombre_negocio']);
        $this->assertSame('Minimarket de Prueba', $config['ticket_encabezado']);
        $this->assertSame('8642', $config['pin_administrativo']);
        $this->assertSame('0', $config['qr_simulado']);
        $this->assertSame('0', $config['qr_habilitado']);
        $this->assertSame('0', $config['habilitar_puntos']);
        $this->assertSame('0', $config['bascula_habilitada']);

        $this->assertSame(5, DB::table('gastos_categorias')->count());
        $this->assertSame(1, DB::table('departamentos')->where('nombre', 'General')->count());

        $this->assertSame($antes['productos'], DB::table('productos')->count());
        $this->assertSame($antes['clientes'], DB::table('clientes')->count());
        $this->assertSame($antes['ventas'], DB::table('ventas')->count());
    }

    public function test_produccion_avisa_valores_inseguros_sin_cambiarlos(): void
    {
        $this->configurarProduccion();

        $sucursalId = DB::table('sucursales')->insertGetId([
            'nombre' => 'Sucursal heredada',
            'direccion' => '',
            'telefono' => '',
            'activa' => 1,
        ]);
        DB::table('configuraciones')->insert([
            ['sucursal_id' => $sucursalId, 'clave' => 'qr_simulado', 'valor' => '1'],
            ['sucursal_id' => $sucursalId, 'clave' => 'pin_administrativo', 'valor' => '1234'],
        ]);

        $hashDemo = Hash::make('demo');
        DB::table('usuarios')->insert([
            'nombre' => 'Demo heredado',
            'usuario' => 'demo',
            'password_hash' => $hashDemo,
            'rol' => 'cajero',
            'sucursal_id' => $sucursalId,
            'permisos' => null,
            'activo' => 1,
        ]);

        $exit = Artisan::call('db:seed', ['--class' => ProduccionSeeder::class, '--force' => true]);
        $this->assertSame(0, $exit);

        $salida = Artisan::output();
        $this->assertStringContainsString('Valores inseguros encontrados (no se modificaron)', $salida, $salida);
        $this->assertStringContainsString('Sucursal heredada', $salida, $salida);
        $this->assertStringContainsString('qr_simulado', $salida, $salida);
        $this->assertStringContainsString('PIN administrativo obvio', $salida, $salida);
        $this->assertStringContainsString('Usuario "demo"', $salida, $salida);

        $this->assertSame('1', DB::table('configuraciones')->where('sucursal_id', $sucursalId)->where('clave', 'qr_simulado')->value('valor'));
        $this->assertSame('1234', DB::table('configuraciones')->where('sucursal_id', $sucursalId)->where('clave', 'pin_administrativo')->value('valor'));
        $this->assertSame($hashDemo, DB::table('usuarios')->where('usuario', 'demo')->value('password_hash'));
        $this->assertTrue(Hash::check('demo', (string) DB::table('usuarios')->where('usuario', 'demo')->value('password_hash')));
    }

    public function test_produccion_es_idempotente_y_no_sobrescribe(): void
    {
        $this->configurarProduccion();
        $this->seed(ProduccionSeeder::class);

        $sucursalId = (int) DB::table('sucursales')->value('id');
        DB::table('configuraciones')
            ->where('sucursal_id', $sucursalId)
            ->where('clave', 'nombre_negocio')
            ->update(['valor' => 'Valor cambiado a mano']);

        $this->seed(ProduccionSeeder::class);

        $this->assertSame(1, DB::table('sucursales')->count());
        $this->assertSame(1, DB::table('usuarios')->count());
        $this->assertSame('Valor cambiado a mano', DB::table('configuraciones')
            ->where('sucursal_id', $sucursalId)->where('clave', 'nombre_negocio')->value('valor'));
        $this->assertCount(38, DB::table('configuraciones')->where('sucursal_id', $sucursalId)->get());
    }

    public function test_produccion_sin_password_falla_sin_insertar(): void
    {
        $this->configurarProduccion(['minimarket.admin.password' => '']);

        $this->assertProduccionFalla('ADMIN_PASSWORD');
    }

    public function test_produccion_con_password_debil_falla_sin_insertar(): void
    {
        $this->configurarProduccion(['minimarket.admin.password' => 'corta']);

        $this->assertProduccionFalla('ADMIN_PASSWORD');
    }

    public function test_produccion_con_pin_obvio_falla_sin_insertar(): void
    {
        $this->configurarProduccion(['minimarket.admin.pin' => '1234']);

        $this->assertProduccionFalla('PIN_ADMINISTRATIVO');
    }

    private function assertProduccionFalla(string $mensaje): void
    {
        try {
            app(ProduccionSeeder::class)->run();
            $this->fail('La carga de producción debió fallar.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString($mensaje, $e->getMessage());
        }

        $this->assertSame(0, DB::table('sucursales')->count());
        $this->assertSame(0, DB::table('usuarios')->count());
        $this->assertSame(0, DB::table('configuraciones')->count());
        $this->assertSame(0, DB::table('gastos_categorias')->count());
        $this->assertSame(0, DB::table('departamentos')->count());
    }

    public function test_database_seeder_en_desarrollo_carga_lo_mismo_que_demo(): void
    {
        config([
            'app.env' => 'local',
            'minimarket.carga_inicial' => 'desarrollo',
        ]);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(2, DB::table('sucursales')->count());
        $this->assertSame(4, DB::table('usuarios')->count());
        $this->assertSame(9, DB::table('productos')->count());
        $this->assertSame(70, DB::table('configuraciones')->count());
        $this->assertSame(5, DB::table('departamentos')->count());
        $this->assertSame(3, DB::table('gastos_categorias')->count());
        $this->assertSame(2, DB::table('clientes')->count());
        $this->assertSame(2, DB::table('proveedores')->count());
    }

    public function test_app_env_production_no_permite_carga_de_desarrollo(): void
    {
        config([
            'app.env' => 'production',
            'minimarket.carga_inicial' => 'desarrollo',
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/datos de prueba/i');

        CargaInicial::modo();
    }
}
