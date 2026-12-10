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
                SUM(CASE WHEN inventario.estado = 'Cambio de área' THEN 1 ELSE 0 END) as cambio_area,
                SUM(CASE WHEN inventario.estado IN ('Dañado', 'Dado de baja', 'Solicitud de baja') THEN 1 ELSE 0 END) as danados_baja,
                SUM(CASE WHEN inventario.estado = 'Solicitud de baja' THEN 1 ELSE 0 END) as solicitud_baja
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
            $cambio = (int) $st->cambio_area;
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
        $areaIds = $areas->pluck('id_area')->all();

        // PK-10: Agregación SQL directa con GROUP BY area_id (elimina carga completa y loop O(N×M) en PHP)
        $estadoFiltro = null;
        if (! empty($filtros['estado'])) {
            $estadoNorm = EstadoInventario::normalize((string) $filtros['estado']);
            if ($estadoNorm !== null && EstadoInventario::tryFrom($estadoNorm) !== null) {
                $estadoFiltro = $estadoNorm;
            }
        }

        $statsByArea = collect();
        if (! empty($areaIds)) {
            $statsQ = Inventario::query()
                ->whereIn('area_id', $areaIds)
                ->selectRaw("
                    area_id,
                    COUNT(*) as total,
                    SUM(CASE WHEN tipo_propiedad = 'Propio' THEN 1 ELSE 0 END) as propios,
                    SUM(CASE WHEN tipo_propiedad = 'Rentado' THEN 1 ELSE 0 END) as rentados,
                    SUM(CASE WHEN estado = 'Disponible' THEN 1 ELSE 0 END) as disponibles,
                    SUM(CASE WHEN estado = 'Asignado' THEN 1 ELSE 0 END) as asignados,
                    SUM(CASE WHEN estado = 'En Mantenimiento' THEN 1 ELSE 0 END) as mantenimiento,
                    SUM(CASE WHEN estado = 'Cambio de área' THEN 1 ELSE 0 END) as cambio_area,
                    SUM(CASE WHEN estado = 'Solicitud de baja' THEN 1 ELSE 0 END) as solicitud_baja
                ")
                ->groupBy('area_id');

            if ($estadoFiltro !== null) {
                $statsQ->where('estado', $estadoFiltro);
            }

            $statsByArea = $statsQ->get()->keyBy(fn ($r) => (int) $r->area_id);
        }

        // Respaldo acotado SOLO para registros legacy con area_id NULL (0 filas en datos normalizados)
        $legacyPorArea = [];
        if (! empty($areaIds)) {
            $sinAreaQ = Inventario::query()
                ->select(['id_inventario', 'ubicacion_fisica', 'especificaciones', 'tipo_propiedad', 'estado'])
                ->whereNull('area_id');
            if ($estadoFiltro !== null) {
                $sinAreaQ->where('estado', $estadoFiltro);
            }
            $sinAreaRows = $sinAreaQ->get();

            if ($sinAreaRows->isNotEmpty()) {
                $areasById = $areas->keyBy(fn ($a) => (int) $a->id_area);
                $areasPorEspecificidad = $areas
                    ->filter(fn ($a) => trim((string) $a->nombre) !== '')
                    ->sortByDesc(fn ($a) => mb_strlen(trim((string) $a->nombre)))
                    ->values();

                foreach ($sinAreaRows as $inv) {
                    $destinoAreaId = null;
                    $espec = is_array($inv->especificaciones) ? $inv->especificaciones : json_decode($inv->especificaciones ?? '[]', true);
                    $especAreaId = isset($espec['area_id']) && is_numeric($espec['area_id']) ? (int) $espec['area_id'] : null;

                    if ($especAreaId !== null && $areasById->has($especAreaId)) {
                        $destinoAreaId = $especAreaId;
                    } else {
                        $ubicacion = trim((string) ($inv->ubicacion_fisica ?? ''));
                        if ($ubicacion !== '') {
                            foreach ($areasPorEspecificidad as $areaCand) {
                                if (mb_stripos($ubicacion, trim((string) $areaCand->nombre)) !== false) {
                                    $destinoAreaId = (int) $areaCand->id_area;
                                    break;
                                }
                            }
                        }
                    }

                    if ($destinoAreaId !== null) {
                        $legacyPorArea[$destinoAreaId][] = $inv;
                    }
                }
            }
        }

        $rows = [];

        foreach ($areas as $area) {
            $aid = (int) $area->id_area;
            $st = $statsByArea->get($aid);
            $leg = $legacyPorArea[$aid] ?? [];

            $total = (int) ($st->total ?? 0) + count($leg);
            if ($total === 0) {
                continue;
            }

            $propios = (int) ($st->propios ?? 0);
            $rentados = (int) ($st->rentados ?? 0);
            $disp = (int) ($st->disponibles ?? 0);
            $asig = (int) ($st->asignados ?? 0);
            $mantto = (int) ($st->mantenimiento ?? 0);
            $cambio = (int) ($st->cambio_area ?? 0);
            $baja = (int) ($st->solicitud_baja ?? 0);

            foreach ($leg as $li) {
                if ($li->tipo_propiedad === 'Rentado') {
                    $rentados++;
                } elseif ($li->tipo_propiedad === 'Propio') {
                    $propios++;
                }
                match ($li->estado) {
                    'Disponible' => $disp++,
                    'Asignado' => $asig++,
                    'En Mantenimiento' => $mantto++,
                    EstadoInventario::CambioDeArea->value => $cambio++,
                    EstadoInventario::SolicitudDeBaja->value => $baja++,
                    default => null,
                };
            }

            if ($formato === 'csv') {
                $rows[] = [
                    'depto' => $area->departamento?->nombre ?? 'N/A',
                    'area' => $area->nombre,
                    'total' => (string) $total,
                    'propio' => (string) $propios,
                    'renta' => (string) $rentados,
                    'disponibles' => (string) $disp,
                    'asignados' => (string) $asig,
                ];
                continue;
            }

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
