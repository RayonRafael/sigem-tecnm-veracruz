<?php

namespace App\Services;

use App\Support\SigemReportExporter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ConfigPreferenciasService
{
    public const KEY_VISIBILIDAD_REPORTES_SS = 'sigem_reportes_visibilidad_ss';

    public const REPORTES_SOLO_ADMIN = [
        'historico_actividad_usuario',
        'rentas_gasto_mensual',
        'movimientos_recientes',
        'rentas_equipos',
        'rentas_proximas_vencer',
        'rentas_vencidas',
        'rentas_por_proveedor',
        'rent_seguimiento',
    ];

    /** Memo por petición de Schema::hasTable('app_settings') (PK-14). */
    private static ?bool $appSettingsTableExists = null;

    public static function resetTableExistsCache(): void
    {
        self::$appSettingsTableExists = null;
    }

    protected static function hasAppSettingsTable(): bool
    {
        if (self::$appSettingsTableExists === null) {
            try {
                self::$appSettingsTableExists = Schema::hasTable('app_settings');
            } catch (\Throwable) {
                return false;
            }
        }

        return self::$appSettingsTableExists;
    }

    public static function getSetting(string $key, mixed $default = null): mixed
    {
        $sentinelKey = 'sigem_setting_wrap_' . $key;
        $cachedWrap = Cache::get($sentinelKey);
        if (is_array($cachedWrap) && array_key_exists('__sigem_found', $cachedWrap)) {
            return $cachedWrap['__sigem_found'] ? $cachedWrap['value'] : $default;
        }

        if (Cache::has($key)) {
            return Cache::get($key);
        }

        try {
            if (self::hasAppSettingsTable()) {
                $raw = DB::table('app_settings')->where('key', $key)->value('value');
                if ($raw !== null) {
                    $decoded = json_decode((string) $raw, true);
                    if (json_last_error() === JSON_ERROR_NONE) {
                        Cache::put($sentinelKey, ['__sigem_found' => true, 'value' => $decoded], 300);
                        Cache::put($key, $decoded, 300);

                        return $decoded;
                    }
                }

                // PK-14: Cachear ausencia (sentinel) para evitar cache penetration en cada request
                Cache::put($sentinelKey, ['__sigem_found' => false, 'value' => null], 300);
            }
        } catch (\Throwable) {
            // Fallback seguro al valor por defecto si aún no existe la tabla o hay fallo transitorio.
        }

        return $default;
    }

    public static function setSetting(string $key, mixed $value): void
    {
        $now = now();
        try {
            if (self::hasAppSettingsTable()) {
                $exists = DB::table('app_settings')->where('key', $key)->exists();
                $encoded = json_encode($value, JSON_UNESCAPED_UNICODE);

                if ($exists) {
                    DB::table('app_settings')->where('key', $key)->update([
                        'value' => $encoded,
                        'updated_at' => $now,
                    ]);
                } else {
                    DB::table('app_settings')->insert([
                        'key' => $key,
                        'value' => $encoded,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        } catch (\Throwable) {
            // Continuar escribiendo en caché si la tabla aún no existe en entornos de prueba parciales.
        }

        Cache::put('sigem_setting_wrap_' . $key, ['__sigem_found' => true, 'value' => $value], 300);
        Cache::put($key, $value, 300);
    }

    /**
     * Mapa explícito de visibilidad por defecto para Servicio Social.
     * Todo reporte administrativo exclusivo o desconocido queda en false (fail-closed).
     *
     * @return array<string, bool>
     */
    public static function defaultsVisibilidadReportesSS(): array
    {
        $defaults = [
            'inventario_categoria' => true,
            'equipos_area' => true,
            'equipos_mantenimiento' => true,
            'equipos_baja_danados' => true,
            'solicitudes_tipo_estado' => true,
            'movimientos_recientes' => false,
        ];

        foreach (SigemReportExporter::getCatalogo() as $subReportes) {
            foreach (array_keys($subReportes) as $repId) {
                $defaults[$repId] = ! in_array($repId, self::REPORTES_SOLO_ADMIN, true);
            }
        }

        return $defaults;
    }

    /**
     * @return array<string, bool>
     */
    public static function obtenerVisibilidadReportesSS(): array
    {
        $defaults = self::defaultsVisibilidadReportesSS();
        $saved = self::getSetting(self::KEY_VISIBILIDAD_REPORTES_SS, []);

        if (! is_array($saved)) {
            return $defaults;
        }

        $merged = array_merge($defaults, $saved);

        foreach (self::REPORTES_SOLO_ADMIN as $adminOnly) {
            $merged[$adminOnly] = false;
        }

        return $merged;
    }

    /**
     * @param  array<string, bool>  $visibilidad
     */
    public static function guardarVisibilidadReportesSS(array $visibilidad): void
    {
        foreach (self::REPORTES_SOLO_ADMIN as $adminOnly) {
            $visibilidad[$adminOnly] = false;
        }

        self::setSetting(self::KEY_VISIBILIDAD_REPORTES_SS, $visibilidad);
    }

    public static function esReporteVisibleParaSS(string $reportId, ?array $visibilidadPrecalculada = null): bool
    {
        $canonical = SigemReportExporter::$aliasMap[$reportId] ?? $reportId;
        if (in_array($canonical, self::REPORTES_SOLO_ADMIN, true)) {
            return false;
        }

        $visibilidad = $visibilidadPrecalculada ?? self::obtenerVisibilidadReportesSS();
        $visibleCanonical = $visibilidad[$canonical] ?? false;
        $visibleOriginal = array_key_exists($reportId, $visibilidad) ? (bool) $visibilidad[$reportId] : $visibleCanonical;

        return $visibleCanonical === true && $visibleOriginal === true;
    }

    public static function obtenerRegistrosPorHoja(?int $userId = null): int
    {
        $uid = $userId ?? auth()->id();

        if (session()->has('sigem_registros_por_hoja')) {
            return (int) session('sigem_registros_por_hoja');
        }

        $guardado = self::getSetting('sigem_registros_por_hoja_' . $uid, 10);

        return is_numeric($guardado) ? max(5, min(500, (int) $guardado)) : 10;
    }

    /**
     * @return array{ok: bool, valor: int, mensaje: string}
     */
    public static function guardarRegistrosPorHoja(int $registrosPorHoja, string $otroValor = '', ?int $userId = null): array
    {
        $valorFinal = $registrosPorHoja;
        $otroTrim = trim($otroValor);

        if ($otroTrim !== '') {
            if (! is_numeric($otroTrim) || (int) $otroTrim < 5 || (int) $otroTrim > 500) {
                return [
                    'ok' => false,
                    'valor' => $registrosPorHoja,
                    'mensaje' => 'El valor personalizado debe estar entre 5 y 500.',
                ];
            }
            $valorFinal = (int) $otroTrim;
        } elseif ($valorFinal < 5 || $valorFinal > 500) {
            return [
                'ok' => false,
                'valor' => max(5, min(500, $valorFinal)),
                'mensaje' => 'El valor debe estar entre 5 y 500.',
            ];
        }

        $uid = $userId ?? auth()->id();
        session(['sigem_registros_por_hoja' => $valorFinal]);
        self::setSetting('sigem_registros_por_hoja_' . $uid, $valorFinal);

        return [
            'ok' => true,
            'valor' => $valorFinal,
            'mensaje' => "✓ Preferencias guardadas ({$valorFinal} registros por hoja).",
        ];
    }
}
