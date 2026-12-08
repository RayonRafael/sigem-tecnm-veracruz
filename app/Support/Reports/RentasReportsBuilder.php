<?php

namespace App\Support\Reports;

use App\Enums\EstadoInventario;
use App\Models\Inventario;
use App\Models\Proveedor;
use App\Support\SigemReportExporter;
use Carbon\Carbon;

class RentasReportsBuilder
{
    /** Estados inactivos que no deben contarse en reportes de rentas activas. */
    private const ESTADOS_EXCLUIDOS = [
        EstadoInventario::DadoDeBaja->value,
        EstadoInventario::DevueltoAProveedor->value,
    ];

    public function getDatos(string $reporteId, array $filtros = []): array
    {
        return match ($reporteId) {
            'rentas_equipos' => $this->rentasEquipos($filtros),
            'rentas_proximas_vencer' => $this->rentasProximasVencer($filtros),
            'rentas_vencidas' => $this->rentasVencidas($filtros),
            'rentas_gasto_mensual' => $this->rentasGastoMensual($filtros),
            'rentas_por_proveedor' => $this->rentasPorProveedor($filtros),
            'rent_seguimiento' => $this->rentSeguimiento($filtros),
            default => [],
        };
    }

    protected function coincideEstadoRenta(Inventario $inv, array $filtros): bool
    {
        $estadoFiltro = trim((string) ($filtros['estado'] ?? ''));
        if ($estadoFiltro === '' || ! in_array($estadoFiltro, ['Vigente', 'Por vencer', 'Vencida'], true)) {
            return true;
        }

        return ($inv->renta_estado ?? 'Vigente') === $estadoFiltro;
    }

    protected function rentasEquipos(array $filtros): array
    {
        $rows = [];
        $deptosMap = SigemReportExporter::getDepartamentosMap();
        $q = Inventario::where('tipo_propiedad', 'Rentado')
            ->whereNotIn('estado', self::ESTADOS_EXCLUIDOS)
            ->with(['material', 'proveedor', 'area']);
        SigemReportExporter::aplicarFiltrosInventario($q, $filtros);

        foreach ($q->get() as $inv) {
            if (! $this->coincideEstadoRenta($inv, $filtros)) {
                continue;
            }
            $ini = $inv->fecha_inicio_renta?->format('d/m/Y')
                ?? ($inv->especificaciones['fecha_inicio_renta'] ?? SigemReportExporter::resolverFechaRegistro($inv));
            $fin = $inv->renta_fecha_fin?->format('d/m/Y') ?? '—';

            $rows[] = [
                $inv->codigo ?: ('#' . $inv->id_inventario),
                $inv->material?->nombre ?? $inv->subtipo ?? 'Equipo',
                $inv->proveedor?->nombre_empresa ?? 'Sin proveedor',
                SigemReportExporter::resolverAreaNombre($inv),
                SigemReportExporter::resolverDeptoNombre($inv, $deptosMap),
                SigemReportExporter::resolverReceptorNombre($inv),
                $ini,
                SigemReportExporter::resolverHoraRegistro($inv),
                $fin,
                SigemReportExporter::resolverTipoPropiedad($inv),
            ];
        }

        return $rows;
    }

