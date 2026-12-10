<?php

namespace App\Support\Reports;

use App\Enums\EstadoMantenimiento;
use App\Enums\TipoMantenimiento;
use App\Models\Mantenimiento;
use App\Support\SigemReportExporter;
use Carbon\Carbon;

class MantenimientoReportsBuilder
{
    public function getDatos(string $reporteId, array $filtros = []): array
    {
        return match ($reporteId) {
            'mantenimiento_depto_pide_mas' => $this->mantenimientoDeptoPideMas($filtros),
            'mantenimiento_tipo_mas_frecuente' => $this->mantenimientoTipoMasFrecuente($filtros),
            'mantenimiento_por_mes' => $this->mantenimientoPorMes($filtros),
            'mantenimiento_en_curso' => $this->mantenimientoEnCurso($filtros),
            'mantenimiento_tiempo_promedio' => $this->mantenimientoTiempoPromedio($filtros),
            'mantenimiento_historial_equipo' => $this->mantenimientoHistorialEquipo($filtros),
            default => [],
        };
    }

    /**
     * Aplica filtros PHP/SQL comunes a consultas de la tabla `mantenimiento`.
     */
    protected function aplicarFiltrosMantenimiento($query, array $filtros, bool $usaJoinInventario = false): void
    {
        if (! empty($filtros['fecha_desde'])) {
            $query->where('mantenimiento.fecha_solicitud', '>=', Carbon::parse($filtros['fecha_desde'])->startOfDay());
        }
        if (! empty($filtros['fecha_hasta'])) {
            $query->where('mantenimiento.fecha_solicitud', '<=', Carbon::parse($filtros['fecha_hasta'])->endOfDay());
        }
        if (! empty($filtros['estado'])) {
            $estadoNorm = EstadoMantenimiento::normalize((string) $filtros['estado']);
            if ($estadoNorm !== null && EstadoMantenimiento::tryFrom($estadoNorm) !== null) {
                $query->where('mantenimiento.estado', $estadoNorm);
            }
        }
        if (! empty($filtros['tipo']) && in_array((string) $filtros['tipo'], TipoMantenimiento::values(), true)) {
            $query->where('mantenimiento.tipo_mantenimiento', (string) $filtros['tipo']);
        }
        if (! empty($filtros['departamento_id']) && strtoupper((string) $filtros['departamento_id']) !== 'TODOS') {
            $deptoId = (int) $filtros['departamento_id'];
            if ($usaJoinInventario) {
                $query->where(function ($q) use ($deptoId): void {
                    $q->where('inventario.departamento_id', $deptoId)
                        ->orWhere('area.id_departamento', $deptoId);
                });
            } else {
                $query->whereHas('inventario', function ($inv) use ($deptoId): void {
                    $inv->where('departamento_id', $deptoId)
                        ->orWhereHas('area', fn ($aq) => $aq->where('id_departamento', $deptoId));
                });
            }
        }
        if (! empty($filtros['area_id']) && strtoupper((string) $filtros['area_id']) !== 'TODAS') {
            $areaId = (int) $filtros['area_id'];
            if ($usaJoinInventario) {
                $query->where('inventario.area_id', $areaId);
            } else {
                $query->whereHas('inventario', fn ($inv) => $inv->where('area_id', $areaId));
            }
        }
        if (! empty($filtros['tipo_propiedad']) && in_array((string) $filtros['tipo_propiedad'], ['Propio', 'Rentado'], true)) {
            $prop = (string) $filtros['tipo_propiedad'];
            if ($usaJoinInventario) {
                $query->where('inventario.tipo_propiedad', $prop);
            } else {
                $query->whereHas('inventario', fn ($inv) => $inv->where('tipo_propiedad', $prop));
            }
        }
        if (! empty($filtros['search'])) {
            $term = trim((string) $filtros['search']);
            $query->where(function ($q) use ($term): void {
                $q->where('mantenimiento.nombre_tecnico', 'like', "%{$term}%")
                    ->orWhere('mantenimiento.descripcion_falla', 'like', "%{$term}%")
                    ->orWhere('mantenimiento.tipo_mantenimiento', 'like', "%{$term}%")
                    ->orWhere('mantenimiento.estado', 'like', "%{$term}%")
                    ->orWhereHas('inventario', function ($inv) use ($term): void {
                        $inv->where('codigo', 'like', "%{$term}%")
                            ->orWhere('num_serie', 'like', "%{$term}%")
                            ->orWhereHas('material', fn ($mq) => $mq->where('nombre', 'like', "%{$term}%"))
                            ->orWhereHas('area', fn ($aq) => $aq->where('nombre', 'like', "%{$term}%"));
                    });
            });
        }
    }

