<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tipo_receptor')) {
            Schema::create('tipo_receptor', function (Blueprint $table) {
                $table->id('id_tipo_receptor');
                $table->string('nombre', 100);
                $table->boolean('activo')->default(true);
                $table->softDeletes();
                $table->timestamps();
                $table->index('nombre', 'tipo_receptor_nombre_idx');
            });
        }

        // Ampliar receptor.tipo de ENUM a VARCHAR(100) NULL (lossless en MySQL/TiDB y SQLite)
        if (Schema::hasTable('receptor') && Schema::hasColumn('receptor', 'tipo')) {
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                DB::statement('ALTER TABLE `receptor` MODIFY COLUMN `tipo` VARCHAR(100) NULL');
            } else {
                Schema::table('receptor', function (Blueprint $table) {
                    $table->string('tipo', 100)->nullable()->change();
                });
            }
        }

        if (Schema::hasTable('receptor') && ! Schema::hasColumn('receptor', 'id_tipo_receptor')) {
            Schema::table('receptor', function (Blueprint $table) {
                $table->foreignId('id_tipo_receptor')
                    ->nullable()
                    ->after('tipo')
                    ->constrained('tipo_receptor', 'id_tipo_receptor')
                    ->onDelete('restrict')
                    ->onUpdate('cascade');
            });
        }

        // Seed idempotente de tipos base + cualquier tipo ya existente en receptor
        $defaults = ['Docente', 'Administrativo', 'Auxiliar', 'Alumno', 'Externo', 'Coordinador'];
        $existentesEnReceptor = Schema::hasTable('receptor')
            ? DB::table('receptor')
                ->whereNotNull('tipo')
                ->where('tipo', '!=', '')
                ->distinct()
                ->pluck('tipo')
                ->map(fn ($v) => trim((string) $v))
                ->filter()
                ->values()
                ->all()
            : [];

        $todosLosTipos = array_values(array_unique(array_merge($defaults, $existentesEnReceptor)));
        $ahora = now();

        foreach ($todosLosTipos as $nombre) {
            $yaExiste = DB::table('tipo_receptor')
                ->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre, 'UTF-8')])
                ->exists();

            if (! $yaExiste) {
                DB::table('tipo_receptor')->insert([
                    'nombre' => $nombre,
                    'activo' => true,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ]);
            }
        }

        // Backfill portable (MySQL/TiDB/SQLite) incluyendo registros soft-deleted
        if (Schema::hasTable('receptor') && Schema::hasColumn('receptor', 'id_tipo_receptor')) {
            $catalogo = DB::table('tipo_receptor')->select('id_tipo_receptor', 'nombre')->get();
            foreach ($catalogo as $tr) {
                DB::table('receptor')
                    ->whereNull('id_tipo_receptor')
                    ->where('tipo', $tr->nombre)
                    ->update(['id_tipo_receptor' => $tr->id_tipo_receptor]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('receptor') && Schema::hasColumn('receptor', 'id_tipo_receptor')) {
            Schema::table('receptor', function (Blueprint $table) {
                $table->dropForeign(['id_tipo_receptor']);
                $table->dropColumn('id_tipo_receptor');
            });
        }

        Schema::dropIfExists('tipo_receptor');
        // No se revierte receptor.tipo a ENUM para evitar truncamiento de datos personalizados.
    }
};
