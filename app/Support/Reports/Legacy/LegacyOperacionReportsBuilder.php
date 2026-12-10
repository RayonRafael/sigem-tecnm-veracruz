<?php

namespace App\Support\Reports\Legacy;

use App\Enums\EstadoInventario;
use App\Enums\EstadoMantenimiento;
use App\Enums\TipoMantenimiento;
use App\Models\Inventario;
use App\Models\Mantenimiento;
use Carbon\Carbon;

/**
 * Reportes principales legacy de Equipos en mantenimiento y Solicitudes de baja/dañados (COD-02).
 */
class LegacyOperacionReportsBuilder
{
    public static function equiposMantenimiento(string $fecha, string $formato, array $filtros = []): array
    {
        $mantsQ = Mantenimiento::with(['inventario.material.tipo', 'inventario.area.departamento', 'inventario.departamento', 'inventario.salon'])
            ->latest('fecha_solicitud');

        if (! empty($filtros['estado'])) {
            $estadoNorm = EstadoMantenimiento::normalize((string) $filtros['estado']);
            if ($estadoNorm !== null && EstadoMantenimiento::tryFrom($estadoNorm) !== null) {
                $mantsQ->where('estado', $estadoNorm);
            }
        } else {
            // PK-04: Por defecto listar solo mantenimientos activos (en curso / pendientes de revisión)
            $mantsQ->whereIn('estado', EstadoMantenimiento::activos());
        }
        if (! empty($filtros['tipo']) && in_array((string) $filtros['tipo'], TipoMantenimiento::values(), true)) {
            $mantsQ->where('tipo_mantenimiento', (string) $filtros['tipo']);
        } elseif (! empty($filtros['tipo']) && is_numeric($filtros['tipo'])) {
            $tipoId = (int) $filtros['tipo'];
            $mantsQ->whereHas('inventario.material', fn ($mq) => $mq->where('id_tipodematerial', $tipoId));
        }
        if (! empty($filtros['tipo_propiedad']) && in_array((string) $filtros['tipo_propiedad'], ['Propio', 'Rentado'], true)) {
            $prop = (string) $filtros['tipo_propiedad'];
            $mantsQ->whereHas('inventario', fn ($inv) => $inv->where('tipo_propiedad', $prop));
        }
        if (! empty($filtros['fecha_desde'])) {
            $mantsQ->where('fecha_solicitud', '>=', Carbon::parse($filtros['fecha_desde'])->startOfDay());
        }
        if (! empty($filtros['fecha_hasta'])) {
            $mantsQ->where('fecha_solicitud', '<=', Carbon::parse($filtros['fecha_hasta'])->endOfDay());
        }
        if (! empty($filtros['departamento_id'])) {
            $deptoId = (int) $filtros['departamento_id'];
            $mantsQ->whereHas('inventario', function ($inv) use ($deptoId): void {
                $inv->where('departamento_id', $deptoId)
                    ->orWhereHas('area', fn ($aq) => $aq->where('id_departamento', $deptoId));
            });
        }
        if (! empty($filtros['area_id'])) {
            $mantsQ->whereHas('inventario', fn ($inv) => $inv->where('area_id', (int) $filtros['area_id']));
        }
        if (! empty($filtros['search'])) {
            $term = trim((string) $filtros['search']);
            $mantsQ->where(function ($q) use ($term): void {
                $q->where('nombre_tecnico', 'like', "%{$term}%")
                    ->orWhere('descripcion_falla', 'like', "%{$term}%")
                    ->orWhere('tipo_mantenimiento', 'like', "%{$term}%")
                    ->orWhereHas('inventario', function ($inv) use ($term): void {
                        $inv->where('codigo', 'like', "%{$term}%")
                            ->orWhere('num_serie', 'like', "%{$term}%")
                            ->orWhereHas('material', fn ($mq) => $mq->where('nombre', 'like', "%{$term}%"));
                    });
            });
        }

        $mantenimientos = $mantsQ->get();
        $receptoresMap = \App\Support\SigemReportExporter::getReceptoresMap();
        $rows = [];

        if ($formato === 'csv') {
            foreach ($mantenimientos as $m) {
                $inv = $m->inventario;
                $esPropio = ($inv?->tipo_propiedad ?? 'Propio') === 'Propio';
                $rows[] = [
                    'serie' => $inv?->num_serie ?? 'S/N',
                    'equipo' => $inv?->material?->nombre ?? 'N/A',
                    'area' => $inv?->area?->nombre ?? 'Sin área',
                    'departamento' => $inv?->departamento?->nombre ?? $inv?->area?->departamento?->nombre ?? 'Sin depto',
                    'receptor' => self::extraerReceptor($inv, $receptoresMap),
                    'fecha' => $m->fecha_solicitud ? $m->fecha_solicitud->format('d/m/Y') : ($inv?->fecha_registro?->format('d/m/Y') ?? '—'),
                    'hora' => $m->created_at ? $m->created_at->format('H:i') : ($inv?->created_at?->format('H:i') ?? '—'),
                    'propiedad' => $esPropio ? 'Propio' : 'Rentado',
                    'servicio' => $m->tipo_servicio,
                    'mantenimiento' => $m->tipo_mantenimiento,
                    'tecnico' => $m->nombre_tecnico,
                    'estado' => $m->estado,
                ];
            }

            return [
                'id' => 'equipos_mantenimiento',
                'emoji' => '🔧',
                'titulo' => 'Equipos en mantenimiento',
                'fecha' => $fecha,
                'headers' => ['No. Serie', 'Equipo / Material', 'Área', 'Departamento', 'Receptor', 'Fecha', 'Hora', 'Tipo Propiedad', 'Servicio', 'Tipo', 'Técnico', 'Estado'],
                'rows' => $rows,
            ];
        }

        foreach ($mantenimientos as $m) {
            $inv = $m->inventario;
            $espec = is_array($inv?->especificaciones) ? $inv->especificaciones : json_decode($inv?->especificaciones ?? '[]', true);
            $aula = $inv?->aula ?? $inv?->salon?->nombre ?? ($espec['aula'] ?? '—');
            $codigo = $inv?->codigo ?: ($inv?->num_serie ?: ('#' . $m->id_inventario));
            $equipo = $inv?->material?->nombre ?? $inv?->subtipo ?? 'N/A';
            $categoria = $inv?->material?->tipo?->nombre ?? $inv?->subtipo ?? 'General';
            $area = $inv?->area?->nombre ?? ($inv?->ubicacion_fisica ?: 'Sin área');
            $depto = $inv?->departamento?->nombre ?? $inv?->area?->departamento?->nombre ?? 'Sin depto';
            $receptor = self::extraerReceptor($inv, $receptoresMap);
            $fechaStr = $m->fecha_solicitud ? $m->fecha_solicitud->format('d/m/Y') : ($inv?->fecha_registro?->format('d/m/Y') ?? '—');
            $horaStr = $m->created_at ? $m->created_at->format('H:i') : ($inv?->created_at?->format('H:i') ?? '—');
            $tipoProp = $inv?->tipo_propiedad ?? 'Propio';

            if ($formato === 'xlsx') {
                $rows[] = compact('codigo', 'equipo', 'categoria', 'area') + [
                    'departamento' => $depto,
                    'aula' => $aula,
                    'receptor' => $receptor,
                    'fecha' => $fechaStr,
                    'hora' => $horaStr,
                    'tipo_propiedad' => $tipoProp,
                ];
            } else {
                $rows[] = [
                    'codigo' => '<span class="sigem-td-folio">' . e($codigo) . '</span>',
                    'equipo' => '<strong>' . e($equipo) . '</strong>',
                    'categoria' => '<span class="sigem-pill neutral">' . e($categoria) . '</span>',
                    'area' => e($area),
                    'departamento' => e($depto),
                    'aula' => '<span class="sigem-td-folio">' . e($aula) . '</span>',
                    'receptor' => e($receptor),
                    'fecha' => '<span class="sigem-td-folio">' . e($fechaStr) . '</span>',
                    'hora' => '<span class="sigem-td-folio">' . e($horaStr) . '</span>',
                    'tipo_propiedad' => '<span class="sigem-pill ' . ($tipoProp === 'Rentado' ? 'warn' : 'info') . '">' . e($tipoProp) . '</span>',
                ];
            }
        }

        return [
            'id' => 'equipos_mantenimiento',
            'emoji' => '🔧',
            'titulo' => 'Equipos en mantenimiento',
            'fecha' => $fecha,
            'headers' => ['Código', 'Equipo', 'Categoría', 'Área', 'Departamento', 'Aula', 'Receptor', 'Fecha', 'Hora', 'Tipo Propiedad'],
            'rows' => $rows,
        ];
    }

