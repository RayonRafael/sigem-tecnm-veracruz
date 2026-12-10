<?php

namespace App\Policies;

use App\Policies\Concerns\ConCatalogoPolicy;

class SalonPolicy
{
    use ConCatalogoPolicy;

    protected function permitirLecturaServicioSocial(): bool
    {
        return true;
    }
}
