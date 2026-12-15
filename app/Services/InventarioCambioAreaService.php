<?php

namespace App\Services;

use App\Enums\EstadoInventario;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\HistorialEstado;
use App\Models\Inventario;
use App\Models\Salon;
use App\Models\User;
use App\Services\Cambio\ValidacionCambioService;
use App\Services\NotificationService;
use App\Support\UbicacionHelper;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventarioCambioAreaService
{
    public static function cambiarAreaDirecto(
        Inventario $inventario,
        $departamentoId,
        $areaId,
        $salonId = null,
        $estacion = null,
        ?string $motivo = null,
        ?int $usuarioId = null
    ): void {
        if (ValidacionCambioService::esEstadoBloqueado($inventario->estado)) {
            throw ValidationException::withMessages([
                'estado' => ["Un equipo en estado \"{$inventario->estado}\" no puede cambiar de área."],
            ]);
        }

        self::validarUbicacionDestinoActiva($departamentoId, $areaId);

        // PDF-06 / PDF-07: Capturar origen y responsable ANTES de mutar la ubicación
        $inventario->loadMissing(['departamento', 'area.departamento']);
        $origenDepto = $inventario->departamento?->nombre ?? $inventario->area?->departamento?->nombre;
        $origenArea = $inventario->area?->nombre;
        $jefeOrigen = $inventario->departamento?->encargado ?? $inventario->area?->departamento?->encargado;

        DB::transaction(function () use ($inventario, $departamentoId, $areaId, $salonId, $estacion, $motivo, $usuarioId, $origenDepto, $origenArea, $jefeOrigen) {
            $userId = $inventario->resolverUsuarioId($usuarioId);
            $estadoAnterior = $inventario->estado ?? EstadoInventario::Disponible->value;

            [$salonIdFinal, $aulaTexto] = self::resolverSalonYAula($salonId, $areaId);

            $ubicacionAnterior = $inventario->ubicacion_fisica
                ?: (UbicacionHelper::construir($inventario->departamento_id, $inventario->area_id, $inventario->aula ?: $inventario->salon_id, $inventario->estacion) ?: 'Sin ubicación previa');

            $ubicacionNueva = UbicacionHelper::construir($departamentoId, $areaId, $aulaTexto ?: $salonIdFinal, $estacion);

            $inventario->skipHistorialObserver = true;

            $inventario->departamento_id = $departamentoId;
            $inventario->area_id = $areaId;
            $inventario->salon_id = self::validarSalonEnArea($salonIdFinal, $areaId);
            $inventario->aula = $aulaTexto;
            $inventario->estacion = $estacion;
            $inventario->fecha_cambio_area = now();

            $specs = is_array($inventario->especificaciones) ? $inventario->especificaciones : [];
            if ($aulaTexto !== null) {
                $specs['aula'] = $aulaTexto;
            } else {
                unset($specs['aula']);
            }
            if (filled($origenDepto)) {
                $specs['cambio_origen_depto'] = $origenDepto;
            }
            if (filled($origenArea)) {
                $specs['cambio_origen_area'] = $origenArea;
            }
            if (filled($jefeOrigen)) {
                $specs['cambio_jefe_origen'] = $jefeOrigen;
            }
            if (filled($motivo)) {
                $specs['cambio_motivo'] = $motivo;
            }
            $specs['fecha_cambio'] = now()->toDateTimeString();

            $ejecutor = $userId ? \App\Models\User::find($userId) : auth()->user();
            if ($ejecutor) {
                $specs['cambio_ejecutado_por'] = \App\Support\SigemPdfGenerator::unirNombre(
                    $ejecutor->name,
                    $ejecutor->apellido_paterno,
                    $ejecutor->apellido_materno
                ) ?: $ejecutor->name;
                $specs['cambio_ejecutado_cargo'] = $ejecutor->getRoleNames()->first() ?: 'JEFE DE DEPARTAMENTO';
            }

            $inventario->especificaciones = $specs;

            if (! empty($ubicacionNueva)) {
                $inventario->ubicacion_fisica = substr($ubicacionNueva, 0, 150);
            }
            $inventario->save();

            $textoAnterior = $ubicacionAnterior ?: 'Sin ubicación previa';
            $textoNuevo = $inventario->ubicacion_fisica ?: ($ubicacionNueva ?: 'Sin ubicación asignada');
            $motivoTexto = "Cambio de área: {$textoAnterior} → {$textoNuevo}";

            HistorialEstado::create([
                'id_inventario' => $inventario->id_inventario,
                'id_usuario' => $userId,
                'estado_anterior' => $estadoAnterior,
                'estado_nuevo' => $inventario->estado ?? EstadoInventario::Disponible->value,
                'motivo_cambio' => $motivoTexto,
                'ubicacion_fisica' => $inventario->ubicacion_fisica,
                'fecha_cambio' => now(),
            ]);
        });
    }

    public static function solicitarCambioArea(
        Inventario $inventario,
        $departamentoId,
        $areaId,
        $salonId = null,
        $estacion = null,
        ?string $motivo = null,
        ?int $usuarioId = null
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
                'estado' => ['No se puede solicitar cambio de área de un equipo no aprobado.'],
            ]);
        }

        if (ValidacionCambioService::esEstadoBloqueado($inventario->estado)) {
            throw ValidationException::withMessages([
                'estado' => ["Un equipo en estado \"{$inventario->estado}\" no puede cambiar de área."],
            ]);
        }

        self::validarUbicacionDestinoActiva($departamentoId, $areaId);

        DB::transaction(function () use ($inventario, $departamentoId, $areaId, $salonId, $estacion, $motivo, $usuarioId) {
            $userId = $inventario->resolverUsuarioId($usuarioId);
            $estadoAnterior = $inventario->estado ?? EstadoInventario::Disponible->value;

            // G-08: Al solicitar cambio de área NO crear Salon en BD todavía; se creará solo al aprobar si vino aula texto nueva
            [$salonIdFinal, $aulaTexto] = self::resolverSalonYAula($salonId, $areaId, false);
            $salonIdFinal = self::validarSalonEnArea($salonIdFinal, $areaId);
            $esAulaTextoNueva = is_string($salonId) && ! is_numeric($salonId) && filled($aulaTexto) && $salonIdFinal === null;

            $solicitudData = [
                'departamento_id' => $departamentoId,
                'area_id' => $areaId,
                'salon_id' => $salonIdFinal,
                'aula' => $aulaTexto,
                'crear_salon_al_aprobar' => $esAulaTextoNueva,
                'estacion' => $estacion,
                'motivo' => $motivo,
                'solicitado_por' => $userId,
                'solicitado_at' => now()->toDateTimeString(),
            ];

            $inventario->update([
                'estado' => EstadoInventario::CambioDeArea->value,
                'estado_previo_cambio' => $estadoAnterior,
                'ubicacion_solicitada' => $solicitudData,
            ]);

            $motivoHistorial = filled($motivo) ? "Solicitud de cambio de área: {$motivo}" : 'Solicitud de cambio de área';

            HistorialEstado::create([
                'id_inventario' => $inventario->id_inventario,
                'id_usuario' => $userId,
                'estado_anterior' => $estadoAnterior,
                'estado_nuevo' => EstadoInventario::CambioDeArea->value,
                'motivo_cambio' => $motivoHistorial,
                'ubicacion_fisica' => $inventario->ubicacion_fisica,
                'fecha_cambio' => now(),
            ]);
        });

        $solicitanteNombre = ($usuarioId ? User::find($usuarioId)?->name : null) ?? auth()->user()?->name ?? 'Servicio Social';
        $codigo = $inventario->codigo ?: ($inventario->num_serie ?: ('#' . $inventario->id_inventario));
        $origen = $inventario->area?->nombre ?? 'Sin área';
        $destino = $areaId ? (Area::find($areaId)?->nombre ?? 'Nueva área') : 'Nueva área';

        NotificationService::notifyAdmins('solicitud_cambio_area', [
            'titulo' => 'Nueva solicitud de cambio de área',
            'mensaje' => "{$solicitanteNombre} solicita mover {$codigo}: {$origen} → {$destino}.",
            'inventario_id' => $inventario->id_inventario,
            'action_url' => '/admin',
        ]);
    }

    public static function aprobarCambioArea(Inventario $inventario, ?int $usuarioId = null): void
    {
        if ($inventario->estado !== EstadoInventario::CambioDeArea->value) {
            throw ValidationException::withMessages([
                'estado' => ["Solo se puede aprobar un cambio de área pendiente (actual: {$inventario->estado})."],
            ]);
        }

        $solicitud = is_array($inventario->ubicacion_solicitada) ? $inventario->ubicacion_solicitada : [];

        if (! empty($solicitud['area_id'])) {
            $areaDestino = Area::whereKey($solicitud['area_id'])
                ->whereNull('deleted_at')
                ->first();
            if (! $areaDestino) {
                throw ValidationException::withMessages([
                    'ubicacion' => ['El área destino ya no existe o fue eliminada.'],
                ]);
            }
        }

        if (! empty($solicitud['departamento_id'])) {
            $deptoDestino = Departamento::whereKey($solicitud['departamento_id'])
                ->whereNull('deleted_at')
                ->first();
            if (! $deptoDestino) {
                throw ValidationException::withMessages([
                    'ubicacion' => ['El departamento destino ya no existe o fue eliminado.'],
                ]);
            }
        }

        // PDF-06 / PDF-07: Capturar origen ANTES de aprobar el cambio de área
        $inventario->loadMissing(['departamento', 'area.departamento']);
        $origenDepto = $inventario->departamento?->nombre ?? $inventario->area?->departamento?->nombre;
        $origenArea = $inventario->area?->nombre;
        $jefeOrigen = $inventario->departamento?->encargado ?? $inventario->area?->departamento?->encargado;

        DB::transaction(function () use ($inventario, $usuarioId, $solicitud, $origenDepto, $origenArea, $jefeOrigen) {
            $userId = $inventario->resolverUsuarioId($usuarioId);
            $estadoPrevio = $inventario->estado_previo_cambio ?? EstadoInventario::Disponible->value;

            $depto = $solicitud['departamento_id'] ?? $inventario->departamento_id;
            $area = $solicitud['area_id'] ?? $inventario->area_id;
            $salon = $solicitud['salon_id'] ?? null;
            $aula = $solicitud['aula'] ?? ($salon ? Salon::find($salon)?->nombre : null);
            $estacion = $solicitud['estacion'] ?? null;

            // G-08: Crear Salon SOLO al aprobar si venía aula texto nueva pendiente de crear
            if (! empty($solicitud['crear_salon_al_aprobar']) && filled($aula) && empty($salon) && filled($area)) {
                [$salonResuelto, $aulaResuelta] = self::resolverSalonYAula($aula, $area, true);
                $salon = $salonResuelto;
                $aula = $aulaResuelta ?? $aula;
            }

            $inventario->skipHistorialObserver = true;

            $inventario->departamento_id = $depto;
            $inventario->area_id = $area;
            $inventario->salon_id = self::validarSalonEnArea($salon, $area);
            $inventario->aula = $aula;
            $inventario->estacion = $estacion;
            $inventario->estado = $estadoPrevio;
            $inventario->fecha_cambio_area = now();
            $inventario->ubicacion_solicitada = null;
            $inventario->estado_previo_cambio = null;

            $specs = is_array($inventario->especificaciones) ? $inventario->especificaciones : [];
            if ($aula !== null) {
                $specs['aula'] = $aula;
            } else {
                unset($specs['aula']);
            }
            if (filled($origenDepto)) {
                $specs['cambio_origen_depto'] = $origenDepto;
            }
            if (filled($origenArea)) {
                $specs['cambio_origen_area'] = $origenArea;
            }
            if (filled($jefeOrigen)) {
                $specs['cambio_jefe_origen'] = $jefeOrigen;
            }
            if (filled($solicitud['motivo'] ?? null)) {
                $specs['cambio_motivo'] = $solicitud['motivo'];
            }
            $specs['fecha_cambio'] = now()->toDateTimeString();

            $ejecutor = $userId ? \App\Models\User::find($userId) : auth()->user();
            if ($ejecutor) {
                $specs['cambio_ejecutado_por'] = \App\Support\SigemPdfGenerator::unirNombre(
                    $ejecutor->name,
                    $ejecutor->apellido_paterno,
                    $ejecutor->apellido_materno
                ) ?: $ejecutor->name;
                $specs['cambio_ejecutado_cargo'] = $ejecutor->getRoleNames()->first() ?: 'JEFE DE DEPARTAMENTO';
            }

            $inventario->especificaciones = $specs;

            $ubicacionNueva = UbicacionHelper::construir($depto, $area, $aula ?: $salon, $estacion);
            if (! empty($ubicacionNueva)) {
                $inventario->ubicacion_fisica = substr($ubicacionNueva, 0, 150);
            }
            $inventario->save();

            $ubicacionTexto = $inventario->ubicacion_fisica ?: ($ubicacionNueva ?: 'Sin ubicación asignada');

            HistorialEstado::create([
                'id_inventario' => $inventario->id_inventario,
                'id_usuario' => $userId,
                'estado_anterior' => EstadoInventario::CambioDeArea->value,
                'estado_nuevo' => $estadoPrevio,
                'motivo_cambio' => "Cambio de área aprobado: {$ubicacionTexto}",
                'ubicacion_fisica' => $inventario->ubicacion_fisica,
                'fecha_cambio' => now(),
            ]);
        });

        $solicitanteId = is_numeric($solicitud['solicitado_por'] ?? null)
            ? (int) $solicitud['solicitado_por']
            : $inventario->historial()
                ->where('estado_nuevo', EstadoInventario::CambioDeArea->value)
                ->latest('id_historial')
                ->value('id_usuario');

        if ($solicitanteId && (int) $solicitanteId !== (int) ($usuarioId ?? auth()->id())) {
            $codigo = $inventario->codigo ?: ($inventario->num_serie ?: ('#' . $inventario->id_inventario));
            NotificationService::notifyUser($solicitanteId, 'cambio_area_aprobado', [
                'titulo' => 'Cambio de área aprobado',
                'mensaje' => "Se aprobó el cambio de área para {$codigo}.",
                'inventario_id' => $inventario->id_inventario,
                'action_url' => '/servicio-social',
            ]);
        }
    }

    public static function rechazarCambioArea(Inventario $inventario, ?string $motivoRechazo = null, ?int $usuarioId = null): void
    {
        if ($inventario->estado !== EstadoInventario::CambioDeArea->value) {
            throw ValidationException::withMessages([
                'estado' => ["Solo se puede rechazar un cambio de área pendiente (actual: {$inventario->estado})."],
            ]);
        }

        $solicitudPrevia = is_array($inventario->ubicacion_solicitada) ? $inventario->ubicacion_solicitada : [];

        DB::transaction(function () use ($inventario, $motivoRechazo, $usuarioId) {
            $userId = $inventario->resolverUsuarioId($usuarioId);
            $estadoPrevio = $inventario->estado_previo_cambio ?? EstadoInventario::Disponible->value;

            $inventario->update([
                'estado' => $estadoPrevio,
                'ubicacion_solicitada' => null,
                'estado_previo_cambio' => null,
            ]);

            $motivoTexto = filled($motivoRechazo) ? "Cambio de área rechazado: {$motivoRechazo}" : 'Cambio de área rechazado';

            HistorialEstado::create([
                'id_inventario' => $inventario->id_inventario,
                'id_usuario' => $userId,
                'estado_anterior' => EstadoInventario::CambioDeArea->value,
                'estado_nuevo' => $estadoPrevio,
                'motivo_cambio' => $motivoTexto,
                'ubicacion_fisica' => $inventario->ubicacion_fisica,
                'fecha_cambio' => now(),
            ]);
        });

        $solicitanteId = is_numeric($solicitudPrevia['solicitado_por'] ?? null)
            ? (int) $solicitudPrevia['solicitado_por']
            : $inventario->historial()
                ->where('estado_nuevo', EstadoInventario::CambioDeArea->value)
                ->latest('id_historial')
                ->value('id_usuario');

        if ($solicitanteId && (int) $solicitanteId !== (int) ($usuarioId ?? auth()->id())) {
            $codigo = $inventario->codigo ?: ($inventario->num_serie ?: ('#' . $inventario->id_inventario));
            $detalleMotivo = filled($motivoRechazo) ? " Motivo: {$motivoRechazo}" : '';
            NotificationService::notifyUser($solicitanteId, 'cambio_area_rechazado', [
                'titulo' => 'Cambio de área rechazado',
                'mensaje' => "Se rechazó el cambio de área para {$codigo}.{$detalleMotivo}",
                'inventario_id' => $inventario->id_inventario,
                'action_url' => '/servicio-social',
            ]);
        }
    }

    /**
     * @return array{0: ?int, 1: ?string}
     */
    private static function resolverSalonYAula($salonId, $areaId, bool $crearSiNoExiste = true): array
    {
        $aulaTexto = null;
        $salonIdFinal = null;

        if (! empty($salonId) && ! is_numeric($salonId) && is_string($salonId)) {
            $aulaTexto = trim($salonId);

            // FN-19: Verificar incluso registros en Papelera para no duplicar salones
            $salonObj = Salon::withTrashed()
                ->where('nombre', $aulaTexto)
                ->where('area_id', $areaId)
                ->first();

            if ($salonObj) {
                if ($salonObj->trashed()) {
                    throw ValidationException::withMessages([
                        'aula' => ["El salón \"{$aulaTexto}\" está en la Papelera. Restáuralo desde Configuración → Papelera."],
                    ]);
                }
                $salonIdFinal = $salonObj->id;
            } elseif ($crearSiNoExiste && filled($areaId)) {
                $salonObj = Salon::create([
                    'nombre' => $aulaTexto,
                    'area_id' => $areaId,
                ]);
                $salonIdFinal = $salonObj->id;
            }
        } elseif (! empty($salonId) && is_numeric($salonId)) {
            $salonIdFinal = (int) $salonId;
            $aulaTexto = Salon::find($salonIdFinal)?->nombre;
        }

        return [$salonIdFinal, $aulaTexto];
    }

    private static function validarUbicacionDestinoActiva($departamentoId, $areaId): void
    {
        if (! empty($departamentoId)) {
            $deptoExiste = Departamento::whereKey($departamentoId)
                ->whereNull('deleted_at')
                ->exists();

            if (! $deptoExiste) {
                throw ValidationException::withMessages([
                    'departamento_id' => ['El departamento destino ya no existe o fue eliminado.'],
                ]);
            }
        }

        if (! empty($areaId)) {
            $areaExiste = Area::whereKey($areaId)
                ->whereNull('deleted_at')
                ->exists();

            if (! $areaExiste) {
                throw ValidationException::withMessages([
                    'area_id' => ['El área destino ya no existe o fue eliminada.'],
                ]);
            }
        }
    }

    private static function validarSalonEnArea(?int $salonId, $areaId): ?int
    {
        if (! $salonId) {
            return null;
        }

        $salonValido = Salon::where('id', $salonId)
            ->where('area_id', $areaId)
            ->whereNull('deleted_at')
            ->exists();

        return $salonValido ? $salonId : null;
    }
}
