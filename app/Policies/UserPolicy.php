<?php

namespace App\Policies;

use App\Models\User;
use App\Policies\Concerns\ConCatalogoPolicy;
use Illuminate\Database\Eloquent\Model;

class UserPolicy
{
    use ConCatalogoPolicy;

    public function delete(User $user, Model $modelInstance): bool
    {
        if (! $user->activo) {
            return false;
        }

        if ($modelInstance instanceof User && $modelInstance->esSuperAdmin()) {
            return false;
        }

        if ((int) $user->id === (int) $modelInstance->getKey()) {
            return false; // No puede eliminarse a sí mismo
        }

        return $this->isAdmin($user);
    }

    public function forceDelete(User $user, Model $modelInstance): bool
    {
        return false; // SF-04/SF-07: Nunca eliminar físicamente usuarios vía Policy
    }
}
