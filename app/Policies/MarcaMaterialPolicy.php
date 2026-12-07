<?php

namespace App\Policies;

use App\Policies\Concerns\ConCatalogoPolicy;

class MarcaMaterialPolicy
{
    use ConCatalogoPolicy;

    protected function permitirLecturaServicioSocial(): bool
    {
        return true;
    }
}
