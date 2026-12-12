<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pesajes', function (Blueprint $table) {
            $table->increments('id');
            $table->uuid('client_uuid')->unique();
            // Se completa con el ID autoincremental en la misma transacción.
            $table->string('codigo', 16)->nullable()->unique();
            $table->unsignedInteger('sucursal_id');
            $table->unsignedInteger('producto_id');
            $table->string('descripcion');
            $table->unsignedInteger('operador_id');
            $table->string('operador', 120);
            $table->dateTime('fecha');
            $table->unsignedInteger('gramos');
            $table->decimal('precio_kg', 14, 2);
            $table->decimal('importe', 14, 2);
            $table->enum('estado', ['pendiente', 'cobrado', 'anulado'])->default('pendiente');
            $table->unsignedInteger('venta_item_id')->nullable()->unique();
            $table->foreign('sucursal_id')->references('id')->on('sucursales');
            $table->foreign('producto_id')->references('id')->on('productos');
            $table->foreign('operador_id')->references('id')->on('usuarios');
            $table->foreign('venta_item_id')->references('id')->on('venta_items');
            $table->index(['sucursal_id', 'operador_id', 'id']);
            $table->index(['sucursal_id', 'estado', 'id']);
        });

        Schema::create('pesaje_eventos', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('pesaje_id');
            $table->unsignedInteger('usuario_id');
            $table->dateTime('fecha');
            $table->enum('tipo', ['emision', 'intento_impresion', 'reimpresion', 'anulacion']);
            $table->string('motivo');
            $table->foreign('pesaje_id')->references('id')->on('pesajes')->cascadeOnDelete();
            $table->foreign('usuario_id')->references('id')->on('usuarios');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pesaje_eventos');
        Schema::dropIfExists('pesajes');
    }
};
