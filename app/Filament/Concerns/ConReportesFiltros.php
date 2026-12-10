<?php

namespace App\Filament\Concerns;

use App\Models\Area;
use App\Models\Departamento;
use App\Models\MarcaMaterial;
use App\Models\Proveedor;
use App\Models\TipoMaterial;
use App\Models\User;
use App\Services\ConfigBitacoraService;
use App\Support\SigemReportExporter;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;

trait ConReportesFiltros
{
    public string $filtroSearch = '';

    public ?string $filtroFechaDesde = null;

    public ?string $filtroFechaHasta = null;

    public ?string $filtroDepartamentoId = '';

    public ?string $filtroAreaId = '';

    public string $filtroEstado = '';

    public string $filtroTipo = '';

    public ?string $filtroMarcaId = '';

    public ?string $filtroProveedorId = '';

    public string $filtroPropiedad = '';

    public ?string $filtroUsuarioId = '';

    public function updatedFiltroSearch(): void
    {
        $this->reiniciarPaginacionReportes();
    }

    public function updatedFiltroFechaDesde(): void
    {
        $this->reiniciarPaginacionReportes();
    }

    public function updatedFiltroFechaHasta(): void
    {
        $this->reiniciarPaginacionReportes();
    }

    public function updatedFiltroDepartamentoId(): void
    {
        $this->filtroAreaId = '';
        $this->reiniciarPaginacionReportes();
    }

    public function updatedFiltroAreaId(): void
    {
        $this->reiniciarPaginacionReportes();
    }

    public function updatedFiltroEstado(): void
    {
        $this->reiniciarPaginacionReportes();
    }

    public function updatedFiltroTipo(): void
    {
        $this->reiniciarPaginacionReportes();
    }

    public function updatedFiltroMarcaId(): void
    {
        $this->reiniciarPaginacionReportes();
    }

    public function updatedFiltroProveedorId(): void
    {
        $this->reiniciarPaginacionReportes();
    }

    public function updatedFiltroPropiedad(): void
    {
        $this->reiniciarPaginacionReportes();
    }

    public function updatedFiltroUsuarioId(): void
    {
        $this->reiniciarPaginacionReportes();
    }

    protected function reiniciarPaginacionReportes(): void
    {
        $this->reiniciarPaginacionNuevosReportes();
        if (property_exists($this, 'paginasReportesPrincipales')) {
            $this->paginasReportesPrincipales = [];
        }
    }

    public function limpiarFiltrosNuevosReportes(): void
    {
        $this->filtroSearch = '';
        $this->filtroFechaDesde = null;
        $this->filtroFechaHasta = null;
        $this->filtroDepartamentoId = '';
        $this->filtroAreaId = '';
        $this->filtroEstado = '';
        $this->filtroTipo = '';
        $this->filtroMarcaId = '';
        $this->filtroProveedorId = '';
        $this->filtroPropiedad = '';
        $this->filtroUsuarioId = '';
        $this->reiniciarPaginacionReportes();
    }

    public function tieneFiltrosReportesActivos(): bool
    {
        return filled($this->filtroSearch)
            || filled($this->filtroFechaDesde)
            || filled($this->filtroFechaHasta)
            || filled($this->filtroDepartamentoId)
            || filled($this->filtroAreaId)
            || filled($this->filtroEstado)
            || filled($this->filtroTipo)
            || filled($this->filtroMarcaId)
            || filled($this->filtroProveedorId)
            || filled($this->filtroPropiedad)
            || filled($this->filtroUsuarioId);
    }

    #[Computed]
    public function departamentosParaFiltros(): array
    {
        return $this->getDepartamentosParaFiltros();
    }

    public function getDepartamentosParaFiltros(): array
    {
        $ver = SigemReportExporter::cacheVersion();

        return Cache::remember("sigem_rep_deptos_v{$ver}", SigemReportExporter::CACHE_TTL_SECONDS, function () {
            return Departamento::orderBy('nombre')->pluck('nombre', 'id_departamento')->toArray();
        });
    }

