<?php

namespace App\Policies;

use App\Policies\Concerns\ConCatalogoPolicy;

class DepartamentoPolicy
{
    use ConCatalogoPolicy;

    protected function permitirLecturaServicioSocial(): bool
    {
        return true;
    }
}