    protected function rentasProximasVencer(array $filtros = []): array
    {
        $rows = [];
        $deptosMap = SigemReportExporter::getDepartamentosMap();
        $hoy = Carbon::now()->startOfDay();
        $limite = $hoy->copy()->addMonths(6)->endOfDay();

        $q = Inventario::where('tipo_propiedad', 'Rentado')
            ->whereNotIn('estado', self::ESTADOS_EXCLUIDOS)
            ->with(['material', 'proveedor', 'area']);
        SigemReportExporter::aplicarFiltrosInventario($q, $filtros);
        $rentados = $q->get();
        foreach ($rentados as $inv) {
            $fechaFin = $inv->renta_fecha_fin;
            if ($fechaFin && $fechaFin->gte($hoy) && $fechaFin->lte($limite)) {
                $diasRestantes = (int) $hoy->diffInDays($fechaFin, false);
                $rows[] = [
                    $inv->codigo ?: ('#' . $inv->id_inventario),
                    $inv->material?->nombre ?? $inv->subtipo ?? 'Equipo',
                    $inv->proveedor?->nombre_empresa ?? 'Sin proveedor',
                    $fechaFin->format('d/m/Y'),
                    max(0, $diasRestantes) . ' días',
                    SigemReportExporter::resolverAreaNombre($inv),
                    SigemReportExporter::resolverDeptoNombre($inv, $deptosMap),
                    SigemReportExporter::resolverReceptorNombre($inv),
                    SigemReportExporter::resolverFechaRegistro($inv),
                    SigemReportExporter::resolverHoraRegistro($inv),
                    SigemReportExporter::resolverTipoPropiedad($inv),
                ];
            }
        }

        return $rows;
    }

    protected function rentasVencidas(array $filtros = []): array
    {
        $rows = [];
        $deptosMap = SigemReportExporter::getDepartamentosMap();
        $hoy = Carbon::now()->startOfDay();
        $q = Inventario::where('tipo_propiedad', 'Rentado')
            ->whereNotIn('estado', self::ESTADOS_EXCLUIDOS)
            ->with(['material', 'proveedor', 'area']);
        SigemReportExporter::aplicarFiltrosInventario($q, $filtros);
        $rentados = $q->get();

        foreach ($rentados as $inv) {
            $fechaFin = $inv->renta_fecha_fin;
            if ($fechaFin && $fechaFin->lt($hoy)) {
                $diasVencida = (int) $fechaFin->diffInDays($hoy);
                $rows[] = [
                    $inv->codigo ?: ('#' . $inv->id_inventario),
                    $inv->material?->nombre ?? $inv->subtipo ?? 'Equipo',
                    $inv->proveedor?->nombre_empresa ?? 'Sin proveedor',
                    SigemReportExporter::resolverAreaNombre($inv),
                    SigemReportExporter::resolverDeptoNombre($inv, $deptosMap),
                    SigemReportExporter::resolverReceptorNombre($inv),
                    SigemReportExporter::resolverFechaRegistro($inv),
                    SigemReportExporter::resolverHoraRegistro($inv),
                    $fechaFin->format('d/m/Y'),
                    $diasVencida . ' días vencida',
                    SigemReportExporter::resolverTipoPropiedad($inv),
                ];
            }
        }

        return $rows;
    }

    protected function rentasGastoMensual(array $filtros = []): array
    {
        $rows = [];
        $q = Inventario::where('tipo_propiedad', 'Rentado')
            ->whereNotIn('estado', self::ESTADOS_EXCLUIDOS);
        SigemReportExporter::aplicarFiltrosInventario($q, $filtros);
        $rentados = $q->get();
        $agrupados = $rentados->groupBy(function ($inv) {
            $fecha = $inv->fecha_inicio_renta ?? $inv->created_at ?? Carbon::now();

            return Carbon::parse($fecha)->format('Y-m');
        })->sortKeysDesc();

        $mesesNombres = [
            '01' => 'Enero', '02' => 'Febrero', '03' => 'Marzo', '04' => 'Abril',
            '05' => 'Mayo', '06' => 'Junio', '07' => 'Julio', '08' => 'Agosto',
            '09' => 'Septiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre',
        ];

        foreach ($agrupados as $ym => $grupo) {
            [$anio, $mesNum] = explode('-', $ym);
            $mesTexto = ($mesesNombres[$mesNum] ?? $mesNum) . ' ' . $anio;
            $cant = $grupo->count();
            $costoTotal = 0.0;
            $tieneCostoRegistrado = false;
            foreach ($grupo as $item) {
                $costoRaw = $item->especificaciones['costo_renta'] ?? null;
                if ($costoRaw !== null && is_numeric($costoRaw)) {
                    $costoTotal += (float) $costoRaw;
                    $tieneCostoRegistrado = true;
                }
            }

            $rows[] = [
                $mesTexto,
                $cant,
                $tieneCostoRegistrado ? ('$' . number_format($costoTotal, 2) . ' MXN') : 'No registrado',
            ];
        }

        return $rows;
    }