    #[Computed]
    public function tiposEquipoParaFiltros(): array
    {
        $ver = SigemReportExporter::cacheVersion();

        return Cache::remember("sigem_rep_tipos_v{$ver}", SigemReportExporter::CACHE_TTL_SECONDS, function () {
            return TipoMaterial::orderBy('nombre')->pluck('nombre', 'id_tipodematerial')->toArray();
        });
    }

    #[Computed]
    public function marcasParaFiltros(): array
    {
        $ver = SigemReportExporter::cacheVersion();

        return Cache::remember("sigem_rep_marcas_v{$ver}", SigemReportExporter::CACHE_TTL_SECONDS, function () {
            return MarcaMaterial::orderBy('nombre')->pluck('nombre', 'id_marca')->toArray();
        });
    }

    #[Computed]
    public function proveedoresParaFiltros(): array
    {
        if (! auth()->user()?->esAdmin()) {
            return [];
        }

        $ver = SigemReportExporter::cacheVersion();

        return Cache::remember("sigem_rep_provs_v{$ver}", SigemReportExporter::CACHE_TTL_SECONDS, function () {
            return Proveedor::orderBy('nombre_empresa')->pluck('nombre_empresa', 'id_proveedor')->toArray();
        });
    }

    #[Computed]
    public function accionesActividadParaFiltros(): array
    {
        return ConfigBitacoraService::getBitacoraAcciones();
    }

    #[Computed]
    public function usuariosParaFiltros(): array
    {
        $user = auth()->user();
        if (! $user || ! $user->esAdmin()) {
            return $user ? [$user->id => $user->name] : [];
        }

        return User::orderBy('name')->pluck('name', 'id')->toArray();
    }

    #[Computed]
    public function areasParaFiltros(): array
    {
        if (blank($this->filtroDepartamentoId) || strtoupper((string) $this->filtroDepartamentoId) === 'TODOS') {
            return Area::orderBy('nombre')->pluck('nombre', 'id_area')->toArray();
        }

        return Area::where('id_departamento', (int) $this->filtroDepartamentoId)
            ->orderBy('nombre')
            ->pluck('nombre', 'id_area')
            ->toArray();
    }

    protected function obtenerFiltrosNuevosReportes(): array
    {
        return [
            'search' => trim($this->filtroSearch),
            'fecha_desde' => $this->filtroFechaDesde,
            'fecha_hasta' => $this->filtroFechaHasta,
            'departamento_id' => $this->filtroDepartamentoId,
            'area_id' => $this->filtroAreaId,
            'estado' => $this->filtroEstado,
            'tipo' => $this->filtroTipo,
            'marca_id' => $this->filtroMarcaId,
            'proveedor_id' => $this->filtroProveedorId,
            'tipo_propiedad' => $this->filtroPropiedad,
            'usuario_id' => $this->filtroUsuarioId,
        ];
    }

    /**
     * Indica si un reporte específico admite filtros de rango de fechas (Desde / Hasta).
     */
    public function reporteUsaFechas(?string $reportId): bool
    {
        if (blank($reportId)) {
            return false;
        }

        $meta = SigemReportExporter::findReporte($reportId);

        return (bool) ($meta['usa_fechas'] ?? false);
    }

    /**
     * Retorna los IDs de reportes visibles que admiten filtros de fecha (Desde / Hasta).
     *
     * @param  iterable<int, array<string, mixed>>  $reportes
     * @return array<int, string>
     */
    public function getReportesIdsConFechas(iterable $reportes): array
    {
        $ids = [];
        foreach ($reportes as $rep) {
            $id = $rep['id'] ?? null;
            if (is_string($id) && ($rep['usa_fechas'] ?? $this->reporteUsaFechas($id))) {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
