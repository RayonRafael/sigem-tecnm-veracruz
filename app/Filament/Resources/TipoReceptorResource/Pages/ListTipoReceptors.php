<?php

namespace App\Filament\Resources\TipoReceptorResource\Pages;

use App\Filament\Concerns\ConDashboardBreadcrumb;
use App\Filament\Concerns\ConSlideOver;
use App\Filament\Resources\TipoReceptorResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListTipoReceptors extends ListRecords
{
    use ConDashboardBreadcrumb;
    use ConSlideOver;

    protected static string $resource = TipoReceptorResource::class;

    public function getTitle(): string
    {
        return '🪪 Tipos de Receptor';
    }

    public function getSubheading(): ?string
    {
        return 'Clasificación institucional de los receptores de equipo y material.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
