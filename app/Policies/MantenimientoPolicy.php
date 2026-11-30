<?php

namespace App\Policies;

use App\Models\Mantenimiento;
use App\Models\User;

class MantenimientoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('mantenimiento.ver');
    }

    public function view(User $user, Mantenimiento $mantenimiento): bool
    {
        return $user->hasPermissionTo('mantenimiento.ver')
            && (int) $mantenimiento->id_usuario_solicita === (int) $user->id;
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('mantenimiento.crear');
    }

    public function update(User $user, Mantenimiento $mantenimiento): bool
    {
        if ($user->hasRole('Administrador') || $user->hasRole('Admin') || $user->tipo_usuario === 'Administrador') {
            return true;
        }

        $estadosEditables = ['Solicitado', 'Pendiente Revision Admin'];

        return $user->hasPermissionTo('mantenimiento.editar')
            && (int) $mantenimiento->id_usuario_solicita === (int) $user->id
            && in_array($mantenimiento->estado, $estadosEditables, true);
    }

    public function delete(User $user, Mantenimiento $mantenimiento): bool
    {
        return $user->hasPermissionTo('mantenimiento.completar');
    }

    public function restore(User $user, Mantenimiento $mantenimiento): bool
    {
        return false;
    }

    public function forceDelete(User $user, Mantenimiento $mantenimiento): bool
    {
        return false;
    }
}
