<?php

namespace Database\Seeders;

use App\Support\CargaInicial;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $modo = CargaInicial::modo();
        $base = DB::getDatabaseName();

        if (isset($this->command)) {
            $this->command->info("Carga inicial: {$modo}");
            $this->command->info("Base de datos: {$base}");
        }

        $this->call($modo === 'desarrollo' ? DesarrolloSeeder::class : ProduccionSeeder::class);
    }
}
