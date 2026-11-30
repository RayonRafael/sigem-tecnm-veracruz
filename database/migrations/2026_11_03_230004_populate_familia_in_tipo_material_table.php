<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('tipo_material') || !Schema::hasColumn('tipo_material', 'familia')) {
            return;
        }

        $familiasPorNombre = [
            'Muse' => 'Periféricos y pantallas',
            'Mouse' => 'Periféricos y pantallas',
            'Memoria(Ram)' => 'Componentes internos',
            'Memoria RAM' => 'Componentes internos',
            'Aire comprimido' => 'Consumibles y limpieza',
            'Disco duro' => 'Componentes internos',
            'SSD' => 'Componentes internos',
            'Tóner' => 'Consumibles y limpieza',
            'CPU' => 'Equipos completos',
            'Computadora' => 'Equipos completos',
            'Laptop' => 'Equipos completos',
            'Monitor' => 'Periféricos y pantallas',
            'Impresora' => 'Periféricos y pantallas',
            'Proyector' => 'Periféricos y pantallas',
            'Switch' => 'Redes y telecomunicaciones',
            'Antena(USB)' => 'Redes y telecomunicaciones',
            'Antena(WIFI)' => 'Redes y telecomunicaciones',
            'Antena(RED)' => 'Redes y telecomunicaciones',
            'Espuma limpiadores' => 'Consumibles y limpieza',
            'Alcohol isopropílico' => 'Consumibles y limpieza',
            'Adaptador de disco duro' => 'Componentes internos',
            'Adaptador de SSD' => 'Componentes internos',
            'Teclado' => 'Periféricos y pantallas',
            'Toalla' => 'Consumibles y limpieza',
            'Fuente de poder' => 'Componentes internos',
            'Cable(UTP)' => 'Redes y telecomunicaciones',
            'Cable(K6)' => 'Redes y telecomunicaciones',
            'Cable de video(HDMI)' => 'Cableado y conectividad',
            'Batería(UPS)' => 'Consumibles y limpieza',
            'Limpiador de circuitos' => 'Consumibles y limpieza',
            'Cable de impresora' => 'Cableado y conectividad',
            'Cable de corriente' => 'Cableado y conectividad',
            'Disipadores' => 'Componentes internos',
            'Bocinas' => 'Periféricos y pantallas',
            'Abrazadores' => 'Accesorios y almacenamiento',
            'Desarmador para laptop' => 'Herramientas y mobiliario',
            'Desarmador de cruz' => 'Herramientas y mobiliario',
            'Pinzas de corte' => 'Herramientas y mobiliario',
            'Pinzas de punta' => 'Herramientas y mobiliario',
            'Brocha antiestática' => 'Herramientas y mobiliario',
            'Ponchadores' => 'Herramientas y mobiliario',
            'Cinchos' => 'Accesorios y almacenamiento',
            'Cargador de laptop' => 'Cableado y conectividad',
            'Limpiador para pantallas' => 'Consumibles y limpieza',
            'Extensores USB' => 'Cableado y conectividad',
            'Elector de DVD externo' => 'Periféricos y pantallas',
            'Lector de DVD externo' => 'Periféricos y pantallas',
            'POE' => 'Redes y telecomunicaciones',
        ];

        foreach ($familiasPorNombre as $nombre => $familia) {
            DB::table('tipo_material')
                ->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre, 'UTF-8')])
                ->update(['familia' => $familia]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('tipo_material') && Schema::hasColumn('tipo_material', 'familia')) {
            DB::table('tipo_material')->update(['familia' => null]);
        }
    }
};
