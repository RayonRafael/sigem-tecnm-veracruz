<?php

namespace App\Filament\ServicioSocial\Resources\TipoReceptorResource\Pages;

use App\Filament\Concerns\ConDashboardBreadcrumb;
use App\Filament\Concerns\ConSlideOver;
use App\Filament\ServicioSocial\Resources\TipoReceptorResource;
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
        return 'Clasificación institucional de los receptores (solo lectura).';
    }
}
