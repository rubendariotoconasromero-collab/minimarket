<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DesarrolloSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DemoSeeder::class);
    }
}
