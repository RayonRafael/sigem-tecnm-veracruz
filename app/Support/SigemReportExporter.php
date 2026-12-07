<?php

namespace App\Support;

use App\Models\Departamento;
use App\Models\Inventario;
use App\Support\Reports\EstadisticasReportsBuilder;
use App\Support\Reports\HistoricoReportsBuilder;
use App\Support\Reports\InventarioReportsBuilder;
use App\Support\Reports\MantenimientoReportsBuilder;
use App\Support\Reports\RentasReportsBuilder;
use App\Support\Reports\SigemReportChartBuilder;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class SigemReportExporter
{
    public const CACHE_VERSION_KEY = 'sigem_reportes_cache_ver';
    public const CACHE_TTL_SECONDS = 300; // 5 minutos

    /**
     * Permite diferir invalidaciones repetidas dentro de operaciones masivas y emitir una sola al commit (PER-08).
     */
    public static bool $deferCacheInvalidation = false;

    /**
     * Versión actual del caché de reportes para invalidación O(1).
     */
    public static function cacheVersion(): int
    {
        return (int) Cache::get(self::CACHE_VERSION_KEY, 1);
    }

    /**
     * Invalida inmediatamente el caché de reportes incrementando la versión de forma atómica (PER-09).
     */
    public static function clearCache(): void
    {
        if (self::$deferCacheInvalidation) {
            return;
        }

        Cache::add(self::CACHE_VERSION_KEY, 1);
        Cache::increment(self::CACHE_VERSION_KEY);
    }

    /**
     * Mapeo de alias cortos hacia IDs canónicos.
     */
    public static array $aliasMap = [
        'inv_general' => 'inventario_general',
        'inv_depto' => 'inventario_por_departamento',
        'inv_area' => 'inventario_por_area',
        'inv_tipo' => 'inventario_por_tipo',
        'inv_estado' => 'inventario_por_estado',
        'inv_aula' => 'inventario_por_aula',

        'est_antiguos' => 'estadisticas_antiguos',
        'est_sin_asignar' => 'estadisticas_sin_asignar',
        'est_top_deptos' => 'estadisticas_depto_mas_equipos',
        'est_movidos' => 'estadisticas_mas_movidos',
        'est_propiedad' => 'estadisticas_propio_vs_rentado',
        'est_resumen' => 'estadisticas_resumen_general',

        'mant_top_deptos' => 'mantenimiento_depto_pide_mas',
        'mant_top_tipos' => 'mantenimiento_tipo_mas_frecuente',
        'mant_por_mes' => 'mantenimiento_por_mes',
        'mant_activos' => 'mantenimiento_en_curso',
        'mant_tiempos' => 'mantenimiento_tiempo_promedio',
        'mant_historial' => 'mantenimiento_historial',

        'rent_activas' => 'rentas_equipos',
        'rent_por_vencer' => 'rentas_proximas_vencer',
        'rent_vencidas' => 'rentas_vencidas',
        'rent_gasto_mensual' => 'rentas_gasto_mensual',
        'rent_proveedores' => 'rentas_por_proveedor',
        'rent_seguimiento' => 'rent_seguimiento',

        'hist_cambios_area' => 'historico_cambios_area',
        'hist_bajas' => 'historico_bajas',
        'hist_entregas' => 'historico_entregas',
        'hist_actividad_usuario' => 'historico_actividad_usuario',
        'hist_general' => 'historico_general',
    ];

    /**
     * Retorna el catálogo completo de reportes organizados en 5 sub-pestañas.
     */
    public static function getCatalogo(): array
    {
        return SigemReportCatalog::getCatalogo();
    }

    /**
     * Retorna las 5 sub-pestañas disponibles para la sección de Nuevos Reportes.
     */
    public static function getSubpestanas(): array
    {
        return SigemReportCatalog::getSubpestanas();
    }

    /**
     * Busca los metadatos de un reporte específico por su ID o alias.
     */
    public static function findReporte(string $tipo): ?array
    {
        $canonical = self::$aliasMap[$tipo] ?? $tipo;

        foreach (self::getCatalogo() as $reportes) {
            if (isset($reportes[$canonical])) {
                return $reportes[$canonical];
            }
            if (isset($reportes[$tipo])) {
                return $reportes[$tipo];
            }
        }

        return null;
    }

    /**
     * Retorna los reportes listos para visualizar de una sub-pestaña dada.
     */
    public static function getReportesSubpestana(string $subpestana, array $filtros = []): array
    {
        $catalogo = self::getCatalogo();
        $lista = $catalogo[$subpestana] ?? [];
        $resultado = [];

        foreach ($lista as $key => $meta) {
            $resultado[] = self::getReportData($key, $filtros);
        }

        return $resultado;
    }

    /**
     * Ejecuta el query correspondiente al tipo de reporte (con caché de 5 min) y retorna su estructura.
     */
    public static function getReportData(string $tipo, array $filtros = []): array
    {
        $canonical = self::$aliasMap[$tipo] ?? $tipo;
        $filtrosNorm = [
            'fecha_desde' => ! empty($filtros['fecha_desde']) ? (string) $filtros['fecha_desde'] : '',
            'fecha_hasta' => ! empty($filtros['fecha_hasta']) ? (string) $filtros['fecha_hasta'] : '',
            'departamento_id' => ! empty($filtros['departamento_id']) ? (string) $filtros['departamento_id'] : '',
            'area_id' => ! empty($filtros['area_id']) ? (string) $filtros['area_id'] : '',
            'aula' => ! empty($filtros['aula']) ? (string) $filtros['aula'] : '',
        ];

        $ver = self::cacheVersion();
        $cacheKey = 'sigem_rep_v' . $ver . '_' . $canonical . '_' . md5(json_encode($filtrosNorm));

        return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($canonical, $filtrosNorm) {
            return self::computeReportData($canonical, $filtrosNorm);
        });
    }

    /**
     * Catálogo de departamentos ordenado por nombre (cacheado con versión de reportes).
     *
     * @return array<int, string>
     */
    public static function getDepartamentosMap(): array
    {
        $ver = self::cacheVersion();

        return Cache::remember("sigem_rep_deptos_v{$ver}", self::CACHE_TTL_SECONDS, function () {
            return Departamento::orderBy('nombre')->pluck('nombre', 'id_departamento')->toArray();
        });
    }

    /**
     * Construye el dataset de un reporte delegando al builder de su sub-pestaña.
     */
    protected static function computeReportData(string $canonical, array $filtros = []): array
    {
        $meta = self::findReporte($canonical) ?? [
            'id' => $canonical,
            'titulo' => 'Reporte',
            'columnas' => [],
            'has_chart' => false,
        ];

        $headers = $meta['columnas'] ?? [];
        $rows = match (true) {
            str_starts_with($canonical, 'inventario_') => (new InventarioReportsBuilder())->getDatos($canonical, $filtros),
            str_starts_with($canonical, 'estadisticas_') => (new EstadisticasReportsBuilder())->getDatos($canonical, $filtros),
            str_starts_with($canonical, 'mantenimiento_') || str_starts_with($canonical, 'mant_') => (new MantenimientoReportsBuilder())->getDatos($canonical, $filtros),
            str_starts_with($canonical, 'rent') => (new RentasReportsBuilder())->getDatos($canonical, $filtros),
            str_starts_with($canonical, 'historico_') => (new HistoricoReportsBuilder())->getDatos($canonical, $filtros),
            default => [],
        };

        $hasChart = ! empty($meta['has_chart']);
        $chartConfig = $hasChart ? self::buildChartConfig($meta, $headers, $rows) : null;
        $reportId = $meta['id'] ?? $canonical;
        $totalesLabel = self::computeTotalesLabel($reportId, $rows);
        $resumenInline = self::computeResumenInline($reportId, $headers, $rows);

        $top5Headers = array_slice($headers, 0, min(3, count($headers)));
        $top5Rows = [];
        foreach (array_slice($rows, 0, 5) as $r) {
            $top5Rows[] = array_slice((array) $r, 0, min(3, count($headers)));
        }

        return [
            'id' => $reportId,
            'alias' => $meta['alias'] ?? $reportId,
            'subpestana' => $meta['categoria'] ?? 'inventario',
            'titulo' => $meta['titulo'] ?? 'Reporte',
            'titulo_ui' => $meta['titulo_ui'] ?? ($meta['titulo'] ?? 'Reporte'),
            'chart_title' => $meta['chart_title'] ?? ($meta['titulo_ui'] ?? ($meta['titulo'] ?? 'Reporte')),
            'chart_unit' => $meta['chart_unit'] ?? 'registros',
            'emoji' => $meta['icono'] ?? '📊',
            'descripcion_corta' => $meta['descripcion_corta'] ?? ($meta['descripcion'] ?? ''),
            'descripcion' => $meta['descripcion'] ?? '',
            'nota_grafica' => $meta['nota_grafica'] ?? null,
            'usa_fechas' => (bool) ($meta['usa_fechas'] ?? false),
            'resumen_inline' => $resumenInline,
            'empty_state' => self::getEmptyState($reportId),
            'headers' => $headers,
            'rows' => $rows,
            'total' => count($rows),
            'total_registros' => count($rows),
            'totales_label' => $totalesLabel,
            'has_chart' => $hasChart,
            'chart' => $chartConfig,
            'top5_headers' => $top5Headers,
            'top5_rows' => $top5Rows,
        ];
    }

    /**
     * Construye la estructura de datos compatible con Chart.js para los reportes visuales.
     */
    public static function buildChartConfig(array $meta, array $headers, array $rows): ?array
    {
        return SigemReportChartBuilder::build($meta, $headers, $rows);
    }

    /**
     * Retorna el estado vacío amigable (icono, título y descripción) para cada uno de los 29 Nuevos Reportes.
     *
     * @return array{icono: string, titulo: string, descripcion: string}
     */
    public static function getEmptyState(string $id): array
    {
        $canonical = self::$aliasMap[$id] ?? $id;
        if ($canonical === 'mantenimiento_historial') {
            $canonical = 'mantenimiento_historial_equipo';
        }

        return match ($canonical) {
            'inventario_general' => [
                'icono' => '📋',
                'titulo' => 'No hay equipos registrados aún',
                'descripcion' => 'Registra equipos usando el botón "+ Registrar equipo" para comenzar.',
            ],
            'inventario_por_departamento' => [
                'icono' => '📊',
                'titulo' => 'Sin datos de departamentos',
                'descripcion' => 'Asigna equipos a departamentos para ver su distribución.',
            ],
            'inventario_por_area' => [
                'icono' => '🏢',
                'titulo' => 'No hay equipos asignados a áreas',
                'descripcion' => 'Asigna equipos a un área desde la sección de Inventario.',
            ],
            'inventario_por_tipo' => [
                'icono' => '🍩',
                'titulo' => 'Sin equipos clasificados por tipo',
                'descripcion' => 'Registra equipos con su tipo de material para ver esta distribución.',
            ],
            'inventario_por_estado' => [
                'icono' => '🍩',
                'titulo' => 'Sin datos de estado operativo',
                'descripcion' => 'Registra equipos para consultar su distribución por estado actual.',
            ],
            'inventario_por_aula' => [
                'icono' => '📋',
                'titulo' => 'No hay equipos asignados a aulas',
                'descripcion' => 'Asigna equipos a un aula desde la sección de Inventario.',
            ],
            'estadisticas_antiguos' => [
                'icono' => '📅',
                'titulo' => 'No hay equipos para mostrar',
                'descripcion' => 'Registra equipos para comenzar a ver su antigüedad.',
            ],
            'estadisticas_sin_asignar' => [
                'icono' => '❓',
                'titulo' => 'Todos los equipos están asignados',
                'descripcion' => 'No hay equipos pendientes de asignación de área o receptor.',
            ],
            'estadisticas_depto_mas_equipos' => [
                'icono' => '📊',
                'titulo' => 'Sin datos de departamentos',
                'descripcion' => 'Asigna equipos a departamentos para ver esta estadística.',
            ],
            'estadisticas_mas_movidos' => [
                'icono' => '📊',
                'titulo' => 'Sin movimientos registrados',
                'descripcion' => 'Los equipos aparecerán aquí cuando tengan cambios de área o estado.',
            ],
            'estadisticas_propio_vs_rentado' => [
                'icono' => '🥧',
                'titulo' => 'Sin datos de propiedad',
                'descripcion' => 'Registra equipos con su tipo de propiedad (Propio/Rentado) para ver la comparativa.',
            ],
            'estadisticas_resumen_general' => [
                'icono' => '📊',
                'titulo' => 'Sin datos para resumir',
                'descripcion' => 'Registra equipos para ver el resumen general del inventario.',
            ],
            'mantenimiento_depto_pide_mas' => [
                'icono' => '📊',
                'titulo' => 'Sin solicitudes de mantenimiento por departamento',
                'descripcion' => 'Las solicitudes de mantenimiento por departamento aparecerán aquí cuando se registren.',
            ],
            'mantenimiento_tipo_mas_frecuente' => [
                'icono' => '🔧',
                'titulo' => 'Sin mantenimientos registrados',
                'descripcion' => 'Los tipos con más mantenimiento aparecerán aquí cuando haya registros.',
            ],
            'mantenimiento_por_mes' => [
                'icono' => '📈',
                'titulo' => 'Sin mantenimientos mensuales registrados',
                'descripcion' => 'La evolución mensual aparecerá aquí cuando se registren órdenes de mantenimiento.',
            ],
            'mantenimiento_en_curso' => [
                'icono' => '🔧',
                'titulo' => 'No hay equipos en mantenimiento actualmente',
                'descripcion' => 'Cuando un equipo entre a mantenimiento, aparecerá aquí con su historial de reparaciones.',
            ],
            'mantenimiento_tiempo_promedio' => [
                'icono' => '⏱️',
                'titulo' => 'Sin datos de tiempo de mantenimiento',
                'descripcion' => 'Se calculará automáticamente cuando haya mantenimientos completados.',
            ],
            'mantenimiento_historial_equipo' => [
                'icono' => '📜',
                'titulo' => 'Sin historial de mantenimientos',
                'descripcion' => 'El historial aparecerá aquí cuando se registren mantenimientos para cada equipo.',
            ],
            'rentas_equipos' => [
                'icono' => '💰',
                'titulo' => 'No hay equipos rentados actualmente',
                'descripcion' => 'Los equipos rentados aparecerán aquí con su proveedor y costo.',
            ],
            'rentas_proximas_vencer' => [
                'icono' => '⚠️',
                'titulo' => 'No hay rentas próximas a vencer',
                'descripcion' => 'Los contratos que se acerquen a su vencimiento aparecerán aquí.',
            ],
            'rentas_vencidas' => [
                'icono' => '⚠️',
                'titulo' => 'No hay rentas vencidas',
                'descripcion' => '¡Bien! Todos los contratos de renta están vigentes.',
            ],
            'rentas_gasto_mensual' => [
                'icono' => '📈',
                'titulo' => 'Sin gasto de rentas registrado',
                'descripcion' => 'El gasto mensual se calculará cuando haya contratos de renta activos.',
            ],
            'rentas_por_proveedor' => [
                'icono' => '🏢',
                'titulo' => 'Sin rentas por proveedor',
                'descripcion' => 'Las rentas aparecerán agrupadas por proveedor cuando haya contratos.',
            ],
            'rent_seguimiento' => [
                'icono' => '📊',
                'titulo' => 'Sin contratos de seguimiento',
                'descripcion' => 'Los contratos de renta aparecerán aquí para su seguimiento.',
            ],
            'historico_cambios_area' => [
                'icono' => '📈',
                'titulo' => 'Sin cambios de área registrados',
                'descripcion' => 'Los movimientos de equipo entre áreas aparecerán aquí.',
            ],
            'historico_bajas' => [
                'icono' => '📉',
                'titulo' => 'No hay equipos dados de baja',
                'descripcion' => 'Los equipos dados de baja aparecerán aquí con su fecha y motivo.',
            ],
            'historico_entregas' => [
                'icono' => '📦',
                'titulo' => 'No hay entregas registradas',
                'descripcion' => 'Las entregas de equipos a receptores aparecerán aquí.',
            ],
            'historico_actividad_usuario' => [
                'icono' => '📊',
                'titulo' => 'Sin actividad registrada',
                'descripcion' => 'La actividad de cada usuario aparecerá aquí cuando haya movimientos.',
            ],
            'historico_general' => [
                'icono' => '📜',
                'titulo' => 'Sin historial de operaciones',
                'descripcion' => 'Todas las operaciones del sistema aparecerán aquí cronológicamente.',
            ],
            default => [
                'icono' => '📊',
                'titulo' => 'Sin registros disponibles',
                'descripcion' => 'No se encontraron datos con los filtros aplicados actualmente.',
            ],
        };
    }

    /**
     * Genera el resumen inline conciso para el encabezado del acordeón (ej. "· 14 deptos · 472 equipos").
     */
    public static function computeResumenInline(string $id, array $headers, array $rows): string
    {
        $count = count($rows);

        return match ($id) {
            'inventario_por_departamento', 'inv_depto' => '· ' . $count . ' deptos · ' . array_sum(array_map('intval', array_column($rows, 1))) . ' equipos',
            'inventario_por_tipo', 'inv_tipo' => "· {$count} tipos",
            'inventario_por_estado', 'inv_estado' => "· {$count} estados",
            'estadisticas_depto_mas_equipos', 'est_top_deptos' => "· {$count} deptos",
            'estadisticas_mas_movidos', 'est_movidos' => "· {$count} equipos",
            'estadisticas_propio_vs_rentado', 'est_propiedad' => '· ' . array_sum(array_map('intval', array_column($rows, 1))) . ' equipos',
            'mantenimiento_depto_pide_mas', 'mant_top_deptos' => "· {$count} deptos",
            'mantenimiento_por_mes', 'mant_por_mes' => "· {$count} meses",
            'rentas_proximas_vencer', 'rent_por_vencer' => "· {$count} equipos",
            'rentas_gasto_mensual', 'rent_gasto_mensual' => '· $' . number_format(array_sum(array_map(
                fn ($r) => (float) preg_replace('/[^0-9.]/', '', (string) ($r[2] ?? '0')),
                $rows
            )), 2) . ' MXN total',
            'historico_cambios_area', 'hist_cambios_area' => "· {$count} cambios",
            'historico_actividad_usuario', 'hist_actividad_usuario' => "· {$count} usuarios",
            'inventario_general', 'inv_general' => "· {$count} registros · " . count($headers) . ' columnas',
            'inventario_por_area', 'inv_area' => "· {$count} áreas",
            'inventario_por_aula', 'inv_aula' => "· {$count} aulas",
            'estadisticas_antiguos', 'est_antiguos' => '· Top 20',
            'estadisticas_sin_asignar', 'est_sin_asignar' => "· {$count} equipos",
            'estadisticas_resumen_general', 'est_resumen' => '· ' . count($headers) . ' métricas',
            'mantenimiento_tipo_mas_frecuente', 'mant_top_tipos' => "· {$count} tipos",
            'mantenimiento_en_curso', 'mant_activos' => "· {$count} equipos",
            'mantenimiento_tiempo_promedio', 'mant_tiempos' => (function () use ($rows): string {
                $vals = array_values(array_filter(array_map(
                    fn ($r) => (float) preg_replace('/[^0-9.]/', '', (string) ($r[1] ?? '0')),
                    $rows
                ), fn ($v) => $v >= 0));
                $prom = count($vals) > 0 ? round(array_sum($vals) / count($vals), 1) : 0;

                return "· {$prom} días prom";
            })(),
            'mantenimiento_historial_equipo', 'mant_historial' => "· {$count} registros",
            'rentas_equipos', 'rent_activas' => "· {$count} equipos",
            'rentas_vencidas', 'rent_vencidas' => "· {$count} equipos",
            'rentas_por_proveedor', 'rent_proveedores' => "· {$count} proveedores",
            'rent_seguimiento' => "· {$count} registros",
            'historico_bajas', 'hist_bajas' => "· {$count} registros",
            'historico_entregas', 'hist_entregas' => "· {$count} registros",
            'historico_general', 'hist_general' => "· {$count} registros",
            default => "· {$count} registros",
        };
    }

    /**
     * Calcula la etiqueta resumen de totales para encabezado de tarjeta.
     */
    public static function computeTotalesLabel(string $id, array $rows): string
    {
        $count = count($rows);
        switch ($id) {
            case 'estadisticas_propio_vs_rentado':
            case 'est_propiedad':
                $propios = 0;
                $rentados = 0;
                foreach ($rows as $r) {
                    if (stripos((string) ($r[0] ?? ''), 'propio') !== false) {
                        $propios = (int) ($r[1] ?? 0);
                    }
                    if (stripos((string) ($r[0] ?? ''), 'rent') !== false) {
                        $rentados = (int) ($r[1] ?? 0);
                    }
                }
                $total = $propios + $rentados;

                return "Totales: {$total} equipos | Propios: {$propios} · Rentados: {$rentados}";

            case 'inventario_por_departamento':
            case 'inv_depto':
            case 'estadisticas_depto_mas_equipos':
            case 'est_top_deptos':
                $total = array_sum(array_map('intval', array_column($rows, 1)));

                return "Totales: {$total} equipos | {$count} departamentos";

            case 'inventario_por_estado':
            case 'inv_estado':
                $total = array_sum(array_map('intval', array_column($rows, 1)));

                return "Totales: {$total} equipos | {$count} estados";

            case 'inventario_por_tipo':
            case 'inv_tipo':
                $total = array_sum(array_map('intval', array_column($rows, 1)));

                return "Totales: {$total} equipos | {$count} tipos";

            case 'mantenimiento_por_mes':
            case 'mant_por_mes':
                $total = array_sum(array_map('intval', array_column($rows, 2)));

                return "Totales: {$total} servicios en {$count} meses";

            case 'mantenimiento_depto_pide_mas':
            case 'mant_top_deptos':
                $total = array_sum(array_map('intval', array_column($rows, 1)));

                return "Totales: {$total} solicitudes | {$count} departamentos";

            case 'rentas_proximas_vencer':
            case 'rent_por_vencer':
                return "Totales: {$count} equipos con renta próxima a vencer";

            case 'rentas_gasto_mensual':
            case 'rent_gasto_mensual':
                return "Totales: {$count} periodos proyectados";

            case 'rent_seguimiento':
                $vencidas = 0;
                $porVencer = 0;
                $vigentes = 0;
                foreach ($rows as $r) {
                    $est = (string) ($r[6] ?? '');
                    if (str_contains($est, 'Vencida')) {
                        $vencidas++;
                    } elseif (str_contains($est, 'Por vencer')) {
                        $porVencer++;
                    } else {
                        $vigentes++;
                    }
                }

                return "Totales: {$count} rentados | 🔴 {$vencidas} · 🟡 {$porVencer} · 🟢 {$vigentes}";

            case 'estadisticas_mas_movidos':
            case 'est_movidos':
                return "Top {$count} equipos con más movimientos";

            case 'historico_cambios_area':
            case 'hist_cambios_area':
                return "Totales: {$count} traslados y reubicaciones";

            case 'historico_actividad_usuario':
            case 'hist_actividad_usuario':
                $total = array_sum(array_map('intval', array_column($rows, 1)));

                return "Totales: {$total} acciones registradas";

            default:
                return "Total: {$count} registros";
        }
    }

    /**
     * Neutraliza fórmulas peligrosas al exportar a CSV (CSV Formula Injection).
     */
    public static function sanitizeCsvCell(string $value): string
    {
        if (preg_match('/^\s*[=+\-@\t\r\n]/', $value)) {
            return "'" . $value;
        }

        return $value;
    }

    /**
     * Exporta el reporte solicitado al formato especificado (xlsx o csv).
     */
    public static function export(string $tipo, array $filtros = [], string $formato = 'xlsx'): Response
    {
        $data = self::getReportData($tipo, $filtros);
        $fecha = date('Y-m-d_His');
        $slug = str_replace('_', '-', $tipo);
        $fileName = "reporte-{$slug}-{$fecha}." . ($formato === 'csv' ? 'csv' : 'xlsx');

        if ($formato === 'csv') {
            return response()->streamDownload(function () use ($data) {
                $handle = fopen('php://output', 'w');
                fwrite($handle, "\xEF\xBB\xBF");
                $cleanHeaders = array_map(fn ($h) => self::sanitizeCsvCell((string) $h), (array) $data['headers']);
                fputcsv($handle, $cleanHeaders);

                foreach ($data['rows'] as $row) {
                    $cleanRow = array_map(fn ($val) => self::sanitizeCsvCell(strip_tags((string) $val)), (array) $row);
                    fputcsv($handle, $cleanRow);
                }

                fclose($handle);
            }, $fileName, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
            ]);
        }

        return SigemExcelExporter::export(
            $data['titulo'],
            $data['headers'],
            $data['rows'],
            $fileName
        );
    }

    /**
     * Aplica filtros de departamento, área, aula y fechas a una consulta base de inventario.
     */
    public static function aplicarFiltrosInventario($query, array $filtros): void
    {
        if (! empty($filtros['departamento_id']) && strtoupper((string) $filtros['departamento_id']) !== 'TODOS') {
            $deptoId = (int) $filtros['departamento_id'];
            $query->where(function ($q) use ($deptoId) {
                $q->where('inventario.departamento_id', $deptoId)
                    ->orWhereHas('area', fn ($aq) => $aq->where('id_departamento', $deptoId));
            });
        }

        if (! empty($filtros['area_id']) && strtoupper((string) $filtros['area_id']) !== 'TODAS') {
            $query->where('inventario.area_id', (int) $filtros['area_id']);
        }

        if (! empty($filtros['aula']) && strtoupper((string) $filtros['aula']) !== 'TODAS') {
            $aulaVal = trim((string) $filtros['aula']);
            $query->where(function ($q) use ($aulaVal) {
                $q->where('inventario.aula', $aulaVal)
                    ->orWhereHas('salon', fn ($sq) => $sq->where('nombre', $aulaVal));
            });
        }

        self::aplicarFiltroFechas($query, $filtros);
    }

    /**
     * Aplica filtro de fechas por rango (calificado con prefijo de tabla para compatibilidad con JOINs).
     */
    public static function aplicarFiltroFechas($query, array $filtros, string $tablePrefix = 'inventario'): void
    {
        if (! empty($filtros['fecha_desde'])) {
            $desde = Carbon::parse($filtros['fecha_desde'])->startOfDay();
            $query->where(function ($q) use ($desde, $tablePrefix) {
                $q->where("{$tablePrefix}.fecha_registro", '>=', $desde)
                    ->orWhere("{$tablePrefix}.created_at", '>=', $desde);
            });
        }

        if (! empty($filtros['fecha_hasta'])) {
            $hasta = Carbon::parse($filtros['fecha_hasta'])->endOfDay();
            $query->where(function ($q) use ($hasta, $tablePrefix) {
                $q->where("{$tablePrefix}.fecha_registro", '<=', $hasta)
                    ->orWhere("{$tablePrefix}.created_at", '<=', $hasta);
            });
        }
    }

    public static function resolverAreaNombre(?Inventario $inv): string
    {
        return $inv?->area?->nombre ?? 'Sin área';
    }

    public static function resolverDeptoNombre(?Inventario $inv, array $deptosMap = []): string
    {
        if (! $inv) {
            return 'Sin depto';
        }

        $deptoId = $inv->departamento_id ?? $inv->area?->id_departamento;
        if ($deptoId && isset($deptosMap[$deptoId])) {
            return $deptosMap[$deptoId];
        }

        if ($inv->relationLoaded('departamento') && $inv->departamento) {
            return $inv->departamento->nombre;
        }

        if ($inv->relationLoaded('area') && $inv->area && $inv->area->relationLoaded('departamento') && $inv->area->departamento) {
            return $inv->area->departamento->nombre;
        }

        return 'Sin depto';
    }

    public static function resolverReceptorNombre(?Inventario $inv): string
    {
        if (! $inv) {
            return '—';
        }

        $specs = is_array($inv->especificaciones) ? $inv->especificaciones : [];
        $nombre = trim((string) ($specs['receptor_nombre'] ?? ''));

        if ($nombre !== '') {
            return $nombre;
        }

        if ($inv->id_receptor !== null && $inv->receptor) {
            $completo = trim((string) $inv->receptor->nombre_completo);
            if ($completo !== '') {
                return $completo;
            }
        }

        return '—';
    }

    public static function resolverFechaRegistro(?Inventario $inv): string
    {
        if (! $inv) {
            return '—';
        }

        if ($inv->fecha_registro) {
            return $inv->fecha_registro->format('d/m/Y');
        }

        return $inv->created_at ? $inv->created_at->format('d/m/Y') : '—';
    }

    public static function resolverHoraRegistro(?Inventario $inv): string
    {
        return ($inv && $inv->created_at) ? $inv->created_at->format('H:i') : '—';
    }

    public static function resolverTipoPropiedad(?Inventario $inv): string
    {
        return $inv?->tipo_propiedad ?: 'Propio';
    }
}
