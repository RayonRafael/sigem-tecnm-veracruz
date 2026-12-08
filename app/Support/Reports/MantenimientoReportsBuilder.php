<?php

namespace App\Support\Reports;

use App\Enums\EstadoMantenimiento;
use App\Models\Mantenimiento;
use App\Support\SigemReportExporter;
use Carbon\Carbon;

class MantenimientoReportsBuilder
{
    public function getDatos(string $reporteId, array $filtros = []): array
    {
        return match ($reporteId) {
            'mantenimiento_depto_pide_mas' => $this->mantenimientoDeptoPideMas($filtros),
            'mantenimiento_tipo_mas_frecuente' => $this->mantenimientoTipoMasFrecuente(),
            'mantenimiento_por_mes' => $this->mantenimientoPorMes($filtros),
            'mantenimiento_en_curso' => $this->mantenimientoEnCurso(),
            'mantenimiento_tiempo_promedio' => $this->mantenimientoTiempoPromedio(),
            'mantenimiento_historial_equipo' => $this->mantenimientoHistorialEquipo($filtros),
            default => [],
        };
    }

    protected function mantenimientoDeptoPideMas(array $filtros): array
    {
        $mantQ = Mantenimiento::query()
            ->leftJoin('inventario', 'mantenimiento.id_inventario', '=', 'inventario.id_inventario')
            ->leftJoin('departamento as d_direct', 'inventario.departamento_id', '=', 'd_direct.id_departamento')
            ->leftJoin('area', 'inventario.area_id', '=', 'area.id_area')
            ->leftJoin('departamento as d_area', 'area.id_departamento', '=', 'd_area.id_departamento');

        if (! empty($filtros['fecha_desde'])) {
            $mantQ->where('mantenimiento.fecha_solicitud', '>=', Carbon::parse($filtros['fecha_desde'])->startOfDay());
        }
        if (! empty($filtros['fecha_hasta'])) {
            $mantQ->where('mantenimiento.fecha_solicitud', '<=', Carbon::parse($filtros['fecha_hasta'])->endOfDay());
        }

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

    protected function mantenimientoTipoMasFrecuente(): array
    {
        $rows = Mantenimiento::query()
            ->leftJoin('inventario', 'mantenimiento.id_inventario', '=', 'inventario.id_inventario')
            ->leftJoin('material', 'inventario.id_producto', '=', 'material.id_producto')
            ->leftJoin('tipo_material', 'material.id_tipodematerial', '=', 'tipo_material.id_tipodematerial')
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
        $mantQ = Mantenimiento::query()->select(['id_mantenimiento', 'fecha_solicitud'])->whereNotNull('fecha_solicitud');
        if (! empty($filtros['fecha_desde'])) {
            $mantQ->where('fecha_solicitud', '>=', Carbon::parse($filtros['fecha_desde'])->startOfDay());
        }
        if (! empty($filtros['fecha_hasta'])) {
            $mantQ->where('fecha_solicitud', '<=', Carbon::parse($filtros['fecha_hasta'])->endOfDay());
        }
        $mants = $mantQ->get();

        $agrupados = $mants->groupBy(fn ($m) => Carbon::parse($m->fecha_solicitud)->format('Y-m'))->sortKeysDesc();

        $mesesNombres = [
            '01' => 'Enero', '02' => 'Febrero', '03' => 'Marzo', '04' => 'Abril',
            '05' => 'Mayo', '06' => 'Junio', '07' => 'Julio', '08' => 'Agosto',
            '09' => 'Septiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre',
        ];

        foreach ($agrupados as $ym => $grupo) {
            [$anio, $mesNum] = explode('-', $ym);
            $mesTexto = $mesesNombres[$mesNum] ?? $mesNum;
            $rows[] = [$mesTexto, $anio, $grupo->count()];
        }

        return $rows;
    }

    protected function mantenimientoEnCurso(): array
    {
        $rows = [];
        $deptosMap = SigemReportExporter::getDepartamentosMap();
        $mants = Mantenimiento::with(['inventario.material', 'inventario.departamento', 'inventario.area.departamento'])
            ->whereIn('estado', EstadoMantenimiento::activos())
            ->get();

        foreach ($mants as $m) {
            $inv = $m->inventario;
            $horaMant = $m->created_at ? $m->created_at->format('H:i') : SigemReportExporter::resolverHoraRegistro($inv);
            $rows[] = [
                $inv?->codigo ?: ('#' . $inv?->id_inventario),
                $inv?->material?->nombre ?? $inv?->subtipo ?? 'Equipo',
                SigemReportExporter::resolverAreaNombre($inv),
                SigemReportExporter::resolverDeptoNombre($inv, $deptosMap),
                SigemReportExporter::resolverReceptorNombre($inv),
                $m->fecha_solicitud ? Carbon::parse($m->fecha_solicitud)->format('d/m/Y') : '—',
                $horaMant,
                SigemReportExporter::resolverTipoPropiedad($inv),
            ];
        }

        return $rows;
    }

    protected function mantenimientoTiempoPromedio(): array
    {
        $rows = [];
        $mants = Mantenimiento::with(['inventario.material.tipo'])
            ->where('estado', 'Completado')
            ->whereNotNull('fecha_solicitud')
            ->whereNotNull('fecha_fin')
            ->get();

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
        $mants = Mantenimiento::with(['inventario.material', 'inventario.area'])->orderBy('fecha_solicitud', 'desc');
        if (! empty($filtros['fecha_desde'])) {
            $mants->where('fecha_solicitud', '>=', $filtros['fecha_desde']);
        }
        if (! empty($filtros['fecha_hasta'])) {
            $mants->where('fecha_solicitud', '<=', $filtros['fecha_hasta']);
        }

        foreach ($mants->limit(200)->get() as $m) {
            $inv = $m->inventario;
            $horaMant = $m->created_at ? $m->created_at->format('H:i') : SigemReportExporter::resolverHoraRegistro($inv);
            $rows[] = [
                $inv?->codigo ?: ('#' . $inv?->id_inventario),
                $inv?->material?->nombre ?? $inv?->subtipo ?? 'Equipo',
                SigemReportExporter::resolverAreaNombre($inv),
                SigemReportExporter::resolverDeptoNombre($inv, $deptosMap),
                SigemReportExporter::resolverReceptorNombre($inv),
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
