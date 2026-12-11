<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('ventas', 'client_uuid')) {
            Schema::table('ventas', function (Blueprint $table) {
                $table->string('client_uuid', 64)->nullable()->unique()->after('folio');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ventas', 'client_uuid')) {
            Schema::table('ventas', function (Blueprint $table) {
                $table->dropUnique(['client_uuid']);
                $table->dropColumn('client_uuid');
            });
        }
    }
};
