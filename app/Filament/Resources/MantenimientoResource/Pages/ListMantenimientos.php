<?php

namespace App\Filament\Resources\MantenimientoResource\Pages;

use App\Enums\EstadoMantenimiento;
use App\Filament\Concerns\ConDashboardBreadcrumb;
use App\Filament\Concerns\ConSlideOver;
use App\Filament\Resources\MantenimientoResource;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListMantenimientos extends ListRecords
{
    use ConDashboardBreadcrumb;
    use ConSlideOver;

    protected static string $resource = MantenimientoResource::class;

    /** @var array<string, int>|null */
    protected ?array $tabCountsCache = null;

    public function getDefaultActiveTab(): string | int | null
    {
        if (filled($this->tableSearch) || filled(request()->query('tableSearch')) || filled(request()->query('registro'))) {
            return 'todos';
        }

        return 'activos';
    }

    /**
     * @return array<string, int>
     */
    protected function obtenerConteosTabs(): array
    {
        if ($this->tabCountsCache === null) {
            $baseQuery = static::getResource()::getEloquentQuery();
            $this->tabCountsCache = (clone $baseQuery)
                ->reorder()
                ->selectRaw('estado, COUNT(*) as total')
                ->groupBy('estado')
                ->pluck('total', 'estado')
                ->map(fn ($v) => (int) $v)
                ->all();
        }

        return $this->tabCountsCache;
    }

    public function getTabs(): array
    {
        $counts = $this->obtenerConteosTabs();

        $activos = 0;
        foreach (EstadoMantenimiento::activos() as $e) {
            $activos += $counts[$e] ?? 0;
        }

        $completados = 0;
        foreach (EstadoMantenimiento::cerrados() as $e) {
            $completados += $counts[$e] ?? 0;
        }

        $total = array_sum($counts);

        return [
            'activos' => Tab::make('Activos')
                ->badge($activos)
                ->badgeColor($activos > 0 ? 'warning' : 'gray')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('estado', EstadoMantenimiento::activos())),
            'historial' => Tab::make('Historial')
                ->badge($completados)
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('estado', EstadoMantenimiento::cerrados())),
            'todos' => Tab::make('Todos')
                ->badge($total)
                ->badgeColor('gray'),
        ];
    }

    public function updatedActiveTab(): void
    {
        $this->resetPage();
        if (isset($this->tableColumnSearches['estado'])) {
            $this->tableColumnSearches['estado'] = '';
        }
    }

    public function updatedTableColumnSearches($value = null, $key = null): void
    {
        if ($key === 'estado' && filled($value)) {
            $estado = EstadoMantenimiento::normalize((string) $value);
            if ($this->activeTab === 'activos' && in_array($estado, EstadoMantenimiento::cerrados(), true)) {
                $this->activeTab = 'todos';
            } elseif ($this->activeTab === 'historial' && in_array($estado, EstadoMantenimiento::activos(), true)) {
                $this->activeTab = 'todos';
            }
        }
    }

    public function getTitle(): string
    {
        return '🔧 Mantenimiento';
    }

    public function getSubheading(): ?string
    {
        return 'Reportes de servicio. Clic en el ojo 👁 o en la fila para desplegar el detalle en el panel lateral.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Nuevo mantenimiento')
                ->icon('heroicon-m-plus')
                ->color('primary')
                ->extraAttributes(['class' => 'sigem-btn sigem-btn--primary sigem-btn--md'])
                ->modalHeading('🔧 Crear reporte')
                ->modalDescription('Solicita mantenimiento para un equipo')
                ->modalSubmitActionLabel('Enviar reporte')
                ->closeModalByClickingAway(false)
                ->successNotificationTitle(fn (): string => auth()->user()?->esAdmin()
                    ? 'Mantenimiento autorizado automáticamente'
                    : 'Reporte de mantenimiento enviado'),
        ];
    }

    protected function mutateSlideOverCreateData(array $data): array
    {
        $esAdmin = (bool) auth()->user()?->esAdmin();

        $data['id_usuario_solicita'] = auth()->id();
        $data['tipo_servicio'] = auth()->user()?->hasRole('Servicio Social')
            ? 'Servicio Social'
            : 'Personal Técnico';
        $data['estado'] = $esAdmin
            ? EstadoMantenimiento::EnProceso->value
            : EstadoMantenimiento::PendienteRevisionAdmin->value;
        if ($esAdmin) {
            $data['fecha_inicio'] = now();
        }
        $data['fecha_solicitud'] = now();

        return $data;
    }

    protected function mutateSlideOverSaveData(array $data, $record): array
    {
        unset($data['estado'], $data['id_usuario_solicita'], $data['tipo_servicio'], $data['fecha_solicitud']);

        if ($record && $record->estado !== EstadoMantenimiento::PendienteRevisionAdmin->value) {
            unset($data['id_inventario']);
        }

        return $data;
    }
}