    protected function rentasPorProveedor(array $filtros = []): array
    {
        $rows = [];
        $q = Inventario::query()
            ->join('proveedores', 'inventario.id_proveedor', '=', 'proveedores.id_proveedor')
            ->whereNull('proveedores.deleted_at')
            ->where('inventario.tipo_propiedad', 'Rentado')
            ->whereNotIn('inventario.estado', self::ESTADOS_EXCLUIDOS);
        SigemReportExporter::aplicarFiltrosInventario($q, $filtros);
        $agrupados = $q
            ->selectRaw('
                proveedores.nombre_empresa as proveedor,
                COUNT(*) as cant,
                MIN(COALESCE(inventario.fecha_inicio_renta, inventario.fecha_registro)) as min_fecha,
                MAX(COALESCE(inventario.fecha_inicio_renta, inventario.fecha_registro)) as max_fecha
            ')
            ->groupBy('proveedores.id_proveedor', 'proveedores.nombre_empresa')
            ->orderByDesc('cant')
            ->get();

        foreach ($agrupados as $item) {
            $rows[] = [
                $item->proveedor,
                (int) $item->cant,
                $item->min_fecha ? Carbon::parse($item->min_fecha)->format('d/m/Y') : '—',
                $item->max_fecha ? Carbon::parse($item->max_fecha)->format('d/m/Y') : '—',
            ];
        }

        return $rows;
    }

    protected function rentSeguimiento(array $filtros): array
    {
        $deptosMap = SigemReportExporter::getDepartamentosMap();
        $q = Inventario::where('tipo_propiedad', 'Rentado')
            ->whereNotIn('estado', self::ESTADOS_EXCLUIDOS)
            ->with(['material', 'proveedor', 'area']);
        SigemReportExporter::aplicarFiltrosInventario($q, $filtros);

        $items = [];
        foreach ($q->get() as $inv) {
            if (! $this->coincideEstadoRenta($inv, $filtros)) {
                continue;
            }
            $estado = $inv->renta_estado ?? 'Vigente';
            $dias = $inv->renta_dias_restantes;
            $prioridad = match ($estado) {
                'Vencida' => 0,
                'Por vencer' => 1,
                default => 2,
            };
            $badgeTexto = match ($estado) {
                'Vencida' => '🔴 Vencida',
                'Por vencer' => '🟡 Por vencer',
                default => '🟢 Vigente',
            };

            $items[] = [
                'prioridad' => $prioridad,
                'dias_sort' => $dias ?? PHP_INT_MAX,
                'row' => [
                    $inv->codigo ?: ('#' . $inv->id_inventario),
                    $inv->material?->nombre ?? $inv->subtipo ?? 'Equipo',
                    $inv->proveedor?->nombre_empresa ?? 'Sin proveedor',
                    $inv->fecha_registro ? $inv->fecha_registro->format('d/m/Y') : '—',
                    $inv->renta_fecha_fin ? $inv->renta_fecha_fin->format('d/m/Y') : '—',
                    $dias !== null ? ($dias . ' días') : '—',
                    $badgeTexto,
                    SigemReportExporter::resolverAreaNombre($inv),
                    SigemReportExporter::resolverDeptoNombre($inv, $deptosMap),
                    SigemReportExporter::resolverReceptorNombre($inv),
                    SigemReportExporter::resolverHoraRegistro($inv),
                    SigemReportExporter::resolverTipoPropiedad($inv),
                ],
            ];
        }

        usort($items, function (array $a, array $b): int {
            if ($a['prioridad'] !== $b['prioridad']) {
                return $a['prioridad'] <=> $b['prioridad'];
            }

            return $a['dias_sort'] <=> $b['dias_sort'];
        });

        return array_column($items, 'row');
    }
}
