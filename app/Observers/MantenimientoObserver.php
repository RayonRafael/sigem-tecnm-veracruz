<?php

namespace App\Observers;

use App\Enums\EstadoInventario;
use App\Enums\EstadoMantenimiento;
use App\Models\HistorialEstado;
use App\Models\Mantenimiento;
use App\Models\User;
use App\Services\SafeDeleteService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MantenimientoObserver
{
    public function deleting(Mantenimiento $mantenimiento): void
    {
        $motivo = SafeDeleteService::verificar($mantenimiento);
        if ($motivo !== null) {
            throw ValidationException::withMessages(['eliminar' => [$motivo]]);
        }
    }

    // Cuando se CREA un nuevo mantenimiento
    public function created(Mantenimiento $mantenimiento): void
    {
        if ($mantenimiento->estado === EstadoMantenimiento::EnProceso->value) {
            DB::transaction(function () use ($mantenimiento) {
                $mantenimiento->inventario?->update([
                    'estado' => EstadoInventario::EnMantenimiento->value,
                ]);
            });
        }
    }

    // Cuando se ACTUALIZA un mantenimiento
    public function updated(Mantenimiento $mantenimiento): void
    {
        if ($mantenimiento->isDirty('estado')) {
            DB::transaction(function () use ($mantenimiento) {
                $estadoNuevo = $mantenimiento->estado;

                if ($estadoNuevo === EstadoMantenimiento::EnProceso->value) {
                    $mantenimiento->inventario?->update([
                        'estado' => EstadoInventario::EnMantenimiento->value,
                    ]);
                } elseif ($estadoNuevo === EstadoMantenimiento::Completado->value) {
                    $inventario = $mantenimiento->inventario;
                    if ($inventario) {
                        $inventario->update([
                            'estado' => $inventario->area_id !== null
                                ? EstadoInventario::Asignado->value
                                : EstadoInventario::Disponible->value,
                        ]);
                    }
                } elseif ($estadoNuevo === EstadoMantenimiento::Cancelado->value) {
                    $inventario = $mantenimiento->inventario;
                    if ($inventario && $inventario->estado === EstadoInventario::EnMantenimiento->value) {
                        $estadoAnterior = $inventario->estado;
                        $inventario->skipHistorialObserver = true;
                        $inventario->update([
                            'estado' => EstadoInventario::Disponible->value,
                        ]);

                        $userId = auth()->id()
                            ?? $mantenimiento->id_usuario_solicita
                            ?? $inventario->id_usuario
                            ?? User::where('email', 'admin@tecnm.edu.mx')->value('id')
                            ?? User::first()?->id;

                        if ($userId) {
                            HistorialEstado::create([
                                'id_inventario' => $inventario->id_inventario,
                                'id_usuario' => $userId,
                                'estado_anterior' => $estadoAnterior,
                                'estado_nuevo' => EstadoInventario::Disponible->value,
                                'motivo_cambio' => 'Mantenimiento rechazado: equipo restaurado a Disponible',
                                'ubicacion_fisica' => $inventario->ubicacion_fisica,
                                'fecha_cambio' => now(),
                            ]);
                        }
                    }
                }
            });
        }
    }
}
