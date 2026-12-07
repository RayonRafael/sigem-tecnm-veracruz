<?php

namespace App\Services\Cambio;

use App\Enums\EstadoInventario;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\HistorialEstado;
use App\Models\Inventario;
use App\Models\Mantenimiento;
use App\Support\UbicacionHelper;

/**
 * Ejecuta transiciones de estado y modificaciones masivas sobre registros de inventario (COD-02).
 */
class CambioEstadoService
{
    public static function aplicarModificacionCampo(
        Inventario $record,
        string $campo,
        array $data,
        bool $esAdmin,
        ?int $userId,
        ?string $fallbackValor,
        ?Area $areaPreload,
        ?Departamento $deptoPreload
    ): bool {
        $estadoAnterior = $record->estado ?? EstadoInventario::Disponible->value;

        if ($campo === 'estado') {
            $nuevoEstado = $data['nuevo_estado'];
            if ($nuevoEstado === EstadoInventario::DadoDeBaja->value) {
                $esAdmin
                    ? $record->darBajaDirecta('Modificación masiva', 'Actualización de estado masiva', $userId)
                    : $record->solicitarBaja('Modificación masiva', 'Actualización de estado masiva', $userId);
            } else {
                $record->skipHistorialObserver = true;
                $record->update(['estado' => $nuevoEstado]);
                self::registrarHistorial($record, $userId, $estadoAnterior, $nuevoEstado, "Modificación masiva de estado a {$nuevoEstado}");
            }

            return true;
        }

        if ($campo === 'area') {
            $areaId = $data['nueva_area_id'];
            $deptoId = $areaPreload?->id_departamento ?? $record->departamento_id;
            $record->skipHistorialObserver = true;
            $record->departamento_id = $deptoId;
            $record->area_id = $areaId;
            if ($ubicacionNueva = UbicacionHelper::construir($deptoId, $areaId, $record->aula ?: $record->salon_id, null)) {
                $record->ubicacion_fisica = substr($ubicacionNueva, 0, 150);
            }
            $record->save();
            self::registrarHistorial($record, $userId, $estadoAnterior, $record->estado, 'Modificación masiva de área: ' . ($areaPreload?->nombre ?? 'Nueva área'));

            return true;
        }

        if ($campo === 'departamento') {
            $deptoId = $data['nuevo_departamento_id'];
            $record->skipHistorialObserver = true;
            $record->departamento_id = $deptoId;
            if ($ubicacionNueva = UbicacionHelper::construir($deptoId, $record->area_id, $record->aula ?: $record->salon_id, null)) {
                $record->ubicacion_fisica = substr($ubicacionNueva, 0, 150);
            }
            $record->save();
            self::registrarHistorial($record, $userId, $estadoAnterior, $record->estado, 'Modificación masiva de departamento: ' . ($deptoPreload?->nombre ?? 'Nuevo depto'));

            return true;
        }

        if ($campo === 'ubicacion_fisica') {
            $ubicacion = $data['nueva_ubicacion_fisica'];
            $record->skipHistorialObserver = true;
            $record->update(['ubicacion_fisica' => substr($ubicacion, 0, 150)]);
            self::registrarHistorial($record, $userId, $estadoAnterior, $record->estado, "Modificación masiva de ubicación: {$ubicacion}");

            return true;
        }

        if ($campo === 'tipo_propiedad') {
            $nuevoTipo = $data['nuevo_tipo_propiedad'] ?? $fallbackValor;
            if (in_array($nuevoTipo, ['Propio', 'Rentado'], true)) {
                $propiedadAnt = $record->tipo_propiedad ?? 'Propio';
                $record->skipHistorialObserver = true;
                $record->update(['tipo_propiedad' => $nuevoTipo]);
                self::registrarHistorial($record, $userId, $estadoAnterior, $record->estado, "Modificación masiva de propiedad: {$propiedadAnt} → {$nuevoTipo}");

                return true;
            }
        }

        return false;
    }

