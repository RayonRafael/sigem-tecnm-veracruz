<?php

use App\Enums\EstadoInventario;
use App\Enums\EstadoMantenimiento;
use App\Enums\EstadoSolicitud;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ROLLBACK_KEY = 'sigem_norm_estados_rollback_v1';

    /**
     * Normaliza sinónimos históricos de estados a sus valores canónicos en lotes de 200.
     * - No altera columnas ENUM (migración puramente aditiva/de datos).
     * - Verifica valores permitidos en columnas ENUM de MySQL/MariaDB antes de actualizar.
     * - Registra los IDs modificados en `app_settings` para un `down()` reversible y sin pérdida.
     */
    public function up(): void
    {
        $changelog = [];

        $changelog = array_merge(
            $changelog,
            $this->normalizarTablaColumna('inventario', 'id_inventario', 'estado', EstadoInventario::SYNONYM_MAP),
            $this->normalizarTablaColumna('inventario', 'id_inventario', 'estado_previo_baja', EstadoInventario::SYNONYM_MAP),
            $this->normalizarTablaColumna('inventario', 'id_inventario', 'estado_previo_cambio', EstadoInventario::SYNONYM_MAP),
            $this->normalizarTablaColumna('mantenimiento', 'id_mantenimiento', 'estado', EstadoMantenimiento::SYNONYM_MAP),
            $this->normalizarTablaColumna('solicitud', 'id_solicitud', 'estado', EstadoSolicitud::SYNONYM_MAP),
            $this->normalizarTablaColumna('historial_estados', 'id_historial', 'estado_anterior', EstadoInventario::SYNONYM_MAP),
            $this->normalizarTablaColumna('historial_estados', 'id_historial', 'estado_nuevo', EstadoInventario::SYNONYM_MAP),
        );

        if ($changelog !== [] && Schema::hasTable('app_settings')) {
            DB::table('app_settings')->updateOrInsert(
                ['key' => self::ROLLBACK_KEY],
                [
                    'value' => json_encode($changelog, JSON_UNESCAPED_UNICODE),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }

    /**
     * Revierte únicamente las filas modificadas por `up()` a su valor histórico original.
     */
    public function down(): void
    {
        if (! Schema::hasTable('app_settings')) {
            return;
        }

        $raw = DB::table('app_settings')->where('key', self::ROLLBACK_KEY)->value('value');
        if (! $raw) {
            return;
        }

        $entries = json_decode((string) $raw, true);
        if (! is_array($entries)) {
            return;
        }

        foreach (array_chunk($entries, 200) as $batch) {
            DB::transaction(function () use ($batch): void {
                foreach ($batch as $entry) {
                    $table = $entry['t'] ?? null;
                    $pk = $entry['pk'] ?? null;
                    $id = $entry['id'] ?? null;
                    $col = $entry['col'] ?? null;
                    $old = $entry['old'] ?? null;

                    if (! $table || ! $pk || $id === null || ! $col || $old === null) {
                        continue;
                    }

                    if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $col)) {
                        continue;
                    }

                    if (! $this->valorPermitidoEnColumna($table, $col, (string) $old)) {
                        continue;
                    }

                    DB::table($table)
                        ->where($pk, $id)
                        ->update([$col => $old]);
                }
            });
        }

        DB::table('app_settings')->where('key', self::ROLLBACK_KEY)->delete();
    }

    /**
     * @param  array<string, string>  $mapping
     * @return list<array{t: string, pk: string, id: int|string, col: string, old: string}>
     */
    private function normalizarTablaColumna(string $table, string $pk, string $column, array $mapping): array
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return [];
        }

        $allowed = $this->obtenerValoresEnum($table, $column);
        $changes = [];

        foreach ($mapping as $old => $new) {
            if ($old === $new) {
                continue;
            }

            // En columnas ENUM de MySQL/MariaDB: omitir si el destino no existe en el ENUM
            // o si el valor origen ni siquiera existe en el ENUM (evita error 1265 / strict mode).
            if ($allowed !== null) {
                if (! in_array($new, $allowed, true) || ! in_array($old, $allowed, true)) {
                    continue;
                }
            }

            DB::table($table)
                ->select([$pk, $column])
                ->where($column, $old)
                ->chunkById(200, function ($rows) use ($table, $pk, $column, $old, $new, &$changes): void {
                    $ids = $rows->pluck($pk)->all();
                    if ($ids === []) {
                        return;
                    }

                    DB::transaction(function () use ($table, $pk, $column, $ids, $new): void {
                        DB::table($table)
                            ->whereIn($pk, $ids)
                            ->update([$column => $new]);
                    });

                    foreach ($ids as $id) {
                        $changes[] = [
                            't' => $table,
                            'pk' => $pk,
                            'id' => $id,
                            'col' => $column,
                            'old' => $old,
                        ];
                    }
                }, $pk);
        }

        return $changes;
    }

    /**
     * Devuelve los valores permitidos si la columna es ENUM en MySQL/MariaDB, o null si no aplica.
     *
     * @return list<string>|null
     */
    private function obtenerValoresEnum(string $table, string $column): ?array
    {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return null;
        }

        $colInfo = DB::selectOne(
            'SELECT COLUMN_TYPE AS Type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1',
            [$table, $column]
        );
        if (! $colInfo || ! isset($colInfo->Type)) {
            return null;
        }

        $type = (string) $colInfo->Type;
        if (! str_starts_with(strtolower($type), 'enum(')) {
            return null;
        }

        preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $type, $matches);

        return array_map(
            static fn (string $v): string => str_replace(["\\'", '\\\\'], ["'", '\\'], $v),
            $matches[1] ?? []
        );
    }

    private function valorPermitidoEnColumna(string $table, string $column, string $value): bool
    {
        $allowed = $this->obtenerValoresEnum($table, $column);

        return $allowed === null || in_array($value, $allowed, true);
    }
};
