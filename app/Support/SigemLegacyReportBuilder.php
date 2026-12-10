<?php

namespace App\Support;

use App\Support\Reports\Legacy\LegacyActividadReportsBuilder;
use App\Support\Reports\Legacy\LegacyInventarioReportsBuilder;
use App\Support\Reports\Legacy\LegacyOperacionReportsBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Orquestador de los 6 reportes principales (legacy) del módulo de Reportes SIGEM (COD-02).
 * Delega la construcción de datasets a builders dedicados en App\Support\Reports\Legacy.
 */
class SigemLegacyReportBuilder
{
    /**
     * @return array<string, array{titulo_ui: string, emoji: string, descripcion_corta: string}>
     */
    public static function getMetadataPrincipales(): array
    {
        return [
            'inventario_categoria' => [
                'titulo_ui' => 'Inventario por categoría',
                'emoji' => '📦',
                'descripcion_corta' => 'Concentrado de equipos agrupados por categoría (CPU, Monitores, RAM, etc.)',
            ],
            'equipos_area' => [
                'titulo_ui' => 'Distribución por área',
                'emoji' => '🏢',
                'descripcion_corta' => 'Distribución física de activos por área y estatus de operación',
            ],
            'equipos_mantenimiento' => [
                'titulo_ui' => 'Equipos en mantenimiento',
                'emoji' => '🔧',
                'descripcion_corta' => 'Equipos actualmente en proceso de reparación o revisión técnica',
            ],
            'equipos_baja_danados' => [
                'titulo_ui' => 'Solicitudes de baja',
                'emoji' => '⚠️',
                'descripcion_corta' => 'Equipos con solicitud de baja pendiente de autorización',
            ],
            'solicitudes_tipo_estado' => [
                'titulo_ui' => 'Solicitudes de material',
                'emoji' => '📋',
                'descripcion_corta' => 'Solicitudes de material y autorizaciones de mantenimiento del Centro',
            ],
            'movimientos_recientes' => [
                'titulo_ui' => 'Movimientos Servicio Social',
                'emoji' => '📊',
                'descripcion_corta' => 'Registro de movimientos realizados por Servicio Social (cambios de área, asignaciones, etc.)',
            ],
        ];
    }

    public static function computeResumenInline(string $reportId, array $rows): string
    {
        $count = count($rows);
        $sumarColumnaTotal = static function (array $filas): int {
            $suma = 0;
            foreach ($filas as $fila) {
                $val = is_array($fila) ? ($fila['total'] ?? 0) : 0;
                $suma += (int) preg_replace('/[^0-9]/', '', strip_tags((string) $val));
            }

            return $suma;
        };

        return match ($reportId) {
            'inventario_categoria' => "· {$count} categorías · " . $sumarColumnaTotal($rows) . ' equipos',
            'equipos_area' => "· {$count} áreas · " . $sumarColumnaTotal($rows) . ' equipos',
            'equipos_mantenimiento', 'equipos_baja_danados' => "· {$count} equipos",
            'solicitudes_tipo_estado' => ($count > 0 && is_array($rows[0]) && array_key_exists('total', $rows[0]))
                ? '· ' . $sumarColumnaTotal($rows) . ' solicitudes'
                : "· {$count} solicitudes",
            'movimientos_recientes' => "· {$count} movimientos",
            default => "· {$count} registros",
        };
    }

    /**
     * @return array{icono: string, titulo: string, descripcion: string}
     */
    public static function getEmptyStatePrincipales(string $reportId): array
    {
        return match ($reportId) {
            'inventario_categoria' => [
                'icono' => '📦',
                'titulo' => 'No hay equipos por categoría',
                'descripcion' => 'Registra equipos para ver la distribución por categoría.',
            ],
            'equipos_area' => [
                'icono' => '🏢',
                'titulo' => 'No hay equipos por área',
                'descripcion' => 'Asigna equipos a un área para ver la distribución.',
            ],
            'equipos_mantenimiento' => [
                'icono' => '🔧',
                'titulo' => 'No hay equipos en mantenimiento actualmente',
                'descripcion' => 'Cuando un equipo entre a mantenimiento, aparecerá aquí.',
            ],
            'equipos_baja_danados' => [
                'icono' => '⚠️',
                'titulo' => 'No hay solicitudes de baja pendientes',
                'descripcion' => '¡Bien! No hay equipos esperando autorización de baja.',
            ],
            'solicitudes_tipo_estado' => [
                'icono' => '📋',
                'titulo' => 'No hay solicitudes de material',
                'descripcion' => 'Las solicitudes de material aparecerán aquí cuando se registren.',
            ],
            'movimientos_recientes' => [
                'icono' => '📊',
                'titulo' => 'Sin movimientos de Servicio Social',
                'descripcion' => 'Los movimientos de SS aparecerán aquí cronológicamente.',
            ],
            default => [
                'icono' => '📊',
                'titulo' => 'Sin registros disponibles',
                'descripcion' => 'No se encontraron datos para este reporte.',
            ],
        };
    }

