<?php

namespace App\Support\Reports;

use App\Enums\EstadoInventario;
use App\Models\Inventario;
use Carbon\Carbon;

/**
 * Helper de filtros compartidos y resolución de campos de fila para reportes de inventario.
 */
class SigemReportRowResolver
{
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
