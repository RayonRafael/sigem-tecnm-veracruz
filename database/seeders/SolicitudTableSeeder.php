<?php

namespace Database\Seeders;

use App\Enums\EstadoSolicitud;
use Illuminate\Database\Seeder;

class SolicitudTableSeeder extends Seeder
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
        if (app()->isProduction() || \DB::table('solicitud')->exists()) {
            return;
        }

        \DB::table('solicitud')->insert([
            0 => [
                'id_solicitud' => 1,
                'fecha_solicitud' => '2026-08-10',
                'observaciones' => 'Mantenimiento preventivo e incremento de memoria en laboratorio de cómputo.',
                'fecha_autorizacion' => '2026-08-10',
                'autorizado_por' => 1,
                'estado' => EstadoSolicitud::Autorizado->value,
                'fecha_devolucion_estimada' => '2026-08-10',
                'fecha_devolucion_real' => '2026-08-10',
                'id_usuario' => 2,
                'id_receptor' => 1,
                'tipo_movimiento' => 'Asignacion Temporal',
                'created_at' => '2026-08-10 18:28:18',
                'updated_at' => '2026-08-10 18:34:44',
            ],
            1 => [
                'id_solicitud' => 2,
                'fecha_solicitud' => '2026-08-10',
                'observaciones' => 'Mantenimiento preventivo de gabinetes y periféricos en el centro de cómputo.',
                'fecha_autorizacion' => '2026-08-10',
                'autorizado_por' => 1,
                'estado' => EstadoSolicitud::Autorizado->value,
                'fecha_devolucion_estimada' => '2026-08-10',
                'fecha_devolucion_real' => '2026-08-10',
                'id_usuario' => 2,
                'id_receptor' => 1,
                'tipo_movimiento' => 'Asignacion Temporal',
                'created_at' => '2026-08-10 18:41:50',
                'updated_at' => '2026-08-10 18:43:07',
            ],
        ]);

    }
}