    public static function generar(string $reportId, string $formato = 'pantalla', array $filtros = []): ?array
    {
        if (! array_key_exists($reportId, self::getMetadataPrincipales())) {
            return null;
        }

        $filtrosNorm = [
            'search' => trim((string) ($filtros['search'] ?? '')),
            'fecha_desde' => trim((string) ($filtros['fecha_desde'] ?? '')),
            'fecha_hasta' => trim((string) ($filtros['fecha_hasta'] ?? '')),
            'departamento_id' => trim((string) ($filtros['departamento_id'] ?? '')),
            'area_id' => trim((string) ($filtros['area_id'] ?? '')),
            'estado' => trim((string) ($filtros['estado'] ?? '')),
            'tipo' => trim((string) ($filtros['tipo'] ?? '')),
            'tipo_propiedad' => trim((string) ($filtros['tipo_propiedad'] ?? '')),
            'usuario_id' => trim((string) ($filtros['usuario_id'] ?? '')),
        ];
        $tieneFiltros = array_filter($filtrosNorm, fn (string $v): bool => $v !== '') !== [];

        $ver = SigemReportExporter::cacheVersion();
        $user = auth()->user();
        $scope = (! $user || $user->esAdmin()) ? 'admin' : ('ss_' . $user->id);
        $cacheKey = $tieneFiltros
            ? "sigem_legacy_rep_v{$ver}_{$scope}_{$reportId}_{$formato}_" . md5(json_encode($filtrosNorm))
            : "sigem_legacy_rep_v{$ver}_{$scope}_{$reportId}_{$formato}";

        return Cache::remember($cacheKey, SigemReportExporter::CACHE_TTL_SECONDS, function () use ($reportId, $formato, $filtrosNorm): ?array {
            $fecha = Carbon::now()->format('d/m/Y H:i');

            $reporte = match ($reportId) {
                'inventario_categoria' => LegacyInventarioReportsBuilder::inventarioCategoria($fecha, $formato, $filtrosNorm),
                'equipos_area' => LegacyInventarioReportsBuilder::equiposArea($fecha, $formato, $filtrosNorm),
                'equipos_mantenimiento' => LegacyOperacionReportsBuilder::equiposMantenimiento($fecha, $formato, $filtrosNorm),
                'equipos_baja_danados' => LegacyOperacionReportsBuilder::equiposBajaDanados($fecha, $formato, $filtrosNorm),
                'solicitudes_tipo_estado' => LegacyActividadReportsBuilder::solicitudes($fecha, $formato, $filtrosNorm),
                'movimientos_recientes' => LegacyActividadReportsBuilder::movimientos($fecha, $formato, $filtrosNorm),
                default => null,
            };

            if ($reporte === null) {
                return null;
            }

            $meta = self::getMetadataPrincipales()[$reportId] ?? [];
            $reporte['titulo_ui'] = $meta['titulo_ui'] ?? ($reporte['titulo'] ?? 'Reporte');
            $reporte['descripcion_corta'] = $meta['descripcion_corta'] ?? '';
            $reporte['resumen_inline'] = self::computeResumenInline($reportId, $reporte['rows'] ?? []);
            $reporte['empty_state'] = self::getEmptyStatePrincipales($reportId);

            return $reporte;
        });
    }

    public static function renderBadgeConteo(int $conteo, string $tipo): string
    {
        if ($conteo === 0) {
            return '<span style="color:var(--sig-muted)">0</span>';
        }

        return '<span class="sigem-pill ' . $tipo . '">' . $conteo . '</span>';
    }

    public static function traducirEvento(?string $evento): string
    {
        $raw = trim((string) $evento);
        $clave = mb_strtolower($raw, 'UTF-8');

        return match ($clave) {
            'created' => 'Creado',
            'updated' => 'Editado',
            'deleted' => 'Eliminado',
            'restored' => 'Restaurado',
            'force_deleted', 'forcedeleted' => 'Eliminado definitivamente',
            '' => 'Actividad',
            default => ucfirst($raw),
        };
    }

    public static function renderBadgeAccion(string $evento): string
    {
        $etiqueta = self::traducirEvento($evento);
        $clave = mb_strtolower(trim($etiqueta), 'UTF-8');

        $tipo = match ($clave) {
            'created', 'creado', 'alta' => 'ok',
            'updated', 'editado', 'actualizado', 'modificado' => 'info',
            'deleted', 'eliminado', 'eliminado definitivamente', 'baja' => 'danger',
            'restored', 'restaurado' => 'reassign',
            default => 'neutral',
        };

        return '<span class="sigem-pill ' . $tipo . '">' . e($etiqueta) . '</span>';
    }
}
