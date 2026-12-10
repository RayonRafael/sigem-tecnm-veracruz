<?php

namespace App\Policies;

use App\Enums\EstadoMantenimiento;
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
        if ($user->esAdmin()) {
            return true;
        }

        return $user->hasPermissionTo('mantenimiento.ver')
            && (int) $mantenimiento->id_usuario_solicita === (int) $user->id;
    }

    public function create(User $user): bool
    {
        return $user->hasPermissionTo('mantenimiento.crear');
    }

    public function update(User $user, Mantenimiento $mantenimiento): bool
    {
        // FN-07: Ningún rol (incluido Admin) puede editar mantenimientos cerrados (Completado/Cancelado)
        if (in_array($mantenimiento->estado, [
            EstadoMantenimiento::Completado->value,
            EstadoMantenimiento::Cancelado->value,
        ], true)) {
            return false;
        }

        if ($user->esAdmin()) {
            return true;
        }

        return $user->hasPermissionTo('mantenimiento.editar')
            && (int) $mantenimiento->id_usuario_solicita === (int) $user->id
            && $mantenimiento->estado === EstadoMantenimiento::PendienteRevisionAdmin->value;
    }

    public function delete(User $user, Mantenimiento $mantenimiento): bool
    {
        return false; // SF-07: Solo cancelar, nunca eliminar físicamente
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
