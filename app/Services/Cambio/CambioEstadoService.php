<?php

namespace App\Services\Cambio;

use App\Enums\EstadoInventario;
use App\Enums\EstadoMantenimiento;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\HistorialEstado;
use App\Models\Inventario;
use App\Models\Mantenimiento;
use App\Support\UbicacionHelper;
use Illuminate\Validation\ValidationException;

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
            // FN-09: Limpiar área y salón al cambiar departamento para evitar jerarquía inconsistente
            $record->area_id = null;
            $record->salon_id = null;
            if ($ubicacionNueva = UbicacionHelper::construir($deptoId, null, $record->aula, null)) {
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

    public static function enviarAMantenimiento(Inventario $record, array $ctx, ?int $userId, string $estadoAnterior): void
    {
        // FN-06: Validar que el equipo no tenga mantenimiento activo y sea elegible
        $mantenimientoActivo = $record->mantenimientos()
            ->whereIn('estado', [
                EstadoMantenimiento::PendienteRevisionAdmin->value,
                EstadoMantenimiento::EnProceso->value,
            ])
            ->exists();

        if ($mantenimientoActivo) {
            throw ValidationException::withMessages([
                'estado' => ['El equipo ya tiene un mantenimiento activo.'],
            ]);
        }

        if (in_array(EstadoInventario::normalize($record->estado), [
            EstadoInventario::DadoDeBaja->value,
            EstadoInventario::SolicitudDeBaja->value,
            EstadoInventario::DevueltoAProveedor->value,
        ], true)) {
            throw ValidationException::withMessages([
                'estado' => ["El equipo en estado \"{$record->estado}\" no puede recibir mantenimiento."],
            ]);
        }

        $tipoMant = in_array($ctx['tipo_servicio'] ?? null, ['Preventivo', 'Correctivo', 'Mejora'], true)
            ? $ctx['tipo_servicio']
            : 'Preventivo';

        $esAdmin = (bool) auth()->user()?->esAdmin();
        $tipoServicio = auth()->user()?->esServicioSocial()
            ? 'Servicio Social'
            : 'Personal Técnico';

        $payload = [
            'id_inventario' => $record->id_inventario,
            'id_usuario_solicita' => $userId ?? auth()->id(),
            'tipo_mantenimiento' => $tipoMant,
            'tipo_servicio' => $tipoServicio,
            'nombre_tecnico' => $ctx['user_model']?->name ?? auth()->user()?->name ?? 'Personal Técnico',
            'descripcion_falla' => $ctx['descripcion_falla'] ?? 'Enviado desde cambio masivo',
            'fecha_solicitud' => now(),
            'estado' => $esAdmin
                ? EstadoMantenimiento::EnProceso->value
                : EstadoMantenimiento::PendienteRevisionAdmin->value,
            'observaciones' => $ctx['motivo'] ?? null,
        ];
        if ($esAdmin) {
            $payload['fecha_inicio'] = now();
        }

        Mantenimiento::create($payload);

        // MantenimientoObserver::created() ya bloquea el equipo en 'En Mantenimiento' y registra HistorialEstado.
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

    public static function devolverAProveedor(Inventario $record, array $ctx = [], ?int $userId = null, ?string $estadoAnterior = null): void
    {
        // FN-14: Validar que el equipo sea realmente Rentado antes de devolver a proveedor
        if ($record->tipo_propiedad !== 'Rentado') {
            throw ValidationException::withMessages([
                'estado' => ['Solo los equipos rentados pueden devolverse al proveedor.'],
            ]);
        }

        $estadoAnterior ??= $record->estado ?? EstadoInventario::Disponible->value;
        $userId ??= auth()->id();

        $specs = is_array($record->especificaciones) ? $record->especificaciones : [];
        if (! empty($ctx['motivo_devolucion'])) {
            $specs['motivo_devolucion'] = $ctx['motivo_devolucion'];
        }

        $updatePayload = [
            'estado' => EstadoInventario::DevueltoAProveedor->value,
            'especificaciones' => $specs,
        ];
        if (! empty($ctx['proveedor_id'])) {
            $updatePayload['id_proveedor'] = $ctx['proveedor_id'];
        }

        $record->skipHistorialObserver = true;
        $record->update($updatePayload);

        $provNombre = ! empty($ctx['proveedor_id']) ? (($ctx['proveedor_model'] ?? null)?->nombre_empresa ?? "Proveedor #{$ctx['proveedor_id']}") : 'Proveedor';
        $motivoDev = $ctx['motivo_devolucion'] ?? 'Devolución a proveedor';
        self::registrarHistorial($record, $userId, $estadoAnterior, EstadoInventario::DevueltoAProveedor->value, "Devuelto a {$provNombre}: {$motivoDev}");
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
