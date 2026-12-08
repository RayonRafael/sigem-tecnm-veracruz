<?php

namespace App\Support\Reports\Legacy;

use App\Enums\EstadoInventario;
use App\Models\Area;
use App\Models\Inventario;
use App\Models\TipoMaterial;
use App\Support\SigemLegacyReportBuilder;

/**
 * Reportes principales legacy de Inventario por categoría y Equipos por área (COD-02).
 */
class LegacyInventarioReportsBuilder
{
    public static function inventarioCategoria(string $fecha, string $formato, array $filtros = []): array
    {
        $tiposQ = TipoMaterial::orderBy('nombre');
        if (! empty($filtros['search'])) {
            $term = trim((string) $filtros['search']);
            $tiposQ->where('nombre', 'like', "%{$term}%");
        }
        $tipos = $tiposQ->get();

        $statsQ = Inventario::query()
            ->join('material', 'inventario.id_producto', '=', 'material.id_producto')
            ->selectRaw("
                material.id_tipodematerial as tipo_id,
                COUNT(*) as total,
                SUM(CASE WHEN inventario.tipo_propiedad = 'Propio' THEN 1 ELSE 0 END) as propios,
                SUM(CASE WHEN inventario.tipo_propiedad = 'Rentado' THEN 1 ELSE 0 END) as rentados,
                SUM(CASE WHEN inventario.estado = 'Disponible' THEN 1 ELSE 0 END) as disponibles,
                SUM(CASE WHEN inventario.estado = 'Asignado' THEN 1 ELSE 0 END) as asignados,
                SUM(CASE WHEN inventario.estado = 'En Mantenimiento' THEN 1 ELSE 0 END) as mantenimiento,
                SUM(CASE WHEN inventario.estado = 'Reasignado' THEN 1 ELSE 0 END) as reasignados,
                SUM(CASE WHEN inventario.estado IN ('Dañado', 'Dado de baja', 'Solicitud de baja') THEN 1 ELSE 0 END) as danados_baja,
                SUM(CASE WHEN inventario.estado IN ('Solicitud de baja', 'Dañado', 'Dado de baja') OR inventario.estado_registro = 'Rechazado' THEN 1 ELSE 0 END) as solicitud_baja
            ")
            ->groupBy('material.id_tipodematerial');

        if (! empty($filtros['departamento_id'])) {
            $deptoId = (int) $filtros['departamento_id'];
            $statsQ->where(function ($q) use ($deptoId): void {
                $q->where('inventario.departamento_id', $deptoId)
                    ->orWhereHas('area', fn ($aq) => $aq->where('id_departamento', $deptoId));
            });
        }
        if (! empty($filtros['area_id'])) {
            $statsQ->where('inventario.area_id', (int) $filtros['area_id']);
        }
        if (! empty($filtros['estado'])) {
            $estadoNorm = EstadoInventario::normalize((string) $filtros['estado']);
            if ($estadoNorm !== null && EstadoInventario::tryFrom($estadoNorm) !== null) {
                $statsQ->where('inventario.estado', $estadoNorm);
            }
        }

        $stats = $statsQ
            ->get()
            ->keyBy('tipo_id');

        $rows = [];

        if ($formato === 'csv') {
            foreach ($tipos as $tipo) {
                $st = $stats->get($tipo->id_tipodematerial);
                $total = (int) ($st->total ?? 0);
                if ($total === 0) {
                    continue;
                }

                $rows[] = [
                    'categoria' => (string) $tipo->nombre,
                    'total' => (string) $total,
                    'propio' => (string) (int) $st->propios,
                    'renta' => (string) (int) $st->rentados,
                    'disponibles' => (string) (int) $st->disponibles,
                    'asignados' => (string) (int) $st->asignados,
                    'mantenimiento' => (string) (int) $st->mantenimiento,
                    'danados' => (string) (int) $st->danados_baja,
                ];
            }

            return [
                'id' => 'inventario_categoria',
                'emoji' => '📦',
                'titulo' => 'Inventario por categoría',
                'fecha' => $fecha,
                'headers' => ['Categoría / Tipo', 'Total', 'Propio', 'Renta', 'Disponibles', 'Asignados', 'En Mantenimiento', 'Dañados / Baja'],
                'rows' => $rows,
            ];
        }

        foreach ($tipos as $tipo) {
            $st = $stats->get($tipo->id_tipodematerial);
            $total = (int) ($st->total ?? 0);
            if ($total === 0) {
                continue;
            }

            $disp = (int) $st->disponibles;
            $mantto = (int) $st->mantenimiento;
            $asig = (int) $st->asignados;
            $cambio = (int) $st->reasignados;
            $baja = (int) $st->solicitud_baja;
            $propios = (int) $st->propios;
            $rentados = (int) $st->rentados;

            if ($formato === 'xlsx') {
                $rows[] = [
                    'categoria' => $tipo->nombre,
                    'total' => $total,
                    'propio' => $propios,
                    'rentado' => $rentados,
                    'disponible' => $disp,
                    'en_mantto' => $mantto,
                    'asignado' => $asig,
                    'cambio_area' => $cambio,
                    'solicitud_baja' => $baja,
                ];
            } else {
                $rows[] = [
                    'categoria' => '<strong>' . e($tipo->nombre) . '</strong>',
                    'total' => '<span class="sigem-td-folio">' . $total . '</span>',
                    'propio' => SigemLegacyReportBuilder::renderBadgeConteo($propios, 'info'),
                    'rentado' => SigemLegacyReportBuilder::renderBadgeConteo($rentados, 'warn'),
                    'disponible' => SigemLegacyReportBuilder::renderBadgeConteo($disp, 'ok'),
                    'en_mantto' => SigemLegacyReportBuilder::renderBadgeConteo($mantto, 'warn'),
                    'asignado' => SigemLegacyReportBuilder::renderBadgeConteo($asig, 'info'),
                    'cambio_area' => SigemLegacyReportBuilder::renderBadgeConteo($cambio, 'neutral'),
                    'solicitud_baja' => SigemLegacyReportBuilder::renderBadgeConteo($baja, 'danger'),
                ];
            }
        }

        return [
            'id' => 'inventario_categoria',
            'emoji' => '📦',
            'titulo' => 'Inventario por categoría',
            'fecha' => $fecha,
            'headers' => ['Categoría', 'Total', 'Propio', 'Rentado', 'Disponible', 'En mantto', 'Asignado', 'Cambio área', 'Solicitud baja'],
            'rows' => $rows,
        ];
    }

    public static function equiposArea(string $fecha, string $formato, array $filtros = []): array
    {
        $areasQ = Area::with('departamento')->orderBy('nombre');
        if (! empty($filtros['departamento_id'])) {
            $areasQ->where('id_departamento', (int) $filtros['departamento_id']);
        }
        if (! empty($filtros['area_id'])) {
            $areasQ->where('id_area', (int) $filtros['area_id']);
        }
        if (! empty($filtros['search'])) {
            $term = trim((string) $filtros['search']);
            $areasQ->where(function ($q) use ($term): void {
                $q->where('nombre', 'like', "%{$term}%")
                    ->orWhereHas('departamento', fn ($dq) => $dq->where('nombre', 'like', "%{$term}%"));
            });
        }
        $areas = $areasQ->get();
        $invQ = Inventario::select(['id_inventario', 'area_id', 'ubicacion_fisica', 'especificaciones', 'tipo_propiedad', 'estado', 'estado_registro']);
        if (! empty($filtros['estado'])) {
            $estadoNorm = EstadoInventario::normalize((string) $filtros['estado']);
            if ($estadoNorm !== null && EstadoInventario::tryFrom($estadoNorm) !== null) {
                $invQ->where('estado', $estadoNorm);
            }
        }
        $inventarios = $invQ->get();

        $areasById = $areas->keyBy(fn ($a) => (string) $a->id_area);
        $asignadosPorArea = [];
        $sinAreaDirecta = [];

        foreach ($inventarios as $inv) {
            $areaIdStr = (string) ($inv->area_id ?? '');
            if ($areaIdStr !== '' && $areasById->has($areaIdStr)) {
                $asignadosPorArea[$areaIdStr][] = $inv;
                continue;
            }

            $espec = is_array($inv->especificaciones) ? $inv->especificaciones : json_decode($inv->especificaciones ?? '[]', true);
            $especAreaIdStr = isset($espec['area_id']) ? (string) $espec['area_id'] : '';
            if ($especAreaIdStr !== '' && $areasById->has($especAreaIdStr)) {
                $asignadosPorArea[$especAreaIdStr][] = $inv;
                continue;
            }

            if ($areaIdStr === '' && $especAreaIdStr === '') {
                $ubicacion = trim((string) ($inv->ubicacion_fisica ?? ''));
                if ($ubicacion !== '') {
                    $sinAreaDirecta[] = ['inv' => $inv, 'ubicacion' => $ubicacion];
                }
            }
        }

        if (! empty($sinAreaDirecta)) {
            $areasPorEspecificidad = $areas
                ->filter(fn ($a) => trim((string) $a->nombre) !== '')
                ->sortByDesc(fn ($a) => mb_strlen(trim((string) $a->nombre)))
                ->values();

            foreach ($sinAreaDirecta as $item) {
                foreach ($areasPorEspecificidad as $area) {
                    $areaNombre = trim((string) $area->nombre);
                    if (mb_stripos($item['ubicacion'], $areaNombre) !== false) {
                        $asignadosPorArea[(string) $area->id_area][] = $item['inv'];
                        break;
                    }
                }
            }
        }

        $rows = [];

        foreach ($areas as $area) {
            $areaIdStr = (string) $area->id_area;
            $areaInventarios = collect($asignadosPorArea[$areaIdStr] ?? []);
            $total = $areaInventarios->count();
            if ($total === 0) {
                continue;
            }

            if ($formato === 'csv') {
                $rows[] = [
                    'depto' => $area->departamento?->nombre ?? 'N/A',
                    'area' => $area->nombre,
                    'total' => (string) $total,
                    'propio' => (string) $areaInventarios->where('tipo_propiedad', 'Propio')->count(),
                    'renta' => (string) $areaInventarios->where('tipo_propiedad', 'Rentado')->count(),
                    'disponibles' => (string) $areaInventarios->where('estado', 'Disponible')->count(),
                    'asignados' => (string) $areaInventarios->where('estado', 'Asignado')->count(),
                ];
                continue;
            }

            $disp = $areaInventarios->where('estado', 'Disponible')->count();
            $mantto = $areaInventarios->where('estado', 'En Mantenimiento')->count();
            $asig = $areaInventarios->where('estado', 'Asignado')->count();
            $cambio = $areaInventarios->where('estado', 'Reasignado')->count();
            $baja = $areaInventarios->where(function ($i) {
                return in_array($i->estado, [
                    EstadoInventario::SolicitudDeBaja->value,
                    EstadoInventario::Danado->value,
                    EstadoInventario::DadoDeBaja->value,
                ], true) || $i->estado_registro === 'Rechazado';
            })->count();
            $propios = $areaInventarios->where('tipo_propiedad', 'Propio')->count();
            $rentados = $areaInventarios->where('tipo_propiedad', 'Rentado')->count();
            $deptoNombre = $area->departamento?->nombre ?? 'Sin depto';

            if ($formato === 'xlsx') {
                $rows[] = [
                    'area' => $area->nombre,
                    'departamento' => $deptoNombre,
                    'total' => $total,
                    'propio' => $propios,
                    'rentado' => $rentados,
                    'disponible' => $disp,
                    'en_mantto' => $mantto,
                    'asignado' => $asig,
                    'cambio_area' => $cambio,
                    'solicitud_baja' => $baja,
                ];
            } else {
                $rows[] = [
                    'area' => '<strong>' . e($area->nombre) . '</strong>',
                    'departamento' => e($deptoNombre),
                    'total' => '<span class="sigem-td-folio">' . $total . '</span>',
                    'propio' => SigemLegacyReportBuilder::renderBadgeConteo($propios, 'info'),
                    'rentado' => SigemLegacyReportBuilder::renderBadgeConteo($rentados, 'warn'),
                    'disponible' => SigemLegacyReportBuilder::renderBadgeConteo($disp, 'ok'),
                    'en_mantto' => SigemLegacyReportBuilder::renderBadgeConteo($mantto, 'warn'),
                    'asignado' => SigemLegacyReportBuilder::renderBadgeConteo($asig, 'info'),
                    'cambio_area' => SigemLegacyReportBuilder::renderBadgeConteo($cambio, 'neutral'),
                    'solicitud_baja' => SigemLegacyReportBuilder::renderBadgeConteo($baja, 'danger'),
                ];
            }
        }

        return [
            'id' => 'equipos_area',
            'emoji' => '🏢',
            'titulo' => 'Equipos por área',
            'fecha' => $fecha,
            'headers' => $formato === 'csv'
                ? ['Departamento', 'Área', 'Total Activos', 'Propio', 'Renta', 'Disponibles', 'Asignados']
                : ['Área', 'Departamento', 'Total', 'Propio', 'Rentado', 'Disponible', 'En mantto', 'Asignado', 'Cambio área', 'Solicitud baja'],
            'rows' => $rows,
        ];
    }
}
