<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        // --- Sucursales y usuarios (solo si están vacíos) ---
        if (DB::table('sucursales')->count() === 0) {
            DB::table('sucursales')->insert([
                ['nombre' => 'Sucursal Centro', 'direccion' => 'Av. Principal #123', 'telefono' => '555-1234', 'activa' => 1],
                ['nombre' => 'Sucursal Norte', 'direccion' => 'Calle Comercio #456', 'telefono' => '555-5678', 'activa' => 1],
            ]);
        }
        $sucIds = DB::table('sucursales')->orderBy('id')->pluck('id')->all();

        if (DB::table('usuarios')->count() === 0) {
            $permCajero = json_encode(['ventas', 'pos', 'cotizaciones', 'creditos', 'clientes', 'facturas', 'cierre_caja', 'gastos']);
            DB::table('usuarios')->insert([
                ['nombre' => 'Administrador', 'usuario' => 'admin', 'password_hash' => Hash::make('admin'), 'rol' => 'admin', 'sucursal_id' => null, 'permisos' => null, 'activo' => 1],
                ['nombre' => 'demo', 'usuario' => 'demo', 'password_hash' => Hash::make('demo'), 'rol' => 'admin', 'sucursal_id' => $sucIds[0], 'permisos' => null, 'activo' => 1],
                ['nombre' => 'elias', 'usuario' => 'elias', 'password_hash' => Hash::make('elias'), 'rol' => 'cajero', 'sucursal_id' => $sucIds[0], 'permisos' => $permCajero, 'activo' => 1],
                ['nombre' => 'roger', 'usuario' => 'roger', 'password_hash' => Hash::make('roger'), 'rol' => 'cajero', 'sucursal_id' => $sucIds[1], 'permisos' => $permCajero, 'activo' => 1],
            ]);
        }
        $adminId = DB::table('usuarios')->where('usuario', 'admin')->value('id');

        // --- Configuración por sucursal ---
        if (DB::table('configuraciones')->count() === 0) {
            $configBase = [
                'nombre_negocio' => 'Minimarket', 'moneda_simbolo' => 'Bs', 'moneda_posicion' => 'antes',
                'moneda_decimales' => '2', 'habilitar_vencimientos' => '1', 'habilitar_proveedores' => '1',
                'metodo_costeo' => 'ultimo_costo', 'alerta_vencimiento_meses' => '1',
                'permitir_venta_sin_stock' => '0', 'visor_imagen_habilitado' => '1',
                'mostrar_todo_el_catalogo' => '1', 'sincronizar_productos_nuevas_sucursales' => '1',
                'pin_administrativo' => '1234', 'ticket_ancho' => '80', 'ticket_encabezado' => 'Minimarket',
                'ticket_pie' => '¡Gracias por su compra!', 'mostrar_logo_ticket' => '1',
                'imprimir_cierre_auto' => '0', 'iva_porcentaje' => '13', 'fondo_inicial_caja' => '250',
                'qr_habilitado' => '1', 'qr_tipo_preferido' => 'dinamico', 'qr_voz_alerta' => '1',
                'qr_bip_alerta' => '1', 'qr_simulado' => '1', 'qr_moneda' => 'BOB',
                'habilitar_puntos' => '1', 'puntos_por_monto' => '100', 'puntos_otorgados' => '1',
                'valor_punto' => '1', 'tipo_descuento_punto' => 'monto',
                'bascula_habilitada' => '1', 'bascula_puerto' => 'usb',
                'bascula_etiquetas_prefijo' => '20', 'bascula_etiquetas_tipo' => 'precio',
            ];
            $rows = [];
            foreach ($sucIds as $sid) {
                foreach ($configBase as $clave => $valor) {
                    $rows[] = ['sucursal_id' => $sid, 'clave' => $clave, 'valor' => $valor];
                }
            }
            DB::table('configuraciones')->insert($rows);
        }

        // --- Clientes demo ---
        if (DB::table('clientes')->count() === 0) {
            DB::table('clientes')->insert([
                ['nombre' => 'Maria Lopez', 'rfc' => '1234567', 'email' => '', 'direccion' => '', 'telefono' => '70011111', 'limite_credito' => 500, 'saldo_actual' => 0, 'puntos' => 12, 'activo' => 1],
                ['nombre' => 'andres', 'rfc' => '', 'email' => '', 'direccion' => '', 'telefono' => '', 'limite_credito' => 100, 'saldo_actual' => 12, 'puntos' => 0, 'activo' => 1],
            ]);
        }

        // --- Catálogo demo ---
        if (DB::table('productos')->count() > 0) {
            return;
        }

        DB::table('departamentos')->insert([
            ['nombre' => 'Abarrotes'], ['nombre' => 'Bebidas'], ['nombre' => 'Limpieza'],
            ['nombre' => 'Perecederos'], ['nombre' => 'Cuidado Personal'],
        ]);
        $deptos = DB::table('departamentos')->pluck('id', 'nombre')->toArray();

        DB::table('proveedores')->insert([
            ['nombre' => 'Proveedor General', 'telefono' => '77700011', 'rfc' => '1020304050', 'email' => 'ventas@provegeneral.com.bo', 'direccion' => 'Zona Industrial', 'disponible_global' => 1, 'activo' => 1],
            ['nombre' => 'Distribuidora Sur', 'telefono' => '77700022', 'rfc' => '1020304060', 'email' => 'pedidos@distsur.com.bo', 'direccion' => 'Av. Sur #77', 'disponible_global' => 1, 'activo' => 1],
        ]);
        $provIds = DB::table('proveedores')->orderBy('id')->pluck('id')->all();

        DB::table('gastos_categorias')->insert([['nombre' => 'General'], ['nombre' => 'Transporte'], ['nombre' => 'Servicios']]);

        // [codigo, descripcion, depto, costo, venta, mayoreo, tipo, usa_venc, stock, min, max, venc_dias]
        $prods = [
            ['775000000001', 'Arroz 1 kg', 'Abarrotes', 5.50, 7.50, 6.80, 'unidad', 0, 120, 10, 500, null],
            ['775000000002', 'Aceite 900 ml', 'Abarrotes', 8.00, 11.00, 10.00, 'unidad', 0, 4, 12, 200, null],
            ['775000000003', 'Gaseosa 2 L', 'Bebidas', 6.00, 9.00, 8.00, 'unidad', 0, 60, 10, 300, null],
            ['775000000004', 'Leche 1 L', 'Perecederos', 4.20, 6.50, 5.80, 'unidad', 1, 30, 8, 120, 10],
            ['775000000008', 'Sardina en lata', 'Abarrotes', 6.50, 9.50, 8.50, 'unidad', 1, 5, 6, 100, -3],
            ['775000000011', 'Pollo entero 1 kg', 'Perecederos', 14.00, 21.00, 19.00, 'granel', 1, 14.5, 3, 50, 8],
            ['775000000016', 'Fideo 500 g', 'Abarrotes', 4.00, 6.00, 5.40, 'unidad', 0, 90, 15, 400, null],
            ['775000000006', 'Detergente 1 kg', 'Limpieza', 12.00, 18.00, 16.50, 'unidad', 0, 40, 5, 150, null],
        ];

        $idsPorCodigo = [];
        foreach ($prods as $i => $p) {
            $pid = DB::table('productos')->insertGetId([
                'codigo_barras' => $p[0], 'descripcion' => $p[1],
                'departamento_id' => $deptos[$p[2]], 'proveedor_id' => $provIds[$i % 2],
                'precio_costo' => $p[3], 'precio_venta' => $p[4], 'precio_mayoreo' => $p[5],
                'tipo_venta' => $p[6], 'usa_inventario' => 1, 'usa_vencimiento' => $p[7], 'activo' => 1,
            ]);
            $idsPorCodigo[$p[0]] = $pid;

            foreach ($sucIds as $idx => $sid) {
                $stock = $idx === 0 ? (float) $p[8] : round((float) $p[8] * 0.4, 3);
                $venc = $p[11] === null ? null : date('Y-m-d', strtotime($p[11] . ' days'));
                DB::table('producto_sucursal')->insert([
                    'producto_id' => $pid, 'sucursal_id' => $sid,
                    'stock' => $stock, 'minimo' => $p[9], 'maximo' => $p[10], 'fecha_vencimiento' => $venc,
                ]);

                $loteId = null;
                if ($p[7] && $venc) {
                    $loteId = DB::table('stock_lotes')->insertGetId([
                        'producto_id' => $pid, 'sucursal_id' => $sid,
                        'fecha_vencimiento' => $venc, 'cantidad' => $stock,
                    ]);
                }

                DB::table('movimientos_kardex')->insert([
                    'producto_id' => $pid, 'sucursal_id' => $sid, 'stock_lote_id' => $loteId,
                    'tipo' => 'inicial', 'cantidad' => $stock, 'stock_anterior' => 0, 'stock_nuevo' => $stock,
                    'motivo' => 'Stock inicial de instalación', 'referencia' => 'SEED', 'usuario_id' => $adminId,
                    'fecha_vencimiento' => $venc,
                ]);
            }
        }

        // Paquete demo: Canasta Básica = arroz + aceite + fideo
        $paqueteId = DB::table('productos')->insertGetId([
            'descripcion' => 'Canasta Básica Familiar', 'departamento_id' => $deptos['Abarrotes'],
            'proveedor_id' => $provIds[0], 'precio_costo' => 17.50, 'precio_venta' => 24.00,
            'precio_mayoreo' => 22.00, 'tipo_venta' => 'paquete', 'usa_inventario' => 1,
            'usa_vencimiento' => 0, 'activo' => 1,
        ]);
        foreach (['775000000001', '775000000002', '775000000016'] as $codigo) {
            DB::table('producto_componentes')->insert([
                'paquete_id' => $paqueteId, 'componente_id' => $idsPorCodigo[$codigo], 'cantidad' => 1,
            ]);
        }
        foreach ($sucIds as $sid) {
            DB::table('producto_sucursal')->insert(['producto_id' => $paqueteId, 'sucursal_id' => $sid, 'stock' => 0]);
        }
    }
}
