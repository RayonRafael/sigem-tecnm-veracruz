<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * PER-10: Elimina el índice secundario redundante `inventario_id_usuario_baja_idx`
     * en MySQL/MariaDB/TiDB donde la FK ya genera automáticamente un índice sobre la columna.
     * En SQLite se omite porque SQLite no crea índices implícitos en FKs.
     */
    public function up(): void
    {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return;
        }

        $exists = DB::selectOne(
            "SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'inventario' AND index_name = 'inventario_id_usuario_baja_idx' LIMIT 1"
        );

        if ($exists) {
            Schema::table('inventario', function (Blueprint $table) {
                $table->dropIndex('inventario_id_usuario_baja_idx');
            });
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return;
        }

        $exists = DB::selectOne(
            "SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'inventario' AND index_name = 'inventario_id_usuario_baja_idx' LIMIT 1"
        );

        if (! $exists) {
            Schema::table('inventario', function (Blueprint $table) {
                $table->index('id_usuario_baja', 'inventario_id_usuario_baja_idx');
            });
        }
    }
};
