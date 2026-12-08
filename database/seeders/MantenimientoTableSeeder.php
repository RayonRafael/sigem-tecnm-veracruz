<?php

namespace Database\Seeders;

use App\Enums\EstadoMantenimiento;
use Illuminate\Database\Seeder;

class MantenimientoTableSeeder extends Seeder
{
    /**
     * Auto generated seed file
     *
     * @return void
     */
    public function run()
    {

        // Candado: nunca sembrar datos de ejemplo en produccion ni sobrescribir datos existentes.
        // (Antes aqui se hacia un delete() de la tabla completa.)
        if (app()->isProduction() || \DB::table('mantenimiento')->exists()) {
            return;
        }

        \DB::table('mantenimiento')->insert([
            0 => [
                'id_mantenimiento' => 1,
                'id_inventario' => 2,
                'id_usuario_solicita' => 2,
                'nombre_tecnico' => 'Alumno Servicio Social',
                'num_control_tecnico' => '20240001',
                'tipo_servicio' => 'Servicio Social',
                'tipo_mantenimiento' => 'Correctivo',
                'descripcion_falla' => 'Daño físico en carcasa y revisión preventiva requerida',
                'descripcion_trabajo' => null,
                'fecha_solicitud' => '2026-08-14',
                'fecha_inicio' => null,
                'fecha_fin' => null,
                'estado' => EstadoMantenimiento::PendienteRevisionAdmin->value,
                'observaciones' => 'Equipo recibido con daño físico reportado durante su uso en laboratorio',
                'created_at' => '2026-08-14 17:21:40',
                'updated_at' => '2026-08-14 17:21:40',
            ],
        ]);

    }
}
