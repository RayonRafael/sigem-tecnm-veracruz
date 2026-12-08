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
use App\Support\Reports\SigemReportMetadataHelper;
use App\Support\Reports\SigemReportRowResolver;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fachada principal de generación, caché y exportación (XLSX/CSV) de los 29 Nuevos Reportes SIGEM.
 */
class SigemReportExporter
{
    public const CACHE_VERSION_KEY = 'sigem_reportes_cache_ver';
    public const CACHE_TTL_SECONDS = 300; // 5 minutos

    /**
     * Permite diferir invalidaciones repetidas dentro de operaciones masivas y emitir una sola al commit (PER-08).
     */
    public static bool $deferCacheInvalidation = false;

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

    public static function cacheVersion(): int
    {
        return (int) Cache::get(self::CACHE_VERSION_KEY, 1);
    }

    public static function clearCache(): void
    {
        if (self::$deferCacheInvalidation) {
            return;
        }

        Cache::add(self::CACHE_VERSION_KEY, 1);
        Cache::increment(self::CACHE_VERSION_KEY);
    }

    public static function getCatalogo(): array
    {
        return SigemReportCatalog::getCatalogo();
    }

    public static function getSubpestanas(): array
    {
        return SigemReportCatalog::getSubpestanas();
    }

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

    public static function getReportData(string $tipo, array $filtros = []): array
    {
        $canonical = self::$aliasMap[$tipo] ?? $tipo;
        $filtrosNorm = [
            'search' => ! empty($filtros['search']) ? trim((string) $filtros['search']) : '',
            'fecha_desde' => ! empty($filtros['fecha_desde']) ? (string) $filtros['fecha_desde'] : '',
            'fecha_hasta' => ! empty($filtros['fecha_hasta']) ? (string) $filtros['fecha_hasta'] : '',
            'departamento_id' => ! empty($filtros['departamento_id']) ? (string) $filtros['departamento_id'] : '',
            'area_id' => ! empty($filtros['area_id']) ? (string) $filtros['area_id'] : '',
            'aula' => ! empty($filtros['aula']) ? (string) $filtros['aula'] : '',
            'estado' => ! empty($filtros['estado']) ? trim((string) $filtros['estado']) : '',
            'tipo' => ! empty($filtros['tipo']) ? trim((string) $filtros['tipo']) : '',
            'marca_id' => ! empty($filtros['marca_id']) ? (string) $filtros['marca_id'] : '',
            'proveedor_id' => ! empty($filtros['proveedor_id']) ? (string) $filtros['proveedor_id'] : '',
            'tipo_propiedad' => ! empty($filtros['tipo_propiedad']) ? trim((string) $filtros['tipo_propiedad']) : '',
            'usuario_id' => ! empty($filtros['usuario_id']) ? (string) $filtros['usuario_id'] : '',
        ];

        $ver = self::cacheVersion();
        $cacheKey = 'sigem_rep_v' . $ver . '_' . $canonical . '_' . md5(json_encode($filtrosNorm));

        return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($canonical, $filtrosNorm) {
            return self::computeReportData($canonical, $filtrosNorm);
        });
    }

    /**
     * @return array<int, string>
     */
    public static function getDepartamentosMap(): array
    {
        $ver = self::cacheVersion();

        return Cache::remember("sigem_rep_deptos_v{$ver}", self::CACHE_TTL_SECONDS, function () {
            return Departamento::orderBy('nombre')->pluck('nombre', 'id_departamento')->toArray();
        });
    }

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

    public static function buildChartConfig(array $meta, array $headers, array $rows): ?array
    {
        return SigemReportChartBuilder::build($meta, $headers, $rows);
    }

    /**
     * @return array{icono: string, titulo: string, descripcion: string}
     */
    public static function getEmptyState(string $id): array
    {
        return SigemReportMetadataHelper::getEmptyState($id, self::$aliasMap);
    }

    public static function computeResumenInline(string $id, array $headers, array $rows): string
    {
        return SigemReportMetadataHelper::computeResumenInline($id, $headers, $rows);
    }

    public static function computeTotalesLabel(string $id, array $rows): string
    {
        return SigemReportMetadataHelper::computeTotalesLabel($id, $rows);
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

    public static function aplicarFiltrosInventario($query, array $filtros): void
    {
        SigemReportRowResolver::aplicarFiltrosInventario($query, $filtros);
    }

    public static function aplicarFiltroFechas($query, array $filtros, string $tablePrefix = 'inventario'): void
    {
        SigemReportRowResolver::aplicarFiltroFechas($query, $filtros, $tablePrefix);
    }

    public static function resolverAreaNombre(?Inventario $inv): string
    {
        return SigemReportRowResolver::resolverAreaNombre($inv);
    }

    public static function resolverDeptoNombre(?Inventario $inv, array $deptosMap = []): string
    {
        return SigemReportRowResolver::resolverDeptoNombre($inv, $deptosMap);
    }

    public static function resolverReceptorNombre(?Inventario $inv): string
    {
        return SigemReportRowResolver::resolverReceptorNombre($inv);
    }

    public static function resolverFechaRegistro(?Inventario $inv): string
    {
        return SigemReportRowResolver::resolverFechaRegistro($inv);
    }

    public static function resolverHoraRegistro(?Inventario $inv): string
    {
        return SigemReportRowResolver::resolverHoraRegistro($inv);
    }

    public static function resolverTipoPropiedad(?Inventario $inv): string
    {
        return SigemReportRowResolver::resolverTipoPropiedad($inv);
    }
}
