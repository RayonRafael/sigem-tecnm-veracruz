<?php

namespace App\Filament\ServicioSocial\Resources;

use App\Filament\Concerns\ConCatalogoSoloLectura;
use App\Filament\Resources\TipoReceptorResource as BaseTipoReceptorResource;

class TipoReceptorResource extends BaseTipoReceptorResource
{
    use ConCatalogoSoloLectura;

    protected static ?string $navigationLabel = 'Tipos de receptor';
}
