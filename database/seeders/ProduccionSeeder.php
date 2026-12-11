<?php

namespace Database\Seeders;

use App\Domain\Configuracion\ConfiguracionInicial;
use App\Support\CargaInicial;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class ProduccionSeeder extends Seeder
{
    public function run(): void
    {
        // Valida todo antes de abrir la transacción: si falla, no inserta nada.
        $datos = CargaInicial::datosProduccion();

        $resumen = DB::transaction(function () use ($datos): array {
            $sucursal = DB::table('sucursales')->where('activa', 1)->orderBy('id')->first();
            $sucursalCreada = false;

            if (! $sucursal) {
                if (DB::table('sucursales')->exists()) {
                    throw new RuntimeException('Ya existen sucursales pero ninguna está activa. Active una antes de ejecutar la carga inicial.');
                }
                $id = DB::table('sucursales')->insertGetId([
                    'nombre' => $datos['sucursal_nombre'],
                    'direccion' => $datos['direccion'],
                    'telefono' => $datos['telefono'],
                    'activa' => 1,
                ]);
                $sucursal = DB::table('sucursales')->where('id', $id)->first();
                $sucursalCreada = true;
            }

            $admin = DB::table('usuarios')->where('usuario', $datos['admin_usuario'])->first();
            $adminCreado = false;
            if (! $admin) {
                DB::table('usuarios')->insert([
                    'nombre' => $datos['admin_nombre'],
                    'usuario' => $datos['admin_usuario'],
                    'password_hash' => Hash::make($datos['admin_password']),
                    'rol' => 'admin',
                    'sucursal_id' => null,
                    'permisos' => null,
                    'activo' => 1,
                ]);
                $adminCreado = true;
            }

            $valores = ConfiguracionInicial::valores('produccion', $datos);
            $filas = [];
            foreach ($valores as $clave => $valor) {
                $filas[] = ['sucursal_id' => $sucursal->id, 'clave' => $clave, 'valor' => $valor];
            }
            $configuracionesInsertadas = DB::table('configuraciones')->insertOrIgnore($filas);

            $categoriasInsertadas = 0;
            foreach (['General', 'Transporte', 'Servicios básicos', 'Alquiler', 'Sueldos'] as $categoria) {
                if (! DB::table('gastos_categorias')->where('nombre', $categoria)->exists()) {
                    DB::table('gastos_categorias')->insert(['nombre' => $categoria]);
                    $categoriasInsertadas++;
                }
            }

            $departamentoInsertado = false;
            if (! DB::table('departamentos')->where('nombre', 'General')->exists()) {
                DB::table('departamentos')->insert(['nombre' => 'General']);
                $departamentoInsertado = true;
            }

            return [
                'sucursal' => $sucursal,
                'sucursal_creada' => $sucursalCreada,
                'admin_creado' => $adminCreado,
                'configuraciones' => $configuracionesInsertadas,
                'categorias' => $categoriasInsertadas,
                'departamento' => $departamentoInsertado,
            ];
        });

        if (isset($this->command)) {
            $this->command->info('Sucursal: ' . $resumen['sucursal']->nombre . ($resumen['sucursal_creada'] ? ' (creada)' : ' (reutilizada)'));
            $this->command->info('Admin: ' . $datos['admin_usuario'] . ($resumen['admin_creado'] ? ' (creado)' : ' (ya existía, sin cambios)'));
            $this->command->info('Configuración agregada: ' . $resumen['configuraciones'] . ' clave(s).');
            $this->command->info('Categorías agregadas: ' . $resumen['categorias'] . ' · Departamento General: ' . ($resumen['departamento'] ? 'creado' : 'ya existía'));
            $this->command->warn('Borra ADMIN_PASSWORD y PIN_ADMINISTRATIVO del .env después de la instalación.');
            $this->command->warn('Carga tus productos desde Productos → Importar.');
            $this->advertirValoresInseguros();
        }
    }

    /**
     * Solo lectura: avisa valores heredados o de demo sin modificarlos.
     */
    private function advertirValoresInseguros(): void
    {
        $avisos = [];
        $sucursales = DB::table('sucursales')->orderBy('id')->get(['id', 'nombre']);

        foreach ($sucursales as $sucursal) {
            $config = DB::table('configuraciones')
                ->where('sucursal_id', $sucursal->id)
                ->whereIn('clave', ['qr_simulado', 'pin_administrativo'])
                ->pluck('valor', 'clave');

            if ((string) ($config['qr_simulado'] ?? '') === '1') {
                $avisos[] = "Sucursal \"{$sucursal->nombre}\": qr_simulado = 1.";
            }

            $pin = trim((string) ($config['pin_administrativo'] ?? ''));
            if ($pin === '') {
                $avisos[] = "Sucursal \"{$sucursal->nombre}\": PIN administrativo vacío.";
            } elseif (in_array($pin, ['0000', '1234', '1111', '123456'], true)) {
                $avisos[] = "Sucursal \"{$sucursal->nombre}\": PIN administrativo obvio.";
            }
        }

        foreach (DB::table('usuarios')->where('activo', 1)->get(['usuario', 'password_hash']) as $usuario) {
            try {
                if (Hash::check((string) $usuario->usuario, (string) $usuario->password_hash)) {
                    $avisos[] = "Usuario \"{$usuario->usuario}\": contraseña igual al nombre de usuario.";
                }
            } catch (\Throwable) {
                // Un hash inválido no debe impedir la carga ni el aviso del resto.
            }
        }

        if ($avisos !== []) {
            $this->command->warn(
                "Valores inseguros encontrados (no se modificaron):\n- " . implode("\n- ", $avisos) .
                "\nCámbialos en Configuración."
            );
        }
    }
}
