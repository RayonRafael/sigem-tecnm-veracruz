<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('inventario') || ! Schema::hasColumn('inventario', 'fecha_baja')) {
            return;
        }

        // En SQLite DATE y DATETIME son afines/flexibles y no soporta MODIFY COLUMN.
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE inventario MODIFY COLUMN fecha_baja DATETIME NULL');
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('inventario') || ! Schema::hasColumn('inventario', 'fecha_baja')) {
            return;
        }

        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE inventario MODIFY COLUMN fecha_baja DATE NULL');
        }
    }
};