    protected function mantenimientoDeptoPideMas(array $filtros): array
    {
        $mantQ = Mantenimiento::query()
            ->leftJoin('inventario', 'mantenimiento.id_inventario', '=', 'inventario.id_inventario')
            ->leftJoin('departamento as d_direct', 'inventario.departamento_id', '=', 'd_direct.id_departamento')
            ->leftJoin('area', 'inventario.area_id', '=', 'area.id_area')
            ->leftJoin('departamento as d_area', 'area.id_departamento', '=', 'd_area.id_departamento');

        $this->aplicarFiltrosMantenimiento($mantQ, $filtros, true);

        $rows = $mantQ
            ->selectRaw("
                COALESCE(d_direct.nombre, d_area.nombre, 'Sin depto') as depto_nombre,
                COUNT(*) as total,
                SUM(CASE WHEN mantenimiento.estado = 'Completado' THEN 1 ELSE 0 END) as completadas
            ")
            ->groupByRaw("COALESCE(d_direct.nombre, d_area.nombre, 'Sin depto')")
            ->orderByDesc('total')
            ->get();

        $datos = [];
        foreach ($rows as $row) {
            $total = (int) $row->total;
            $completadas = (int) ($row->completadas ?? 0);
            $datos[] = [$row->depto_nombre, $total, $completadas, $total - $completadas];
        }

        return $datos;
    }

    protected function mantenimientoTipoMasFrecuente(array $filtros = []): array
    {
        $q = Mantenimiento::query()
            ->leftJoin('inventario', 'mantenimiento.id_inventario', '=', 'inventario.id_inventario')
            ->leftJoin('area', 'inventario.area_id', '=', 'area.id_area')
            ->leftJoin('material', 'inventario.id_producto', '=', 'material.id_producto')
            ->leftJoin('tipo_material', 'material.id_tipodematerial', '=', 'tipo_material.id_tipodematerial');
        $this->aplicarFiltrosMantenimiento($q, $filtros, true);
        $rows = $q
            ->selectRaw("
                COALESCE(tipo_material.nombre, inventario.subtipo, 'General') as tipo_nombre,
                COUNT(*) as total
            ")
            ->groupByRaw("COALESCE(tipo_material.nombre, inventario.subtipo, 'General')")
            ->orderByDesc('total')
            ->get();

        $totalMants = (int) $rows->sum('total');

        $datos = [];
        foreach ($rows as $row) {
            $cant = (int) $row->total;
            $frecuencia = $totalMants > 0 ? round(($cant / $totalMants) * 100, 1) . '%' : '0%';
            $datos[] = [$row->tipo_nombre, $cant, $frecuencia];
        }

        return $datos;
    }

    protected function mantenimientoPorMes(array $filtros): array
    {
        $rows = [];
        $driver = \Illuminate\Support\Facades\DB::connection()->getDriverName();
        $ymExpr = $driver === 'sqlite'
            ? "strftime('%Y-%m', mantenimiento.fecha_solicitud)"
            : "DATE_FORMAT(mantenimiento.fecha_solicitud, '%Y-%m')";

        // PK-13: Agrupación mensual en SQL con GROUP BY
        $mantQ = Mantenimiento::query()->whereNotNull('mantenimiento.fecha_solicitud');
        $this->aplicarFiltrosMantenimiento($mantQ, $filtros);
        $agrupados = $mantQ
            ->selectRaw("{$ymExpr} as ym, COUNT(*) as total")
            ->groupByRaw($ymExpr)
            ->orderByDesc('ym')
            ->get();

        $mesesNombres = [
            '01' => 'Enero', '02' => 'Febrero', '03' => 'Marzo', '04' => 'Abril',
            '05' => 'Mayo', '06' => 'Junio', '07' => 'Julio', '08' => 'Agosto',
            '09' => 'Septiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre',
        ];

        foreach ($agrupados as $grupo) {
            $ym = (string) ($grupo->ym ?? '');
            if (! str_contains($ym, '-')) {
                continue;
            }
            [$anio, $mesNum] = explode('-', $ym);
            $mesTexto = $mesesNombres[$mesNum] ?? $mesNum;
            $rows[] = [$mesTexto, $anio, (int) $grupo->total];
        }

        return $rows;
    }

    protected function mantenimientoEnCurso(array $filtros = []): array
    {
        $rows = [];
        $deptosMap = SigemReportExporter::getDepartamentosMap();
        $receptoresMap = SigemReportExporter::getReceptoresMap();
        $mantsQ = Mantenimiento::with(['inventario.material', 'inventario.departamento', 'inventario.area.departamento'])
            ->whereIn('estado', EstadoMantenimiento::activos());
        $this->aplicarFiltrosMantenimiento($mantsQ, $filtros);
        $mants = $mantsQ->get();

        foreach ($mants as $m) {
            $inv = $m->inventario;
            $horaMant = $m->created_at ? $m->created_at->format('H:i') : SigemReportExporter::resolverHoraRegistro($inv);
            $rows[] = [
                $inv?->codigo ?: ('#' . $inv?->id_inventario),
                $inv?->material?->nombre ?? $inv?->subtipo ?? 'Equipo',
                SigemReportExporter::resolverAreaNombre($inv),
                SigemReportExporter::resolverDeptoNombre($inv, $deptosMap),
                SigemReportExporter::resolverReceptorNombre($inv, $receptoresMap),
                $m->fecha_solicitud ? Carbon::parse($m->fecha_solicitud)->format('d/m/Y') : '—',
                $horaMant,
                SigemReportExporter::resolverTipoPropiedad($inv),
            ];
        }

        return $rows;
    }

    protected function mantenimientoTiempoPromedio(array $filtros = []): array
    {
        $rows = [];
        $mantsQ = Mantenimiento::with(['inventario.material.tipo'])
            ->where('estado', 'Completado')
            ->whereNotNull('fecha_solicitud')
            ->whereNotNull('fecha_fin');
        $this->aplicarFiltrosMantenimiento($mantsQ, $filtros);
        $mants = $mantsQ->get();

        $agrupados = $mants->groupBy(fn ($m) => $m->inventario?->material?->tipo?->nombre ?? $m->tipo_mantenimiento ?? 'General');

        foreach ($agrupados as $tipoNom => $grupo) {
            $diasArr = [];
            foreach ($grupo as $m) {
                $ini = Carbon::parse($m->fecha_solicitud);
                $fin = Carbon::parse($m->fecha_fin);
                $diasArr[] = max(0, $ini->diffInDays($fin));
            }

            if (! empty($diasArr)) {
                $promedio = round(array_sum($diasArr) / count($diasArr), 1);
                $rows[] = [$tipoNom, $promedio . ' días', min($diasArr) . ' días', max($diasArr) . ' días'];
            }
        }

        return $rows;
    }

    protected function mantenimientoHistorialEquipo(array $filtros): array
    {
        $rows = [];
        $deptosMap = SigemReportExporter::getDepartamentosMap();
        $receptoresMap = SigemReportExporter::getReceptoresMap();
        $mants = Mantenimiento::with(['inventario.material', 'inventario.area'])->orderBy('fecha_solicitud', 'desc');
        $this->aplicarFiltrosMantenimiento($mants, $filtros);

        foreach ($mants->limit(200)->get() as $m) {
            $inv = $m->inventario;
            $horaMant = $m->created_at ? $m->created_at->format('H:i') : SigemReportExporter::resolverHoraRegistro($inv);
            $rows[] = [
                $inv?->codigo ?: ('#' . $inv?->id_inventario),
                $inv?->material?->nombre ?? $inv?->subtipo ?? 'Equipo',
                SigemReportExporter::resolverAreaNombre($inv),
                SigemReportExporter::resolverDeptoNombre($inv, $deptosMap),
                SigemReportExporter::resolverReceptorNombre($inv, $receptoresMap),
                $m->fecha_solicitud ? Carbon::parse($m->fecha_solicitud)->format('d/m/Y') : '—',
                $horaMant,
                SigemReportExporter::resolverTipoPropiedad($inv),
                $m->tipo_servicio ?? $m->tipo_mantenimiento ?? 'Correctivo',
                $m->estado ?? 'Pendiente',
            ];
        }

        return $rows;
    }
}
