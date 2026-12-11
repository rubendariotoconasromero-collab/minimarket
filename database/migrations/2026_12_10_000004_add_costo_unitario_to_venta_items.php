<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('venta_items', 'costo_unitario')) {
            Schema::table('venta_items', function (Blueprint $table) {
                $table->decimal('costo_unitario', 14, 2)->default(0)->after('precio_unitario');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('venta_items', 'costo_unitario')) {
            Schema::table('venta_items', function (Blueprint $table) {
                $table->dropColumn('costo_unitario');
            });
        }
    }
};
