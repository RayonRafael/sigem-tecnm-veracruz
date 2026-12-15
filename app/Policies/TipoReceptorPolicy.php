<?php

namespace App\Policies;

use App\Policies\Concerns\ConCatalogoPolicy;

class TipoReceptorPolicy
{
    use ConCatalogoPolicy;

    protected function permitirLecturaServicioSocial(): bool
    {
        return true;
    }
}
