<?php

namespace App\Filament\Concerns;

use App\Filament\Resources\InventarioResource;
use App\Models\Inventario;
use App\Models\Mantenimiento;
use App\Models\Material;
use App\Models\Solicitud;
use App\Support\SigemReportExporter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * Estadísticas cacheadas y estado común de tabla para Dashboards Admin y Servicio Social (COD-02).
 */
trait ConEstadisticasDashboard
{
    protected function obtenerDatosTablaYEstadoComun(): array
    {
        [$categoriasFiltro, $areasFiltroBase, $departamentosFiltro] = InventarioResource::obtenerOpcionesFiltrosDashboard();
        $deptoActivo = trim((string) ($this->tableColumnSearches['departamento'] ?? ''));
        $areasFiltro = ($deptoActivo !== '' && strtoupper($deptoActivo) !== 'TODOS')
            ? $this->areasFiltradas
            : $areasFiltroBase;

        $inventariosPaginados = $this->getFilteredTableQuery()->paginate($this->perPage);
        $this->paginaActualIds = $inventariosPaginados
            ->getCollection()
            ->pluck('id_inventario')
            ->map(fn ($id) => (string) $id)
            ->values()
            ->toArray();

        return [
            'categoriasFiltro' => $categoriasFiltro,
            'areasFiltro' => $areasFiltro,
            'departamentosFiltro' => $departamentosFiltro,
            'inventariosPaginados' => $inventariosPaginados,
            'inventariosCompletos' => $inventariosPaginados,
            'paginaActualIds' => $this->paginaActualIds,
            'sortColumn' => $this->sortColumn,
            'sortDirection' => $this->sortDirection,
            'perPage' => $this->perPage,
            'categoriasTop' => InventarioResource::obtenerCategoriasTop(),
            'resumenRentas' => auth()->user()?->esAdmin() ? Inventario::resumenRentas() : null,
            'selectedRows' => $this->selectedRows,
            'selectAll' => $this->selectAll,
            'showSidePanel' => $this->showSidePanel,
            'slideOverStep' => $this->slideOverStep,
            'modificarCampo' => $this->modificarCampo,
        ];
    }

