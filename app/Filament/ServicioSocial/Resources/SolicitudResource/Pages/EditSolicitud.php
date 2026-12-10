<?php

namespace App\Filament\ServicioSocial\Resources\SolicitudResource\Pages;

use App\Filament\Resources\SolicitudResource\Pages\EditSolicitud as BaseEditSolicitud;
use App\Filament\ServicioSocial\Resources\SolicitudResource;

class EditSolicitud extends BaseEditSolicitud
{
    protected static string $resource = SolicitudResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
