<?php

namespace App\Policies;

use App\Policies\Concerns\ConCatalogoPolicy;

class TipoMaterialPolicy
{
    use ConCatalogoPolicy;

    protected function permitirLecturaServicioSocial(): bool
    {
        return true;
    }
}
