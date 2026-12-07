<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Índices críticos aditivos (idempotentes, compatibles con TiDB Cloud y SQLite).
     *
     * @var array<string, array<string, string|array<int, string>>>
     */
    private array $indexes = [
        'activity_log' => [
            'activity_log_created_at_idx' => 'created_at',
            'activity_log_event_created_at_idx' => ['event', 'created_at'],
            'activity_log_causer_created_at_idx' => ['causer_id', 'created_at'],
        ],
        'inventario' => [
            'inventario_created_at_idx' => 'created_at',
            'inventario_deleted_created_at_idx' => ['deleted_at', 'created_at'],
            'inventario_aula_idx' => 'aula',
            'inventario_fecha_baja_idx' => 'fecha_baja',
        ],
        'solicitud' => [
            'solicitud_created_at_idx' => 'created_at',
            'solicitud_usuario_estado_idx' => ['id_usuario', 'estado'],
        ],
        'mantenimiento' => [
            'mantenimiento_created_at_idx' => 'created_at',
            'mantenimiento_usuario_estado_idx' => ['id_usuario_solicita', 'estado'],
        ],
        'users' => [
            'users_created_at_idx' => 'created_at',
        ],
        'historial_estados' => [
            'historial_estados_fecha_cambio_idx' => 'fecha_cambio',
        ],
        'proveedores' => [
            'proveedores_nombre_empresa_idx' => 'nombre_empresa',
        ],
        'material' => [
            'material_nombre_idx' => 'nombre',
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
                    Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName) {
                        $table->index($columns, $indexName);
                    });
                } catch (\Throwable) {
                    // Índice ya existente con otro nombre o restricción del motor; continuar sin interrumpir.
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
                    Schema::table($tableName, function (Blueprint $table) use ($indexName) {
                        $table->dropIndex($indexName);
                    });
                } catch (\Throwable) {
                    // Ignorar si ya fue eliminado.
                }
            }
        }
    }
};
