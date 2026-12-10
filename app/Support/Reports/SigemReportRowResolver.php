<?php

namespace App\Support\Reports;

use App\Enums\EstadoInventario;
use App\Models\Inventario;
use App\Models\Receptor;
use App\Support\SigemReportExporter;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Helper de filtros compartidos y resolución de campos de fila para reportes de inventario.
 */
class SigemReportRowResolver
{
    /** @var array<int, string>|null */
    private static ?array $receptoresMapMem = null;

    private static ?int $receptoresMapVer = null;

    public static function clearMemoryCache(): void
    {
        self::$receptoresMapMem = null;
        self::$receptoresMapVer = null;
    }

    /**
     * Mapa cacheado [id_receptor => nombre_completo] para resolver receptores sin N+1 (PK-01).
     *
     * @return array<int, string>
     */
    public static function getReceptoresMap(): array
    {
        $ver = SigemReportExporter::cacheVersion();

        if (self::$receptoresMapMem !== null && self::$receptoresMapVer === $ver) {
            return self::$receptoresMapMem;
        }

        $mapa = Cache::remember("sigem_receptores_map_v{$ver}", SigemReportExporter::CACHE_TTL_SECONDS, function (): array {
            $rows = Receptor::withTrashed()
                ->select(['id_receptor', 'nombre', 'apellido_paterno', 'apellido_materno'])
                ->get();

            $map = [];
            foreach ($rows as $r) {
                $completo = trim(implode(' ', array_filter([
                    trim((string) ($r->nombre ?? '')),
                    trim((string) ($r->apellido_paterno ?? '')),
                    trim((string) ($r->apellido_materno ?? '')),
                ], static fn (string $v): bool => $v !== '')));

                if ($completo !== '') {
                    $map[(int) $r->id_receptor] = $completo;
                }
            }

            return $map;
        });

        self::$receptoresMapMem = $mapa;
        self::$receptoresMapVer = $ver;

        return $mapa;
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

        if (! empty($filtros['estado']) && strtoupper((string) $filtros['estado']) !== 'TODOS') {
            $estadoNorm = EstadoInventario::normalize((string) $filtros['estado']);
            if ($estadoNorm !== null && EstadoInventario::tryFrom($estadoNorm) !== null) {
                $query->where('inventario.estado', $estadoNorm);
            }
        }

        if (! empty($filtros['tipo']) && is_numeric($filtros['tipo'])) {
            $tipoId = (int) $filtros['tipo'];
            $query->whereHas('material', fn ($mq) => $mq->where('id_tipodematerial', $tipoId));
        }

        if (! empty($filtros['marca_id']) && is_numeric($filtros['marca_id'])) {
            $marcaId = (int) $filtros['marca_id'];
            $query->whereHas('material', fn ($mq) => $mq->where('id_marca', $marcaId));
        }

        if (! empty($filtros['proveedor_id']) && is_numeric($filtros['proveedor_id'])) {
            $query->where('inventario.id_proveedor', (int) $filtros['proveedor_id']);
        }

        if (! empty($filtros['tipo_propiedad']) && in_array((string) $filtros['tipo_propiedad'], ['Propio', 'Rentado'], true)) {
            $query->where('inventario.tipo_propiedad', (string) $filtros['tipo_propiedad']);
        }

        if (! empty($filtros['search'])) {
            $term = trim((string) $filtros['search']);
            $query->where(function ($q) use ($term): void {
                $q->where('inventario.codigo', 'like', "%{$term}%")
                    ->orWhere('inventario.num_serie', 'like', "%{$term}%")
                    ->orWhere('inventario.modelo', 'like', "%{$term}%")
                    ->orWhere('inventario.subtipo', 'like', "%{$term}%")
                    ->orWhere('inventario.motivo_baja', 'like', "%{$term}%")
                    ->orWhere('inventario.estado', 'like', "%{$term}%")
                    ->orWhereHas('material', fn ($mq) => $mq->where('nombre', 'like', "%{$term}%"))
                    ->orWhereHas('area', fn ($aq) => $aq->where('nombre', 'like', "%{$term}%"))
                    ->orWhereHas('departamento', fn ($dq) => $dq->where('nombre', 'like', "%{$term}%"))
                    ->orWhereHas('proveedor', fn ($pq) => $pq->where('nombre_empresa', 'like', "%{$term}%"));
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

    /**
     * Normaliza filtros y genera una cache key con versión, scope rol/usuario y fecha actual (PK-07).
     *
     * @return array{0: array<string, string>, 1: string}
     */
    public static function construirFiltrosYCacheKey(string $canonical, array $filtros = []): array
    {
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
        $ver = SigemReportExporter::cacheVersion();
        $user = auth()->user();
        $scope = (! $user || $user->esAdmin()) ? 'admin' : ('ss_' . $user->id);
        $hoy = now()->toDateString();

        return [$filtrosNorm, "sigem_rep_v{$ver}_{$scope}_{$hoy}_{$canonical}_" . md5(json_encode($filtrosNorm))];
    }

    /**
     * Conteo SQL ligero sin hidratar filas completas para mostrar "Mostrando X de Y" (PK-12).
     */
    public static function countReportSinFiltros(string $canonical): int
    {
        $ver = SigemReportExporter::cacheVersion();
        $user = auth()->user();
        $scope = (! $user || $user->esAdmin()) ? 'admin' : ('ss_' . $user->id);
        $hoy = now()->toDateString();
        $cacheKey = "sigem_rep_cnt_v{$ver}_{$scope}_{$hoy}_{$canonical}";

        return (int) Cache::remember($cacheKey, SigemReportExporter::CACHE_TTL_SECONDS, static function () use ($canonical, $user): int {
            $excluidos = [
                EstadoInventario::DadoDeBaja->value,
                EstadoInventario::DevueltoAProveedor->value,
            ];

            return match ($canonical) {
                'inventario_general' => Inventario::count(),
                'historico_bajas' => Inventario::where('estado', EstadoInventario::DadoDeBaja->value)->count(),
                'historico_general' => min(500, \App\Models\HistorialEstado::count()),
                'rentas_equipos', 'rent_seguimiento' => Inventario::where('tipo_propiedad', 'Rentado')
                    ->whereNotIn('estado', $excluidos)
                    ->count(),
                'mantenimiento_en_curso' => \App\Models\Mantenimiento::whereIn('estado', \App\Enums\EstadoMantenimiento::activos())->count(),
                'mantenimiento_historial_equipo' => min(200, \App\Models\Mantenimiento::count()),
                'estadisticas_sin_asignar' => Inventario::where('estado', 'Disponible')
                    ->where(fn ($q) => $q->whereNull('departamento_id')->orWhereNull('area_id'))
                    ->count(),
                'estadisticas_antiguos' => min(20, Inventario::count()),
                'estadisticas_propio_vs_rentado' => 2,
                'estadisticas_resumen_general' => 1,
                default => count(SigemReportExporter::getReportData($canonical, [])['rows'] ?? []),
            };
        });
    }

    public static function resolverReceptorNombre(?Inventario $inv, ?array $receptoresMap = null): string
    {
        if (! $inv) {
            return '—';
        }

        $idReceptor = $inv->id_receptor;
        if ($idReceptor !== null) {
            $mapa = $receptoresMap ?? self::getReceptoresMap();
            if (isset($mapa[$idReceptor]) && $mapa[$idReceptor] !== '') {
                return $mapa[$idReceptor];
            }
        }

        $specs = is_array($inv->especificaciones) ? $inv->especificaciones : [];
        $fallback = trim((string) ($specs['receptor_nombre'] ?? ''));

        return $fallback !== '' ? $fallback : '—';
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
