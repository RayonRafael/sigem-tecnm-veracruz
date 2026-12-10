<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('unidad_medida') && ! Schema::hasColumn('unidad_medida', 'abreviatura')) {
            Schema::table('unidad_medida', function (Blueprint $table): void {
                $table->string('abreviatura', 10)->nullable()->after('nombre');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('unidad_medida') && Schema::hasColumn('unidad_medida', 'abreviatura')) {
            Schema::table('unidad_medida', function (Blueprint $table): void {
                $table->dropColumn('abreviatura');
            });
        }
    }
};
