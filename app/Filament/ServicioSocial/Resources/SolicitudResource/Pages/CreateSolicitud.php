<?php

namespace App\Filament\ServicioSocial\Resources\SolicitudResource\Pages;

use App\Filament\Resources\SolicitudResource\Pages\CreateSolicitud as BaseCreateSolicitud;
use App\Filament\ServicioSocial\Resources\SolicitudResource;

class CreateSolicitud extends BaseCreateSolicitud
{
    protected static string $resource = SolicitudResource::class;
}
