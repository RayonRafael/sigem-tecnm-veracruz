<?php

namespace App\Policies;

use App\Policies\Concerns\ConCatalogoPolicy;

class UnidadMedidaPolicy
{
    use ConCatalogoPolicy;

    protected function permitirLecturaServicioSocial(): bool
    {
        return true;
    }
}
