<?php

namespace App\Filament\Resources\MantenimientoResource\Pages;

use App\Enums\EstadoMantenimiento;
use App\Filament\Concerns\ConDashboardBreadcrumb;
use App\Filament\Concerns\ConSlideOver;
use App\Filament\Resources\MantenimientoResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListMantenimientos extends ListRecords
{
    use ConDashboardBreadcrumb;
    use ConSlideOver;

    protected static string $resource = MantenimientoResource::class;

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
                ->successNotificationTitle('Reporte de mantenimiento enviado'),
        ];
    }

    protected function mutateSlideOverCreateData(array $data): array
    {
        $data['id_usuario_solicita'] = auth()->id();
        $data['tipo_servicio'] = auth()->user()?->hasRole('Servicio Social')
            ? 'Servicio Social'
            : 'Personal Técnico';
        $data['estado'] = EstadoMantenimiento::PendienteRevisionAdmin->value;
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