    /**
     * Aplica una transición de cambio masivo a un equipo. Retorna false si el equipo debe omitirse.
     */
    public static function aplicarCambioRegistro(Inventario $record, array $ctx, bool $esAdmin, ?int $userId, string $propiedadActual): bool
    {
        $estadoAnterior = $record->estado ?? EstadoInventario::Disponible->value;
        $nuevoEstado = $ctx['nuevo_estado'];

        if ($nuevoEstado === 'Cambio de propiedad') {
            if (! $esAdmin) {
                return false;
            }
            if ($ctx['nuevo_tipo_propiedad']) {
                $record->skipHistorialObserver = true;
                $record->update(['tipo_propiedad' => $ctx['nuevo_tipo_propiedad']]);
                self::registrarHistorial(
                    $record,
                    $userId,
                    $record->estado,
                    $record->estado,
                    "Cambio de propiedad de {$propiedadActual} a: {$ctx['nuevo_tipo_propiedad']}. {$ctx['motivo']}"
                );
            }
        } elseif ($nuevoEstado === EstadoInventario::CambioDeArea->value) {
            CambioAsignacionService::aplicarCambioArea($record, $ctx, $esAdmin, $userId);
        } elseif ($nuevoEstado === EstadoInventario::DadoDeBaja->value) {
            $esAdmin
                ? $record->darBajaDirecta($ctx['motivo_baja'], $ctx['descripcion_baja'], $userId)
                : $record->solicitarBaja($ctx['motivo_baja'], $ctx['descripcion_baja'], $userId);
        } elseif ($nuevoEstado === EstadoInventario::SolicitudDeBaja->value) {
            $record->solicitarBaja($ctx['motivo_baja'], $ctx['descripcion_baja'], $userId);
        } elseif ($nuevoEstado === EstadoInventario::EnMantenimiento->value) {
            self::enviarAMantenimiento($record, $ctx, $userId, $estadoAnterior);
        } elseif ($nuevoEstado === EstadoInventario::Danado->value) {
            self::marcarComoDanado($record, $ctx, $userId, $estadoAnterior);
        } elseif ($nuevoEstado === EstadoInventario::DevueltoAProveedor->value) {
            if (! $esAdmin) {
                return false;
            }
            self::devolverAProveedor($record, $ctx, $userId, $estadoAnterior);
        } elseif (in_array($nuevoEstado, [EstadoInventario::Asignado->value, EstadoInventario::Reasignado->value], true)) {
            CambioAsignacionService::aplicarAsignacion($record, $ctx, $esAdmin, $userId, $estadoAnterior);
        } else {
            CambioAsignacionService::aplicarCambioGenerico($record, $ctx, $esAdmin, $userId, $estadoAnterior);
        }

        if ($nuevoEstado !== 'Cambio de propiedad' && $ctx['nuevo_tipo_propiedad'] && in_array($ctx['nuevo_tipo_propiedad'], ['Propio', 'Rentado'], true)) {
            $propiedadAnt = $record->tipo_propiedad ?? 'Propio';
            if ($propiedadAnt !== $ctx['nuevo_tipo_propiedad']) {
                $record->skipHistorialObserver = true;
                $record->update(['tipo_propiedad' => $ctx['nuevo_tipo_propiedad']]);
                self::registrarHistorial(
                    $record,
                    $userId,
                    $record->estado,
                    $record->estado,
                    "Cambio masivo de propiedad: {$propiedadAnt} → {$ctx['nuevo_tipo_propiedad']}: {$ctx['motivo']}"
                );
            }
        }

        return true;
    }

    protected static function enviarAMantenimiento(Inventario $record, array $ctx, ?int $userId, string $estadoAnterior): void
    {
        $record->skipHistorialObserver = true;
        $record->update(['estado' => EstadoInventario::EnMantenimiento->value]);

        $tipoMant = in_array($ctx['tipo_servicio'], ['Preventivo', 'Correctivo', 'Mejora'], true) ? $ctx['tipo_servicio'] : 'Preventivo';

        Mantenimiento::create([
            'id_inventario' => $record->id_inventario,
            'id_usuario_solicita' => $userId,
            'tipo_mantenimiento' => $tipoMant,
            'tipo_servicio' => 'Personal Técnico',
            'nombre_tecnico' => $ctx['user_model']?->name ?? 'Personal Técnico',
            'descripcion_falla' => $ctx['descripcion_falla'],
            'fecha_solicitud' => now(),
            'fecha_inicio' => now(),
            'estado' => 'Solicitado',
            'observaciones' => $ctx['motivo'],
        ]);

        self::registrarHistorial($record, $userId, $estadoAnterior, EstadoInventario::EnMantenimiento->value, "Enviado a mantenimiento masivo ({$tipoMant}): {$ctx['descripcion_falla']}");
    }

    protected static function marcarComoDanado(Inventario $record, array $ctx, ?int $userId, string $estadoAnterior): void
    {
        $specs = is_array($record->especificaciones) ? $record->especificaciones : [];
        if ($ctx['descripcion_dano']) {
            $specs['descripcion_dano'] = $ctx['descripcion_dano'];
        }
        if ($ctx['nivel_dano']) {
            $specs['nivel_dano'] = $ctx['nivel_dano'];
        }

        $record->skipHistorialObserver = true;
        $record->update([
            'estado' => EstadoInventario::Danado->value,
            'especificaciones' => $specs,
        ]);

        self::registrarHistorial($record, $userId, $estadoAnterior, EstadoInventario::Danado->value, "Marcado como dañado ({$ctx['nivel_dano']}): " . ($ctx['descripcion_dano'] ?: $ctx['motivo']));
    }

    protected static function devolverAProveedor(Inventario $record, array $ctx, ?int $userId, string $estadoAnterior): void
    {
        $specs = is_array($record->especificaciones) ? $record->especificaciones : [];
        if ($ctx['motivo_devolucion']) {
            $specs['motivo_devolucion'] = $ctx['motivo_devolucion'];
        }

        $updatePayload = [
            'estado' => EstadoInventario::DevueltoAProveedor->value,
            'especificaciones' => $specs,
        ];
        if ($ctx['proveedor_id']) {
            $updatePayload['id_proveedor'] = $ctx['proveedor_id'];
        }

        $record->skipHistorialObserver = true;
        $record->update($updatePayload);

        $provNombre = $ctx['proveedor_id'] ? ($ctx['proveedor_model']?->nombre_empresa ?? "Proveedor #{$ctx['proveedor_id']}") : 'Proveedor';
        self::registrarHistorial($record, $userId, $estadoAnterior, EstadoInventario::DevueltoAProveedor->value, "Devuelto a {$provNombre}: {$ctx['motivo_devolucion']}");
    }

    protected static function registrarHistorial(Inventario $record, ?int $userId, ?string $anterior, ?string $nuevo, string $motivo): void
    {
        HistorialEstado::create([
            'id_inventario' => $record->id_inventario,
            'id_usuario' => $userId,
            'estado_anterior' => $anterior,
            'estado_nuevo' => $nuevo,
            'motivo_cambio' => $motivo,
            'ubicacion_fisica' => $record->ubicacion_fisica,
            'fecha_cambio' => now(),
        ]);
    }
}
