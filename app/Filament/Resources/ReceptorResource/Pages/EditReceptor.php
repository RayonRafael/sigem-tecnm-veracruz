<?php

namespace App\Filament\Resources\ReceptorResource\Pages;

use App\Filament\Concerns\ConDashboardBreadcrumb;
use App\Filament\Resources\ReceptorResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditReceptor extends EditRecord
{
    public static ?string $title = 'Editar';

    use ConDashboardBreadcrumb;

    protected static string $resource = ReceptorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            \App\Services\SafeDeleteService::configurarDeleteAction(Actions\DeleteAction::make()),
        ];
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
