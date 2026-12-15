<?php

namespace App\Services;

use App\Enums\EstadoInventario;
use App\Enums\EstadoMantenimiento;
use App\Models\HistorialEstado;
use App\Models\Inventario;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventarioBajaService
{
    public static function darBajaDirecta(
        Inventario $inventario,
        string $motivo,
        string $observaciones,
        ?int $usuarioId = null,
        array $datosAdicionales = []
    ): void {
        self::validarElegibleParaBaja($inventario);

        DB::transaction(function () use ($inventario, $motivo, $observaciones, $usuarioId, $datosAdicionales) {
            $userId = $inventario->resolverUsuarioId($usuarioId);
            $estadoAnterior = $inventario->estado ?? EstadoInventario::Disponible->value;

            $payload = [
                'estado' => EstadoInventario::DadoDeBaja->value,
                'fecha_baja' => now(),
                'motivo_baja' => $motivo,
                'observaciones_baja' => $observaciones,
                'id_usuario_baja' => $userId,
            ];

            if (! empty($datosAdicionales)) {
                $payload['especificaciones'] = self::aplicarDatosBajaEnEspecificaciones($inventario, $datosAdicionales);
            }

            $inventario->update($payload);

            HistorialEstado::create([
                'id_inventario' => $inventario->id_inventario,
                'id_usuario' => $userId,
                'estado_anterior' => $estadoAnterior,
                'estado_nuevo' => EstadoInventario::DadoDeBaja->value,
                'motivo_cambio' => "Baja directa: {$motivo}",
                'ubicacion_fisica' => $inventario->ubicacion_fisica,
                'fecha_cambio' => now(),
            ]);
        });
    }

    public static function solicitarBaja(
        Inventario $inventario,
        string $motivo,
        string $observaciones,
        ?int $usuarioId = null,
        array $datosAdicionales = []
    ): void {
        if (in_array($inventario->estado, [
            EstadoInventario::DadoDeBaja->value,
            EstadoInventario::SolicitudDeBaja->value,
            EstadoInventario::CambioDeArea->value,
        ], true)) {
            throw new AuthorizationException('El equipo ya se encuentra en baja o con un trámite pendiente.');
        }

        if ($inventario->estado_registro !== 'Aprobado' || ! $inventario->aprobado) {
            throw ValidationException::withMessages([
                'estado' => ['No se puede solicitar baja de un equipo que no ha sido aprobado. Primero espera la aprobación del alta.'],
            ]);
        }

        self::validarElegibleParaBaja($inventario);

        DB::transaction(function () use ($inventario, $motivo, $observaciones, $usuarioId, $datosAdicionales) {
            $userId = $inventario->resolverUsuarioId($usuarioId);
            $estadoAnterior = $inventario->estado ?? EstadoInventario::Disponible->value;

            $payload = [
                'estado' => EstadoInventario::SolicitudDeBaja->value,
                'estado_previo_baja' => $estadoAnterior,
                'motivo_baja' => $motivo,
                'observaciones_baja' => $observaciones,
                'id_usuario_baja' => $userId,
            ];

            if (! empty($datosAdicionales)) {
                $payload['especificaciones'] = self::aplicarDatosBajaEnEspecificaciones($inventario, $datosAdicionales);
            }

            $inventario->update($payload);

            HistorialEstado::create([
                'id_inventario' => $inventario->id_inventario,
                'id_usuario' => $userId,
                'estado_anterior' => $estadoAnterior,
                'estado_nuevo' => EstadoInventario::SolicitudDeBaja->value,
                'motivo_cambio' => "Solicitud de baja: {$motivo}",
                'ubicacion_fisica' => $inventario->ubicacion_fisica,
                'fecha_cambio' => now(),
            ]);
        });

        $solicitanteNombre = ($usuarioId ? User::find($usuarioId)?->name : null) ?? auth()->user()?->name ?? 'Servicio Social';
        $codigo = $inventario->codigo ?: ($inventario->num_serie ?: ('#' . $inventario->id_inventario));

        NotificationService::notifyAdmins('solicitud_baja', [
            'titulo' => 'Nueva solicitud de baja',
            'mensaje' => "{$solicitanteNombre} solicita dar de baja {$codigo}: {$motivo}.",
            'inventario_id' => $inventario->id_inventario,
            'action_url' => '/admin',
        ]);
    }

    public static function aprobarBaja(Inventario $inventario, ?int $usuarioId = null): void
    {
        if ($inventario->estado !== EstadoInventario::SolicitudDeBaja->value) {
            throw ValidationException::withMessages([
                'estado' => ["Solo se puede aprobar una solicitud de baja (actual: {$inventario->estado})."],
            ]);
        }

        $solicitanteId = $inventario->id_usuario_baja;

        DB::transaction(function () use ($inventario, $usuarioId) {
            $userId = $inventario->resolverUsuarioId($usuarioId);
            $motivo = $inventario->motivo_baja ?? 'Sin motivo especificado';

            // G-07: Preservar id_usuario_baja (solicitante original) y registrar quién aprobó en especificaciones
            $specs = is_array($inventario->especificaciones) ? $inventario->especificaciones : [];
            $specs['baja_aprobada_por'] = $userId;
            $specs['baja_aprobada_at'] = now()->toDateTimeString();

            $payload = [
                'estado' => EstadoInventario::DadoDeBaja->value,
                'fecha_baja' => now(),
                'especificaciones' => $specs,
            ];
            if (! $inventario->id_usuario_baja) {
                $payload['id_usuario_baja'] = $userId;
            }

            $inventario->update($payload);

            HistorialEstado::create([
                'id_inventario' => $inventario->id_inventario,
                'id_usuario' => $userId,
                'estado_anterior' => EstadoInventario::SolicitudDeBaja->value,
                'estado_nuevo' => EstadoInventario::DadoDeBaja->value,
                'motivo_cambio' => "Baja aprobada: {$motivo}",
                'ubicacion_fisica' => $inventario->ubicacion_fisica,
                'fecha_cambio' => now(),
            ]);
        });

        if ($solicitanteId && (int) $solicitanteId !== (int) ($usuarioId ?? auth()->id())) {
            $codigo = $inventario->codigo ?: ($inventario->num_serie ?: ('#' . $inventario->id_inventario));
            NotificationService::notifyUser((int) $solicitanteId, 'baja_aprobada', [
                'titulo' => 'Solicitud de baja aprobada',
                'mensaje' => "Se aprobó la baja definitiva del equipo {$codigo}.",
                'inventario_id' => $inventario->id_inventario,
                'action_url' => '/servicio-social',
            ]);
        }
    }

    public static function rechazarBaja(Inventario $inventario, ?string $observaciones = null, ?int $usuarioId = null): void
    {
        if ($inventario->estado !== EstadoInventario::SolicitudDeBaja->value) {
            throw ValidationException::withMessages([
                'estado' => ["Solo se puede rechazar una solicitud de baja (actual: {$inventario->estado})."],
            ]);
        }

        $solicitanteId = $inventario->id_usuario_baja;

        DB::transaction(function () use ($inventario, $observaciones, $usuarioId) {
            $userId = $inventario->resolverUsuarioId($usuarioId);
            $estadoRestaurar = $inventario->estado_previo_baja ?? EstadoInventario::Disponible->value;
            $obsTexto = ! empty($observaciones) ? $observaciones : ($inventario->observaciones_baja ?? 'Sin observaciones');

            $inventario->update([
                'estado' => $estadoRestaurar,
                'estado_previo_baja' => null,
                'motivo_baja' => null,
                'observaciones_baja' => null,
                'id_usuario_baja' => null,
                'fecha_baja' => null,
                'especificaciones' => self::limpiarDatosBajaDeEspecificaciones($inventario),
            ]);

            HistorialEstado::create([
                'id_inventario' => $inventario->id_inventario,
                'id_usuario' => $userId,
                'estado_anterior' => EstadoInventario::SolicitudDeBaja->value,
                'estado_nuevo' => $estadoRestaurar,
                'motivo_cambio' => "Baja rechazada: {$obsTexto}",
                'ubicacion_fisica' => $inventario->ubicacion_fisica,
                'fecha_cambio' => now(),
            ]);
        });

        if ($solicitanteId && (int) $solicitanteId !== (int) ($usuarioId ?? auth()->id())) {
            $codigo = $inventario->codigo ?: ($inventario->num_serie ?: ('#' . $inventario->id_inventario));
            $detalleMotivo = filled($observaciones) ? " Motivo: {$observaciones}" : '';
            NotificationService::notifyUser((int) $solicitanteId, 'baja_rechazada', [
                'titulo' => 'Solicitud de baja rechazada',
                'mensaje' => "Se rechazó la baja del equipo {$codigo}.{$detalleMotivo}",
                'inventario_id' => $inventario->id_inventario,
                'action_url' => '/servicio-social',
            ]);
        }
    }

    public static function reactivar(Inventario $inventario, ?int $usuarioId = null): void
    {
        if ($inventario->estado !== EstadoInventario::DadoDeBaja->value) {
            throw ValidationException::withMessages([
                'estado' => ["Solo se puede reactivar un equipo dado de baja (actual: {$inventario->estado})."],
            ]);
        }

        DB::transaction(function () use ($inventario, $usuarioId) {
            $userId = $inventario->resolverUsuarioId($usuarioId);

            $inventario->update([
                'estado' => EstadoInventario::Disponible->value,
                'fecha_baja' => null,
                'motivo_baja' => null,
                'observaciones_baja' => null,
                'id_usuario_baja' => null,
                'estado_previo_baja' => null,
                'especificaciones' => self::limpiarDatosBajaDeEspecificaciones($inventario),
            ]);

            HistorialEstado::create([
                'id_inventario' => $inventario->id_inventario,
                'id_usuario' => $userId,
                'estado_anterior' => EstadoInventario::DadoDeBaja->value,
                'estado_nuevo' => EstadoInventario::Disponible->value,
                'motivo_cambio' => 'Reactivación del equipo',
                'ubicacion_fisica' => $inventario->ubicacion_fisica,
                'fecha_cambio' => now(),
            ]);
        });
    }

    /**
     * Valida en servidor que el equipo pueda iniciar o ejecutar una baja (FN-08).
     */
    private static function validarElegibleParaBaja(Inventario $inventario): void
    {
        if ($inventario->estado === EstadoInventario::DadoDeBaja->value) {
            throw ValidationException::withMessages([
                'estado' => ['El equipo ya está dado de baja.'],
            ]);
        }

        $mantActivos = $inventario->mantenimientos()
            ->whereIn('estado', [
                EstadoMantenimiento::PendienteRevisionAdmin->value,
                EstadoMantenimiento::EnProceso->value,
            ])
            ->count();

        if ($mantActivos > 0) {
            throw ValidationException::withMessages([
                'estado' => ["El equipo tiene {$mantActivos} mantenimiento(s) activo(s). Complételos o cancélelos antes de dar de baja."],
            ]);
        }

        if ($inventario->tipo_propiedad === 'Rentado'
            && $inventario->estado !== EstadoInventario::DevueltoAProveedor->value) {
            throw ValidationException::withMessages([
                'estado' => ['El equipo es rentado y no ha sido devuelto al proveedor. Registra la devolución primero.'],
            ]);
        }
    }

    private static function aplicarDatosBajaEnEspecificaciones(Inventario $inventario, array $datosAdicionales): array
    {
        $specs = is_array($inventario->especificaciones) ? $inventario->especificaciones : [];

        foreach (['folio_sibsep', 'posible_area_utilizacion'] as $campo) {
            if (array_key_exists($campo, $datosAdicionales)) {
                $valor = $datosAdicionales[$campo];
                if (filled($valor)) {
                    $specs[$campo] = trim((string) $valor);
                } else {
                    unset($specs[$campo]);
                }
            }
        }

        return $specs;
    }

    private static function limpiarDatosBajaDeEspecificaciones(Inventario $inventario): array
    {
        $specs = is_array($inventario->especificaciones) ? $inventario->especificaciones : [];
        unset($specs['folio_sibsep'], $specs['posible_area_utilizacion'], $specs['baja_aprobada_por'], $specs['baja_aprobada_at']);

        return $specs;
    }
}
