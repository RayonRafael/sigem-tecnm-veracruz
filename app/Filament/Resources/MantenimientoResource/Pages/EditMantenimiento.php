<?php

namespace App\Filament\Resources\MantenimientoResource\Pages;

use App\Enums\EstadoMantenimiento;
use App\Filament\Concerns\ConDashboardBreadcrumb;
use App\Filament\Resources\MantenimientoResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditMantenimiento extends EditRecord
{
    public static ?string $title = 'Editar';

    use ConDashboardBreadcrumb;

    protected static string $resource = MantenimientoResource::class;

    protected function getHeaderActions(): array
    {
        return [
            \App\Services\SafeDeleteService::configurarDeleteAction(Actions\DeleteAction::make()),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        unset($data['estado'], $data['id_usuario_solicita'], $data['tipo_servicio'], $data['fecha_solicitud']);

        if ($this->record && $this->record->estado !== EstadoMantenimiento::PendienteRevisionAdmin->value) {
            unset($data['id_inventario']);
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Registro actualizado exitosamente';
    }

    protected function getDeletedNotificationTitle(): ?string
    {
        return 'Registro eliminado exitosamente';
    }
}
