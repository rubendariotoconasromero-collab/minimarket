<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Esquema v1 congelado (Fase 0): se importa tal cual desde
     * database/schema/v1.sql (copia de /schema.sql del sistema vanilla).
     * Las tablas nuevas (stock_lotes, etc.) van en migraciones posteriores.
     */
    public function up(): void
    {
        $sql = file_get_contents(database_path('schema/v1.sql'));
        DB::unprepared($sql);
    }

    public function down(): void
    {
        $tablas = [
            'movimientos_kardex', 'ajuste_items', 'ajustes', 'bajas', 'traslado_items', 'traslados',
            'compra_items', 'compras', 'orden_items', 'ordenes_compra', 'gastos', 'qr_pagos',
            'creditos_abonos', 'cotizacion_items', 'cotizaciones', 'devoluciones', 'venta_items',
            'ventas', 'caja_turnos', 'clientes', 'promociones', 'producto_componentes',
            'producto_precios_extra', 'producto_sucursal', 'productos', 'proveedores',
            'departamentos', 'configuraciones', 'usuarios', 'sucursales', 'pantalla_sesiones',
            'gastos_categorias',
        ];

        Schema::disableForeignKeyConstraints();
        foreach ($tablas as $tabla) {
            Schema::dropIfExists($tabla);
        }
        Schema::enableForeignKeyConstraints();
    }
};
