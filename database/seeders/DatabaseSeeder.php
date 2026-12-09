<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

/**
 * ANFECA sobre las 38 tablas del modelo vigente: los catálogos son INSTITUCIONALES; «anfeca:catalogos» solo los VERIFICA (solo lectura). Este seeder no escribe nada.
 * No se crean usuarios de prueba ni estructuras.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Artisan::call('anfeca:catalogos', [], $this->command?->getOutput());
    }
}
