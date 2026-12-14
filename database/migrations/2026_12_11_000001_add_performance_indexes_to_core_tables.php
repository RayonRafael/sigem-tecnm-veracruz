<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Índices aditivos de rendimiento para tablas core (PK-11).
     * Idempotentes y compatibles con MySQL 8/9, TiDB Cloud y SQLite.
     *
     * @var array<string, array<string, string|array<int, string>>>
     */
    private array $indexes = [
        'inventario' => [
            // Prefijo no-FK para no desplazar el índice implícito de inventario_id_producto_foreign en MySQL 9+
            'inv_producto_estado_reg_del_idx' => ['estado', 'estado_registro', 'id_producto', 'deleted_at'],
            'inv_ip_address_idx' => 'ip_address',
            'inv_mac_address_idx' => 'mac_address',
            'inv_del_prop_estado_idx' => ['deleted_at', 'tipo_propiedad', 'estado'],
        ],
        'solicitud' => [
            'sol_fecha_autorizacion_idx' => 'fecha_autorizacion',
            'sol_tipo_estado_idx' => ['tipo_movimiento', 'estado'],
        ],
        'detalle_solicitud' => [
            // Prefijo no-FK obligatorio en MySQL 9.7+: poner id_producto/id_solicitud/id_inventario al inicio
            // desplaza el índice implícito de la FK y desactiva silenciosamente su enforcement en MySQL 9.7.1.
            // (id_producto ya cuenta con índice propio detalle_solicitud_id_producto_foreign para stockDerivadoSql.)
            'det_sol_producto_solicitud_inv_idx' => ['created_at', 'id_producto', 'id_solicitud', 'id_inventario'],
        ],
        'mantenimiento' => [
            'mant_inventario_estado_idx' => ['estado', 'id_inventario'],
        ],
        'receptor' => [
            'receptor_email_idx' => 'email',
            'receptor_num_control_idx' => 'num_control',
        ],
        'activity_log' => [
            'activity_subject_event_idx' => ['subject_type', 'subject_id', 'event'],
        ],
    ];

    public function up(): void
    {
        foreach ($this->indexes as $tableName => $tableIndexes) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            foreach ($tableIndexes as $indexName => $columns) {
                $cols = (array) $columns;
                $allColumnsExist = true;
                foreach ($cols as $col) {
                    if (! Schema::hasColumn($tableName, $col)) {
                        $allColumnsExist = false;
                        break;
                    }
                }

                if (! $allColumnsExist || Schema::hasIndex($tableName, $indexName)) {
                    continue;
                }

                try {
                    Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName): void {
                        $table->index($columns, $indexName);
                    });
                } catch (\Throwable) {
                    // Índice equivalente ya existente o restricción del motor; continuar sin bloquear deploy.
                }
            }
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->indexes, true) as $tableName => $tableIndexes) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            foreach (array_keys($tableIndexes) as $indexName) {
                if (! Schema::hasIndex($tableName, $indexName)) {
                    continue;
                }

                try {
                    Schema::table($tableName, function (Blueprint $table) use ($indexName): void {
                        $table->dropIndex($indexName);
                    });
                } catch (\Throwable) {
                    // Ignorar si ya fue eliminado.
                }
            }
        }
    }
};
