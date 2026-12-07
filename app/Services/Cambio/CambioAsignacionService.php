<?php

namespace App\Services\Cambio;

use App\Enums\EstadoInventario;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\HistorialEstado;
use App\Models\Inventario;

/**
 * Ejecuta cambios de área, asignaciones/reasignaciones y actualizaciones de ubicación en lote (COD-02).
 */
class CambioAsignacionService
{
    public static function aplicarCambioArea(Inventario $record, array $ctx, bool $esAdmin, ?int $userId): void
    {
        $deptoFinal = $ctx['depto_destino_id'] ?: $record->departamento_id;
        $areaFinal = $ctx['nueva_area_id'] ?: $record->area_id;

        if ($esAdmin) {
            $record->cambiarAreaDirecto($deptoFinal, $areaFinal, null, null, $ctx['motivo'], $userId);
        } else {
            $record->solicitarCambioArea($deptoFinal, $areaFinal, null, null, $ctx['motivo'], $userId);
        }

        $specs = is_array($record->especificaciones) ? $record->especificaciones : [];
        $specs['cambio_origen_depto'] = $record->departamento?->nombre;
        $specs['cambio_origen_area'] = $record->area?->nombre;
        $specs['cambio_destino_depto'] = $ctx['depto_model']?->nombre ?? ($deptoFinal ? Departamento::find($deptoFinal)?->nombre : null);
        $specs['cambio_destino_area'] = $ctx['area_model']?->nombre ?? ($areaFinal ? Area::find($areaFinal)?->nombre : null);
        if ($ctx['nueva_aula']) {
            $specs['cambio_nueva_aula'] = $ctx['nueva_aula'];
            $specs['aula'] = $ctx['nueva_aula'];
            $record->aula = $ctx['nueva_aula'];
        }
        $specs['cambio_motivo'] = $ctx['motivo'];
        $specs['fecha_cambio'] = now()->toDateString();

        $record->skipHistorialObserver = true;
        $record->salon_id = null;
        $record->especificaciones = $specs;
        $record->save();
    }

    public static function aplicarAsignacion(Inventario $record, array $ctx, bool $esAdmin, ?int $userId, string $estadoAnterior): void
    {
        $specs = is_array($record->especificaciones) ? $record->especificaciones : [];
        $receptorNombre = '';
        if ($receptor = $ctx['receptor_model']) {
            $receptorNombre = trim("{$receptor->nombre} {$receptor->apellido_paterno} {$receptor->apellido_materno}");
            $specs['id_receptor'] = $receptor->id_receptor;
            $specs['receptor_nombre'] = $receptorNombre;
        }

        if ($ctx['nueva_area_id']) {
            $deptoFinal = $ctx['depto_destino_id'] ?: $record->departamento_id;
            if ($esAdmin) {
                $record->cambiarAreaDirecto($deptoFinal, $ctx['nueva_area_id'], null, null, $ctx['motivo'], $userId);
            } else {
                $record->solicitarCambioArea($deptoFinal, $ctx['nueva_area_id'], null, null, $ctx['motivo'], $userId);
            }
            $record->salon_id = null;
        }

        $updateAsignacion = [
            'fecha_asignacion' => now(),
            'especificaciones' => $specs,
        ];
        if ($esAdmin || ! $ctx['nueva_area_id']) {
            $updateAsignacion['estado'] = $ctx['nuevo_estado'];
        }
        $record->skipHistorialObserver = true;
        $record->update($updateAsignacion);

        $detalleAsignacion = $receptorNombre ? " a {$receptorNombre}" : '';
        HistorialEstado::create([
            'id_inventario' => $record->id_inventario,
            'id_usuario' => $userId,
            'estado_anterior' => $estadoAnterior,
            'estado_nuevo' => $ctx['nuevo_estado'],
            'motivo_cambio' => "{$ctx['nuevo_estado']}{$detalleAsignacion}: {$ctx['motivo']}",
            'ubicacion_fisica' => $record->ubicacion_fisica,
            'fecha_cambio' => now(),
        ]);
    }

    public static function aplicarCambioGenerico(Inventario $record, array $ctx, bool $esAdmin, ?int $userId, string $estadoAnterior): void
    {
        if ($ctx['nueva_area_id']) {
            $deptoFinal = $ctx['depto_destino_id'] ?: $record->departamento_id;

            if ($esAdmin) {
                $record->cambiarAreaDirecto($deptoFinal, $ctx['nueva_area_id'], null, null, $ctx['motivo'], $userId);
            } else {
                $record->solicitarCambioArea($deptoFinal, $ctx['nueva_area_id'], null, null, $ctx['motivo'], $userId);
            }

            $record->skipHistorialObserver = true;
            $record->salon_id = null;
            if ($ctx['nueva_aula']) {
                $specs = is_array($record->especificaciones) ? $record->especificaciones : [];
                $specs['aula'] = $ctx['nueva_aula'];
                $record->aula = $ctx['nueva_aula'];
                $record->especificaciones = $specs;
            }
            $record->save();
        }

        if ($ctx['nuevo_estado'] && $record->estado !== EstadoInventario::CambioDeArea->value) {
            $record->skipHistorialObserver = true;
            $record->update(['estado' => $ctx['nuevo_estado']]);

            HistorialEstado::create([
                'id_inventario' => $record->id_inventario,
                'id_usuario' => $userId,
                'estado_anterior' => $estadoAnterior,
                'estado_nuevo' => $ctx['nuevo_estado'],
                'motivo_cambio' => "Cambio masivo de estado a {$ctx['nuevo_estado']}: {$ctx['motivo']}",
                'ubicacion_fisica' => $record->ubicacion_fisica,
                'fecha_cambio' => now(),
            ]);
        }
    }
}