    public static function equiposBajaDanados(string $fecha, string $formato, array $filtros = []): array
    {
        $invQ = Inventario::with(['material.tipo', 'area.departamento', 'departamento']);

        if (! empty($filtros['estado'])) {
            $estadoNorm = EstadoInventario::normalize((string) $filtros['estado']);
            if ($estadoNorm !== null && EstadoInventario::tryFrom($estadoNorm) !== null) {
                $invQ->where('estado', $estadoNorm);
            }
        } else {
            // PK-05: "Solicitudes de baja" cuenta únicamente estado 'Solicitud de baja' (sin mezclar Dañado/Dado de baja/Rechazado)
            $invQ->where('estado', EstadoInventario::SolicitudDeBaja->value);
        }
        if (! empty($filtros['departamento_id'])) {
            $deptoId = (int) $filtros['departamento_id'];
            $invQ->where(function ($q) use ($deptoId): void {
                $q->where('departamento_id', $deptoId)
                    ->orWhereHas('area', fn ($aq) => $aq->where('id_departamento', $deptoId));
            });
        }
        if (! empty($filtros['area_id'])) {
            $invQ->where('area_id', (int) $filtros['area_id']);
        }
        if (! empty($filtros['tipo']) && is_numeric($filtros['tipo'])) {
            $tipoId = (int) $filtros['tipo'];
            $invQ->whereHas('material', fn ($mq) => $mq->where('id_tipodematerial', $tipoId));
        }
        if (! empty($filtros['tipo_propiedad']) && in_array((string) $filtros['tipo_propiedad'], ['Propio', 'Rentado'], true)) {
            $invQ->where('tipo_propiedad', (string) $filtros['tipo_propiedad']);
        }
        if (! empty($filtros['fecha_desde'])) {
            $desde = Carbon::parse($filtros['fecha_desde'])->startOfDay();
            $invQ->where(function ($q) use ($desde): void {
                $q->where('fecha_baja', '>=', $desde)
                    ->orWhere(fn ($sub) => $sub->whereNull('fecha_baja')->where('updated_at', '>=', $desde));
            });
        }
        if (! empty($filtros['fecha_hasta'])) {
            $hasta = Carbon::parse($filtros['fecha_hasta'])->endOfDay();
            $invQ->where(function ($q) use ($hasta): void {
                $q->where('fecha_baja', '<=', $hasta)
                    ->orWhere(fn ($sub) => $sub->whereNull('fecha_baja')->where('updated_at', '<=', $hasta));
            });
        }
        if (! empty($filtros['search'])) {
            $term = trim((string) $filtros['search']);
            $invQ->where(function ($q) use ($term): void {
                $q->where('codigo', 'like', "%{$term}%")
                    ->orWhere('num_serie', 'like', "%{$term}%")
                    ->orWhere('motivo_baja', 'like', "%{$term}%")
                    ->orWhereHas('material', fn ($mq) => $mq->where('nombre', 'like', "%{$term}%"))
                    ->orWhereHas('area', fn ($aq) => $aq->where('nombre', 'like', "%{$term}%"));
            });
        }

        $inventarios = $invQ
            ->latest('updated_at')
            ->get();

        $receptoresMap = \App\Support\SigemReportExporter::getReceptoresMap();
        $rows = [];

        if ($formato === 'csv') {
            foreach ($inventarios as $i) {
                $rows[] = [
                    'serie' => $i->num_serie ?? 'S/N',
                    'material' => $i->material?->nombre ?? 'N/A',
                    'area' => $i->area?->nombre ?? 'Sin área',
                    'departamento' => $i->departamento?->nombre ?? $i->area?->departamento?->nombre ?? 'Sin depto',
                    'receptor' => self::extraerReceptor($i, $receptoresMap),
                    'fecha' => $i->fecha_baja ? $i->fecha_baja->format('d/m/Y') : ($i->fecha_registro ? $i->fecha_registro->format('d/m/Y') : '—'),
                    'hora' => $i->created_at ? $i->created_at->format('H:i') : '—',
                    'propiedad' => $i->tipo_propiedad ?? 'Propio',
                    'ubicacion' => $i->ubicacion_fisica ?? 'No especificada',
                    'estado' => $i->estado,
                    'registro' => $i->estado_registro ?? 'Pendiente',
                ];
            }

            return [
                'id' => 'equipos_baja_danados',
                'emoji' => '⚠️',
                'titulo' => 'Equipos con solicitud de baja',
                'fecha' => $fecha,
                'headers' => ['No. Serie', 'Material', 'Área', 'Departamento', 'Receptor', 'Fecha', 'Hora', 'Tipo Propiedad', 'Ubicación', 'Estado', 'Registro'],
                'rows' => $rows,
            ];
        }

        foreach ($inventarios as $i) {
            $fFecha = $i->fecha_baja ? $i->fecha_baja->format('d/m/Y') : ($i->fecha_registro ? $i->fecha_registro->format('d/m/Y') : ($i->updated_at ? $i->updated_at->format('d/m/Y') : '—'));
            $fHora = $i->created_at ? $i->created_at->format('H:i') : '—';
            $codigo = $i->codigo ?: ($i->num_serie ?: ('#' . $i->id_inventario));
            $equipo = $i->material?->nombre ?? $i->subtipo ?? 'N/A';
            $categoria = $i->material?->tipo?->nombre ?? $i->subtipo ?? 'General';
            $area = $i->area?->nombre ?? ($i->ubicacion_fisica ?: 'Sin área');
            $depto = $i->departamento?->nombre ?? $i->area?->departamento?->nombre ?? 'Sin depto';
            $receptor = self::extraerReceptor($i, $receptoresMap);
            $tipoProp = $i->tipo_propiedad ?? 'Propio';

            if ($formato === 'xlsx') {
                $rows[] = compact('codigo', 'equipo', 'categoria', 'area') + [
                    'departamento' => $depto,
                    'receptor' => $receptor,
                    'fecha' => $fFecha,
                    'hora' => $fHora,
                    'tipo_propiedad' => $tipoProp,
                ];
            } else {
                $rows[] = [
                    'codigo' => '<span class="sigem-td-folio">' . e($codigo) . '</span>',
                    'equipo' => '<strong>' . e($equipo) . '</strong>',
                    'categoria' => '<span class="sigem-pill neutral">' . e($categoria) . '</span>',
                    'area' => e($area),
                    'departamento' => e($depto),
                    'receptor' => e($receptor),
                    'fecha' => '<span class="sigem-td-folio">' . e($fFecha) . '</span>',
                    'hora' => '<span class="sigem-td-folio">' . e($fHora) . '</span>',
                    'tipo_propiedad' => '<span class="sigem-pill ' . ($tipoProp === 'Rentado' ? 'warn' : 'info') . '">' . e($tipoProp) . '</span>',
                ];
            }
        }

        return [
            'id' => 'equipos_baja_danados',
            'emoji' => '⚠️',
            'titulo' => 'Equipos con solicitud de baja',
            'fecha' => $fecha,
            'headers' => ['Código', 'Equipo', 'Categoría', 'Área', 'Departamento', 'Receptor', 'Fecha', 'Hora', 'Tipo Propiedad'],
            'rows' => $rows,
        ];
    }

