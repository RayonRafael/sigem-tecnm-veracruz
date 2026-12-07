<?php

namespace App\Filament\Concerns;

use App\Filament\Resources\InventarioResource;
use App\Models\Inventario;
use App\Support\SigemExcelExporter;
use Illuminate\Database\Eloquent\Builder;
use Livewire\WithPagination;

/**
 * Trait coordinador de filtros, ordenamiento y exportación del Dashboard (COD-02).
 * Compone ConAccionesDashboard, ConEstadisticasDashboard y ConAccionesMasivasInventario.
 */
trait ConDashboardComun
{
    use WithPagination;
    use ConAccionesMasivasInventario;
    use ConAccionesDashboard;
    use ConEstadisticasDashboard;

    public array $tableColumnSearches = [];
    public int $perPage = 10;
    public string $sortColumn = 'created_at';
    public string $sortDirection = 'desc';

    protected function esDashboardServicioSocial(): bool
    {
        return false;
    }

    public function updatedTableColumnSearches($value = null, $key = null): void
    {
        if ($key === 'departamento') {
            $this->tableColumnSearches['area'] = '';
            $this->tableColumnSearches['aula'] = '';
        } elseif ($key === 'area') {
            $this->tableColumnSearches['aula'] = '';
        }

        $this->limpiarSeleccionActiva();
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->limpiarSeleccionActiva();
        $this->resetPage();
    }

    public function resetTableColumnSearches(): void
    {
        $this->tableColumnSearches = [];
        $this->limpiarSeleccionActiva();
        $this->resetPage();
    }

    public function filtrarRequierenAtencion(): void
    {
        $this->filtrarRequierenAtencionDirecto();
    }

    public function filtrarRequierenAtencionDirecto(): void
    {
        $this->tableColumnSearches['estado'] = '__requieren_atencion__';
        $this->limpiarSeleccionActiva();
        $this->resetPage();
    }

    public function filtrarKPI(string $estado): void
    {
        $estadoLimpio = trim($estado);
        if ($estadoLimpio === '' || strtolower($estadoLimpio) === 'todos') {
            unset($this->tableColumnSearches['estado']);
        } else {
            $this->tableColumnSearches['estado'] = $estadoLimpio;
        }

        $this->limpiarSeleccionActiva();
        $this->resetPage();
    }

    public function sortBy(string $column): void
    {
        if ($this->sortColumn === $column) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortColumn = $column;
            $this->sortDirection = 'asc';
        }
        $this->resetPage();
    }

    public function getFilteredTableQuery(): Builder
    {
        return InventarioResource::obtenerInventariosDashboardQuery(
            $this->tableColumnSearches,
            $this->sortColumn,
            $this->sortDirection
        );
    }

    public function exportarExcel()
    {
        $user = auth()->user();
        abort_unless($user && $user->activo && $user->can('viewAny', Inventario::class), 403);

        return SigemExcelExporter::exportarInventario($this);
    }

    public function getColumns(): int|string|array
    {
        return [
            'default' => 12,
            'sm' => 12,
            'md' => 12,
            'lg' => 12,
            'xl' => 12,
            '2xl' => 12,
        ];
    }
}
