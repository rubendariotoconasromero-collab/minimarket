<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('movimientos_kardex', function (Blueprint $table) {
            $table->unsignedBigInteger('stock_lote_id')->nullable()->after('producto_id');
            $table->foreign('stock_lote_id')->references('id')->on('stock_lotes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('movimientos_kardex', function (Blueprint $table) {
            $table->dropForeign(['stock_lote_id']);
            $table->dropColumn('stock_lote_id');
        });
    }
};
