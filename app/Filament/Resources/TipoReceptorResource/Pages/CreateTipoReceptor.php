<?php

namespace App\Filament\Resources\TipoReceptorResource\Pages;

use App\Filament\Concerns\ConDashboardBreadcrumb;
use App\Filament\Resources\TipoReceptorResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTipoReceptor extends CreateRecord
{
    use ConDashboardBreadcrumb;

    protected static string $resource = TipoReceptorResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Registro creado exitosamente';
    }
}
