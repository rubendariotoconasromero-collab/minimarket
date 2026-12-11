<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_lotes', function (Blueprint $table) {
            $table->id();
            // unsignedInteger (no foreignId/BIGINT): las tablas importadas usan INT UNSIGNED.
            $table->unsignedInteger('producto_id');
            $table->unsignedInteger('sucursal_id');
            $table->foreign('producto_id')->references('id')->on('productos')->cascadeOnDelete();
            $table->foreign('sucursal_id')->references('id')->on('sucursales')->cascadeOnDelete();
            $table->date('fecha_vencimiento');
            $table->decimal('cantidad', 16, 3)->default(0);
            $table->timestamps();
            $table->unique(['producto_id', 'sucursal_id', 'fecha_vencimiento'], 'uq_lote_prod_suc_fecha');
            $table->index(['producto_id', 'sucursal_id', 'fecha_vencimiento'], 'idx_lotes_fefo');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_lotes');
    }
};