    protected static function extraerReceptor(?Inventario $inv, ?array $receptoresMap = null): string
    {
        return \App\Support\SigemReportExporter::resolverReceptorNombreSafe($inv, $receptoresMap);
    }

    /**
     * Conteo SQL ligero sin hidratar filas completas para reportes principales (PK-12).
     */
    public static function countSinFiltros(string $reportId): int
    {
        $ver = \App\Support\SigemReportExporter::cacheVersion();
        $user = auth()->user();
        $scope = (! $user || $user->esAdmin()) ? 'admin' : ('ss_' . $user->id);
        $cacheKey = "sigem_legacy_cnt_v{$ver}_{$scope}_{$reportId}";

        return (int) \Illuminate\Support\Facades\Cache::remember($cacheKey, \App\Support\SigemReportExporter::CACHE_TTL_SECONDS, static function () use ($reportId, $user): int {
            return match ($reportId) {
                'equipos_mantenimiento' => Mantenimiento::whereIn('estado', EstadoMantenimiento::activos())->count(),
                'equipos_baja_danados' => Inventario::where('estado', EstadoInventario::SolicitudDeBaja->value)->count(),
                'movimientos_recientes' => min(
                    50,
                    \Spatie\Activitylog\Models\Activity::query()
                        ->when($user && ! $user->esAdmin(), fn ($q) => $q->where('causer_id', (int) $user->id))
                        ->count()
                ),
                default => count(\App\Support\SigemLegacyReportBuilder::generar($reportId, 'pantalla', [])['rows'] ?? []),
            };
        });
    }
}