    protected function obtenerStatsInventarioUnificadas(Carbon $startOfMonth, Carbon $endOfMonth): object
    {
        return Inventario::toBase()
            ->whereNull('deleted_at')
            ->selectRaw("
                COUNT(*) as total,
                COUNT(CASE WHEN estado = 'Disponible' AND estado_registro = 'Aprobado' THEN 1 END) as disponibles,
                COUNT(CASE WHEN estado = 'Asignado' AND estado_registro = 'Aprobado' THEN 1 END) as asignados,
                COUNT(CASE WHEN estado = 'En Mantenimiento' AND estado_registro = 'Aprobado' THEN 1 END) as en_mantenimiento,
                COUNT(CASE WHEN estado = 'Dañado' AND estado_registro = 'Aprobado' THEN 1 END) as danados,
                COUNT(CASE WHEN estado = 'Solicitud de baja' AND estado_registro = 'Aprobado' THEN 1 END) as solicitudes_baja,
                COUNT(CASE WHEN estado = 'Cambio de área' AND estado_registro = 'Aprobado' THEN 1 END) as solicitudes_cambio_area,
                COUNT(CASE WHEN estado = 'Dado de baja' AND estado_registro = 'Aprobado' THEN 1 END) as dados_de_baja,
                COUNT(CASE WHEN estado_registro = 'Aprobado' AND (estado IS NULL OR estado NOT IN ('Disponible', 'Asignado', 'En Mantenimiento', 'Dañado', 'Solicitud de baja', 'Cambio de área', 'Dado de baja')) THEN 1 END) as otros_estados,
                COUNT(CASE WHEN estado_registro IS NULL OR estado_registro != 'Aprobado' THEN 1 END) as no_aprobados,
                COUNT(CASE WHEN estado_registro = 'Pendiente' AND aprobado = 0 THEN 1 END) as pendientes_aprobacion,
                COUNT(CASE WHEN created_at BETWEEN ? AND ? THEN 1 END) as creados_este_mes
            ", [$startOfMonth, $endOfMonth])
            ->first();
    }

    protected function obtenerEstadisticasAdmin(): array
    {
        $ver = SigemReportExporter::cacheVersion();
        $hoy = now()->format('Y-m-d');

        $stats = Cache::remember("sigem_dash_stats_admin_v{$ver}_{$hoy}", 300, function (): array {
            $startOfMonth = Carbon::now()->startOfMonth();
            $endOfMonth = Carbon::now()->endOfMonth();

            $inventarioStats = $this->obtenerStatsInventarioUnificadas($startOfMonth, $endOfMonth);

            $startOfToday = Carbon::now()->startOfDay();
            $endOfToday = Carbon::now()->endOfDay();

            $pendientesStats = DB::selectOne("
                SELECT
                    (SELECT COUNT(*) FROM mantenimiento WHERE estado = 'Pendiente Revision Admin') as mant_pendientes,
                    (SELECT COUNT(*) FROM mantenimiento WHERE estado = 'En proceso') as mant_en_proceso,
                    (SELECT COUNT(*) FROM solicitud WHERE estado = 'Pendiente') as sol_pendientes,
                    (SELECT COUNT(*) FROM solicitud WHERE estado = 'Autorizado' AND ((fecha_autorizacion BETWEEN ? AND ?) OR (fecha_autorizacion IS NULL AND updated_at BETWEEN ? AND ?))) as sol_autorizadas_hoy
            ", [$startOfToday, $endOfToday, $startOfToday, $endOfToday]);

            $bitacoraUltimoRaw = Activity::max('created_at');
            $bitacoraUltimoTimestamp = $bitacoraUltimoRaw
                ? Carbon::parse($bitacoraUltimoRaw)->getTimestamp()
                : null;
            $bitacoraEventosMes = Activity::whereBetween('created_at', [$startOfMonth, $endOfMonth])->count();

            $requierenAtencion = (int) ($inventarioStats->danados ?? 0)
                + (int) ($inventarioStats->solicitudes_baja ?? 0)
                + (int) ($inventarioStats->solicitudes_cambio_area ?? 0)
                + (int) ($inventarioStats->pendientes_aprobacion ?? 0);

            return [
                'totalActivos' => (int) ($inventarioStats->total ?? 0),
                'mantenimientosPendientes' => (int) ($pendientesStats->mant_pendientes ?? 0),
                'mantenimientosEnProceso' => (int) ($pendientesStats->mant_en_proceso ?? 0),
                'materialesStockBajoCount' => Material::stockBajo()->count(),
                'solicitudesPendientes' => (int) ($pendientesStats->sol_pendientes ?? 0),
                'solicitudesAutorizadasHoy' => (int) ($pendientesStats->sol_autorizadas_hoy ?? 0),
                'bitacoraUltimoTimestamp' => $bitacoraUltimoTimestamp,
                'bitacoraEventosMes' => (int) $bitacoraEventosMes,
                'creadosEsteMes' => (int) ($inventarioStats->creados_este_mes ?? 0),
                'inventarioDisponibles' => (int) ($inventarioStats->disponibles ?? 0),
                'inventarioAsignados' => (int) ($inventarioStats->asignados ?? 0),
                'inventarioEnMantenimiento' => (int) ($inventarioStats->en_mantenimiento ?? 0),
                'inventarioDanados' => (int) ($inventarioStats->danados ?? 0),
                'inventarioSolicitudesBaja' => (int) ($inventarioStats->solicitudes_baja ?? 0),
                'inventarioSolicitudesCambioArea' => (int) ($inventarioStats->solicitudes_cambio_area ?? 0),
                'inventarioDadosDeBaja' => (int) ($inventarioStats->dados_de_baja ?? 0),
                'inventarioOtrosEstados' => (int) ($inventarioStats->otros_estados ?? 0),
                'inventarioNoAprobados' => (int) ($inventarioStats->no_aprobados ?? 0),
                'inventarioPendientesAprobacion' => (int) ($inventarioStats->pendientes_aprobacion ?? 0),
                'requierenAtencion' => $requierenAtencion,
            ];
        });

        // PK-17: Calcular diffForHumans en render (fuera del caché) para evitar texto congelado
        $stats['bitacoraUltimoEvento'] = ! empty($stats['bitacoraUltimoTimestamp'])
            ? Carbon::createFromTimestamp((int) $stats['bitacoraUltimoTimestamp'])->locale('es')->diffForHumans()
            : null;

        return $stats;
    }

    protected function obtenerEstadisticasServicioSocial(): array
    {
        $userId = (int) auth()->id();
        $ver = SigemReportExporter::cacheVersion();
        $hoy = now()->format('Y-m-d');

        return Cache::remember("sigem_dash_stats_ss_u{$userId}_v{$ver}_{$hoy}", 300, function () use ($userId): array {
            $solicitudStats = Solicitud::toBase()
                ->where('id_usuario', $userId)
                ->selectRaw("
                    COUNT(*) as total,
                    COUNT(CASE WHEN estado = 'Pendiente' THEN 1 END) as pendientes,
                    COUNT(CASE WHEN estado = 'Autorizado' THEN 1 END) as autorizadas
                ")
                ->first();

            $mantenimientoStats = Mantenimiento::toBase()
                ->where('id_usuario_solicita', $userId)
                ->selectRaw("
                    COUNT(*) as total,
                    COUNT(CASE WHEN estado = 'Pendiente Revision Admin' THEN 1 END) as en_revision
                ")
                ->first();

            $inventarioStats = $this->obtenerStatsInventarioUnificadas(
                Carbon::now()->startOfMonth(),
                Carbon::now()->endOfMonth()
            );

            return [
                'misSolicitudes' => (int) ($solicitudStats->total ?? 0),
                'misSolicitudesPendientes' => (int) ($solicitudStats->pendientes ?? 0),
                'solicitudesAutorizadas' => (int) ($solicitudStats->autorizadas ?? 0),
                'misMantenimientos' => (int) ($mantenimientoStats->total ?? 0),
                'mantenimientoEnRevision' => (int) ($mantenimientoStats->en_revision ?? 0),
                'totalActivos' => (int) ($inventarioStats->total ?? 0),
                'inventarioDisponibles' => (int) ($inventarioStats->disponibles ?? 0),
                'inventarioAsignados' => (int) ($inventarioStats->asignados ?? 0),
                'inventarioEnMantenimiento' => (int) ($inventarioStats->en_mantenimiento ?? 0),
                'inventarioDanados' => (int) ($inventarioStats->danados ?? 0),
                'inventarioSolicitudesBaja' => (int) ($inventarioStats->solicitudes_baja ?? 0),
                'inventarioSolicitudesCambioArea' => (int) ($inventarioStats->solicitudes_cambio_area ?? 0),
                'inventarioDadosDeBaja' => (int) ($inventarioStats->dados_de_baja ?? 0),
                'inventarioOtrosEstados' => (int) ($inventarioStats->otros_estados ?? 0),
                'inventarioNoAprobados' => (int) ($inventarioStats->no_aprobados ?? 0),
            ];
        });
    }
}
