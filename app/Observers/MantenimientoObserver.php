<?php

namespace App\Observers;

use App\Enums\EstadoInventario;
use App\Enums\EstadoMantenimiento;
use App\Models\HistorialEstado;
use App\Models\Inventario;
use App\Models\Mantenimiento;
use App\Models\User;
use App\Services\NotificationService;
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

    /**
     * Al crear un mantenimiento activo (Pendiente Revision Admin o En proceso),
     * bloquea inmediatamente el equipo en estado 'En Mantenimiento' (FN-06).
     */
    public function created(Mantenimiento $mantenimiento): void
    {
        $esActivo = in_array($mantenimiento->estado, [
            EstadoMantenimiento::PendienteRevisionAdmin->value,
            EstadoMantenimiento::EnProceso->value,
        ], true);

        if (! $esActivo) {
            return;
        }

        $ejecutar = static function () use ($mantenimiento): void {
            $inventario = $mantenimiento->inventario()->lockForUpdate()->first();
            if (! $inventario || $inventario->estado === EstadoInventario::EnMantenimiento->value) {
                return;
            }

            $estadoAnterior = $inventario->estado ?? EstadoInventario::Disponible->value;
            $inventario->skipHistorialObserver = true;
            $inventario->update([
                'estado' => EstadoInventario::EnMantenimiento->value,
            ]);

            $userId = self::resolverUsuarioId($mantenimiento, $inventario);
            if ($userId) {
                HistorialEstado::create([
                    'id_inventario' => $inventario->id_inventario,
                    'id_usuario' => $userId,
                    'estado_anterior' => $estadoAnterior,
                    'estado_nuevo' => EstadoInventario::EnMantenimiento->value,
                    'motivo_cambio' => "Mantenimiento #{$mantenimiento->id_mantenimiento} creado ({$mantenimiento->tipo_mantenimiento})",
                    'ubicacion_fisica' => $inventario->ubicacion_fisica,
                    'fecha_cambio' => now(),
                ]);
            }
        };

        DB::transactionLevel() > 0 ? $ejecutar() : DB::transaction($ejecutar);

        if ($mantenimiento->estado === EstadoMantenimiento::PendienteRevisionAdmin->value) {
            $solicitante = $mantenimiento->usuarioSolicita?->name ?? auth()->user()?->name ?? 'Usuario';
            $codigo = $mantenimiento->inventario?->codigo ?? $mantenimiento->inventario?->num_serie ?? ('#' . $mantenimiento->id_inventario);
            $falla = \Illuminate\Support\Str::limit((string) ($mantenimiento->descripcion_falla ?? ''), 120);

            NotificationService::notifyAdmins('mantenimiento', [
                'titulo' => 'Nuevo reporte de mantenimiento',
                'mensaje' => "{$solicitante} reportó {$codigo}: {$falla}",
                'mantenimiento_id' => $mantenimiento->id_mantenimiento,
                'action_url' => '/admin/mantenimientos',
            ]);
        }
    }

    /**
     * Sincroniza el estado del inventario ante transiciones de estado del mantenimiento (FN-05, FN-13).
     */
    public function updated(Mantenimiento $mantenimiento): void
    {
        $cambioEquipo = $mantenimiento->isDirty('id_inventario');
        $cambioEstado = $mantenimiento->isDirty('estado');

        if (! $cambioEquipo && ! $cambioEstado) {
            return;
        }

        $ejecutar = static function () use ($mantenimiento, $cambioEquipo, $cambioEstado): void {
            // Si cambió el equipo asociado en edición (ej. Pendiente Revision Admin), liberar el anterior y bloquear el nuevo
            if ($cambioEquipo) {
                $anteriorId = $mantenimiento->getOriginal('id_inventario');
                $nuevoId = $mantenimiento->id_inventario;

                if ($anteriorId && (int) $anteriorId !== (int) $nuevoId) {
                    $equipoAnterior = Inventario::whereKey($anteriorId)->lockForUpdate()->first();
                    if ($equipoAnterior && $equipoAnterior->estado === EstadoInventario::EnMantenimiento->value) {
                        $tieneOtroActivoAnterior = $equipoAnterior->mantenimientos()
                            ->whereKeyNot($mantenimiento->getKey())
                            ->whereIn('estado', [
                                EstadoMantenimiento::PendienteRevisionAdmin->value,
                                EstadoMantenimiento::EnProceso->value,
                            ])
                            ->exists();

                        if (! $tieneOtroActivoAnterior) {
                            $estadoRestaurado = $equipoAnterior->area_id !== null
                                ? EstadoInventario::Asignado->value
                                : EstadoInventario::Disponible->value;

                            $equipoAnterior->skipHistorialObserver = true;
                            $equipoAnterior->update(['estado' => $estadoRestaurado]);

                            $userId = self::resolverUsuarioId($mantenimiento, $equipoAnterior);
                            if ($userId) {
                                HistorialEstado::create([
                                    'id_inventario' => $equipoAnterior->id_inventario,
                                    'id_usuario' => $userId,
                                    'estado_anterior' => EstadoInventario::EnMantenimiento->value,
                                    'estado_nuevo' => $estadoRestaurado,
                                    'motivo_cambio' => "Mantenimiento #{$mantenimiento->id_mantenimiento} reasignado a otro equipo",
                                    'ubicacion_fisica' => $equipoAnterior->ubicacion_fisica,
                                    'fecha_cambio' => now(),
                                ]);
                            }
                        }
                    }
                }

                $mantenimientoSigueActivo = in_array($mantenimiento->estado, [
                    EstadoMantenimiento::PendienteRevisionAdmin->value,
                    EstadoMantenimiento::EnProceso->value,
                ], true);

                if ($nuevoId && $mantenimientoSigueActivo) {
                    $equipoNuevo = Inventario::whereKey($nuevoId)->lockForUpdate()->first();
                    if ($equipoNuevo && $equipoNuevo->estado !== EstadoInventario::EnMantenimiento->value) {
                        $estadoPrevioNuevo = $equipoNuevo->estado ?? EstadoInventario::Disponible->value;
                        $equipoNuevo->skipHistorialObserver = true;
                        $equipoNuevo->update(['estado' => EstadoInventario::EnMantenimiento->value]);

                        $userId = self::resolverUsuarioId($mantenimiento, $equipoNuevo);
                        if ($userId) {
                            HistorialEstado::create([
                                'id_inventario' => $equipoNuevo->id_inventario,
                                'id_usuario' => $userId,
                                'estado_anterior' => $estadoPrevioNuevo,
                                'estado_nuevo' => EstadoInventario::EnMantenimiento->value,
                                'motivo_cambio' => "Mantenimiento #{$mantenimiento->id_mantenimiento} asignado ({$mantenimiento->tipo_mantenimiento})",
                                'ubicacion_fisica' => $equipoNuevo->ubicacion_fisica,
                                'fecha_cambio' => now(),
                            ]);
                        }
                    }
                }
            }

            if (! $cambioEstado) {
                return;
            }

            $estadoNuevo = $mantenimiento->estado;
            $inventario = $mantenimiento->inventario()->lockForUpdate()->first();
            if (! $inventario) {
                return;
            }

            if ($estadoNuevo === EstadoMantenimiento::EnProceso->value) {
                if ($inventario->estado !== EstadoInventario::EnMantenimiento->value) {
                    $inventario->update([
                        'estado' => EstadoInventario::EnMantenimiento->value,
                    ]);
                }

                return;
            }

            $tieneOtroActivo = $inventario->mantenimientos()
                ->whereKeyNot($mantenimiento->getKey())
                ->whereIn('estado', [
                    EstadoMantenimiento::PendienteRevisionAdmin->value,
                    EstadoMantenimiento::EnProceso->value,
                ])
                ->exists();

            if ($tieneOtroActivo) {
                return;
            }

            $estadoRestaurado = $inventario->area_id !== null
                ? EstadoInventario::Asignado->value
                : EstadoInventario::Disponible->value;

            if ($estadoNuevo === EstadoMantenimiento::Completado->value) {
                $inventario->update([
                    'estado' => $estadoRestaurado,
                ]);
            } elseif ($estadoNuevo === EstadoMantenimiento::Cancelado->value) {
                if ($inventario->estado === EstadoInventario::EnMantenimiento->value) {
                    $estadoAnterior = $inventario->estado;
                    $inventario->skipHistorialObserver = true;
                    $inventario->update([
                        'estado' => $estadoRestaurado,
                    ]);

                    $userId = self::resolverUsuarioId($mantenimiento, $inventario);
                    if ($userId) {
                        HistorialEstado::create([
                            'id_inventario' => $inventario->id_inventario,
                            'id_usuario' => $userId,
                            'estado_anterior' => $estadoAnterior,
                            'estado_nuevo' => $estadoRestaurado,
                            'motivo_cambio' => "Mantenimiento rechazado: equipo restaurado a {$estadoRestaurado}",
                            'ubicacion_fisica' => $inventario->ubicacion_fisica,
                            'fecha_cambio' => now(),
                        ]);
                    }
                }
            }
        };

        DB::transactionLevel() > 0 ? $ejecutar() : DB::transaction($ejecutar);
    }

    private static function resolverUsuarioId(Mantenimiento $mantenimiento, $inventario): ?int
    {
        return auth()->id()
            ?? $mantenimiento->id_usuario_solicita
            ?? $inventario?->id_usuario
            ?? User::where('email', 'admin@tecnm.edu.mx')->value('id')
            ?? User::first()?->id;
    }
}
