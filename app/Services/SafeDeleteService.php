<?php

namespace App\Services;

use App\Enums\EstadoInventario;
use App\Enums\EstadoMantenimiento;
use App\Enums\EstadoSolicitud;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\Inventario;
use App\Models\Mantenimiento;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Proveedor;
use App\Models\Receptor;
use App\Models\Salon;
use App\Models\Solicitud;
use App\Models\TipoMaterial;
use App\Models\TipoReceptor;
use App\Models\UnidadMedida;
use App\Models\User;
use Filament\Actions\DeleteAction as PageDeleteAction;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\DeleteAction as TableDeleteAction;
use Filament\Tables\Actions\DeleteBulkAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/**
 * Capa central de protección de integridad referencial antes de eliminar registros.
 * Evita eliminaciones silenciosas con SoftDeletes, datos huérfanos y errores SQL 500.
 */
class SafeDeleteService
{
    /**
     * Verifica si un modelo puede eliminarse de forma segura.
     * Retorna null si puede eliminarse, o un mensaje claro en español con conteos si está protegido.
     */
    public static function verificar(Model $record): ?string
    {
        return match (true) {
            $record instanceof Inventario => self::verificarInventario($record),
            $record instanceof Area => self::verificarArea($record),
            $record instanceof Departamento => self::verificarDepartamento($record),
            $record instanceof User => self::verificarUsuario($record),
            $record instanceof Mantenimiento => self::verificarMantenimiento($record),
            $record instanceof Solicitud => self::verificarSolicitud($record),
            $record instanceof Material => self::verificarCatalogo($record, 'el material', [
                'equipos inventariados' => $record->inventarios()->count(),
                'solicitudes' => $record->detallesSolicitud()->count(),
            ]),
            $record instanceof TipoMaterial => self::verificarCatalogo($record, 'el tipo de material', [
                'materiales' => $record->materiales()->count(),
            ]),
            $record instanceof MarcaMaterial => self::verificarCatalogo($record, 'la marca', [
                'materiales' => $record->materiales()->count(),
            ]),
            $record instanceof UnidadMedida => self::verificarCatalogo($record, 'la unidad de medida', [
                'materiales' => $record->materiales()->count(),
            ]),
            $record instanceof Proveedor => self::verificarCatalogo($record, 'el proveedor', [
                'equipos rentados' => $record->inventarios()->where('tipo_propiedad', 'Rentado')->count(),
            ]),
            $record instanceof Receptor => self::verificarCatalogo($record, 'el receptor', [
                'solicitudes' => $record->solicitudes()->count(),
            ]),
            $record instanceof TipoReceptor => self::verificarCatalogo($record, 'el tipo de receptor', [
                'receptores' => $record->receptores()->count(),
            ]),
            default => null,
        };
    }

    /**
     * Verifica si un registro en papelera puede purgarse permanentemente (forceDelete)
     * sin violar reglas de negocio ni restricciones FK (incluyendo hijos en papelera).
     * Retorna null si puede purgarse, o un mensaje claro en español si está bloqueado.
     */
    public static function verificarPurga(string $tipo, int $id): ?string
    {
        $meta = PapeleraService::resolverModelo($tipo);
        if ($meta === null) {
            return 'Tipo de registro no válido para purgar.';
        }

        /** @var class-string<Model> $modelClass */
        $modelClass = $meta['model'];
        $record = $modelClass::withTrashed()->find($id);
        if (! $record instanceof Model) {
            return 'El registro ya no existe en la papelera.';
        }

        $motivoBase = self::verificar($record);
        if ($motivoBase !== null) {
            return $motivoBase;
        }

        return match (true) {
            $record instanceof Inventario => self::verificarPurgaInventario($record),
            $record instanceof Area => self::verificarPurgaArea($record),
            $record instanceof Departamento => self::verificarPurgaDepartamento($record),
            $record instanceof Material => self::verificarPurgaCatalogoTrashed($record, 'el material', [
                'equipos en papelera' => $record->inventarios()->onlyTrashed()->count(),
            ]),
            $record instanceof TipoMaterial => self::verificarPurgaCatalogoTrashed($record, 'el tipo de material', [
                'materiales en papelera' => $record->materiales()->onlyTrashed()->count(),
            ]),
            $record instanceof MarcaMaterial => self::verificarPurgaCatalogoTrashed($record, 'la marca', [
                'materiales en papelera' => $record->materiales()->onlyTrashed()->count(),
            ]),
            $record instanceof UnidadMedida => self::verificarPurgaCatalogoTrashed($record, 'la unidad de medida', [
                'materiales en papelera' => $record->materiales()->onlyTrashed()->count(),
            ]),
            $record instanceof Proveedor => self::verificarPurgaCatalogoTrashed($record, 'el proveedor', [
                'equipos rentados en papelera' => $record->inventarios()->onlyTrashed()->where('tipo_propiedad', 'Rentado')->count(),
            ]),
            $record instanceof Salon => self::verificarPurgaCatalogoTrashed($record, 'el aula', [
                'equipos en papelera' => $record->inventarios()->onlyTrashed()->count(),
            ]),
            $record instanceof TipoReceptor => self::verificarPurgaCatalogoTrashed($record, 'el tipo de receptor', [
                'receptores en papelera' => $record->receptores()->onlyTrashed()->count(),
            ]),
            default => null,
        };
    }

    private static function verificarPurgaInventario(Inventario $inv): ?string
    {
        $mantenimientos = $inv->mantenimientos()->count();
        if ($mantenimientos > 0) {
            return "No se puede purgar este equipo porque tiene {$mantenimientos} mantenimiento(s) registrado(s) en su historial técnico.";
        }

        return null;
    }

    private static function verificarPurgaArea(Area $area): ?string
    {
        return self::verificarPurgaCatalogoTrashed($area, 'el área', [
            'equipos en papelera' => $area->inventarios()->onlyTrashed()->count(),
            'receptores en papelera' => $area->receptores()->onlyTrashed()->count(),
            'salones en papelera' => $area->salones()->onlyTrashed()->count(),
        ]);
    }

    private static function verificarPurgaDepartamento(Departamento $depto): ?string
    {
        return self::verificarPurgaCatalogoTrashed($depto, 'el departamento', [
            'áreas en papelera' => $depto->areas()->onlyTrashed()->count(),
            'equipos en papelera' => $depto->inventarios()->onlyTrashed()->count(),
        ]);
    }

    /**
     * @param  array<string, int>  $conteos
     */
    private static function verificarPurgaCatalogoTrashed(Model $record, string $tipo, array $conteos): ?string
    {
        $partes = [];
        foreach ($conteos as $etiqueta => $cantidad) {
            if ($cantidad > 0) {
                $partes[] = "{$cantidad} {$etiqueta}";
            }
        }

        if ($partes === []) {
            return null;
        }

        $nombre = (string) ($record->getAttribute('nombre')
            ?? $record->getAttribute('name')
            ?? $record->getAttribute('nombre_empresa')
            ?? 'este registro');

        return "No se puede purgar {$tipo} \"{$nombre}\": tiene "
            . implode(', ', $partes)
            . ' que aún lo referencian. Purga o restaura esos registros primero.';
    }

    /**
     * Indica si el modelo usa SoftDeletes (va a papelera restaurable).
     */
    public static function usaPapelera(Model|string $model): bool
    {
        return method_exists($model, 'trashed');
    }

    /**
     * Texto honesto de confirmación según si el modelo usa SoftDeletes o eliminación física.
     */
    public static function textoConfirmacion(Model|string $model): string
    {
        return self::usaPapelera($model)
            ? 'Se enviará a la papelera (restaurable).'
            : 'Esta acción no se puede deshacer.';
    }

    /**
     * Elimina de forma segura una colección (DeleteBulkAction), saltando registros protegidos.
     *
     * @param  Collection<int, Model>  $records
     * @return array{eliminados: int, protegidos: int, motivos: list<string>}
     */
    public static function eliminarLote(Collection $records): array
    {
        $eliminados = 0;
        $protegidos = 0;
        $motivos = [];

        foreach ($records as $record) {
            if (! $record instanceof Model) {
                continue;
            }

            $user = auth()->user();
            if (! $user || ! $user->activo || ! $user->can('delete', $record)) {
                $protegidos++;
                $motivos[] = 'Sin permisos para eliminar este registro.';
                continue;
            }

            if ($record instanceof User && ($record->esSuperAdmin() || (int) $record->getKey() === (int) auth()->id())) {
                $protegidos++;
                $motivos[] = "No se puede eliminar al usuario \"{$record->name}\": está protegido por seguridad.";
                continue;
            }

            $motivo = self::verificar($record);
            if ($motivo !== null) {
                $protegidos++;
                $motivos[] = $motivo;
                continue;
            }

            try {
                if ($record->delete()) {
                    $eliminados++;
                } else {
                    $protegidos++;
                }
            } catch (ValidationException $e) {
                $protegidos++;
                $motivos[] = $e->getMessage();
            } catch (QueryException) {
                $protegidos++;
                $motivos[] = 'Un registro está en uso por otros elementos del sistema.';
            }
        }

        return [
            'eliminados' => $eliminados,
            'protegidos' => $protegidos,
            'motivos' => $motivos,
        ];
    }

    /**
     * Configura cualquier DeleteAction (de página o de tabla) con validación previa,
     * texto honesto de papelera y manejo sin HTTP 500.
     */
    public static function configurarDeleteAction(PageDeleteAction|TableDeleteAction $action): PageDeleteAction|TableDeleteAction
    {
        return $action
            ->modalDescription(function (?Model $record): string {
                if (! $record) {
                    return 'Se verificará que el registro no tenga dependencias antes de eliminar.';
                }

                $motivo = self::verificar($record);
                if ($motivo !== null) {
                    return '⚠️ ' . $motivo;
                }

                return self::textoConfirmacion($record);
            })
            ->using(function (?Model $record, PageDeleteAction|TableDeleteAction $action): bool {
                if (! $record) {
                    return false;
                }

                $motivo = self::verificar($record);
                if ($motivo !== null) {
                    Notification::make()
                        ->title('No se puede eliminar')
                        ->body($motivo)
                        ->danger()
                        ->persistent()
                        ->send();

                    $action->halt();

                    return false;
                }

                try {
                    return (bool) $record->delete();
                } catch (ValidationException $e) {
                    Notification::make()
                        ->title('No se puede eliminar')
                        ->body($e->getMessage())
                        ->danger()
                        ->persistent()
                        ->send();

                    $action->halt();

                    return false;
                } catch (QueryException) {
                    Notification::make()
                        ->title('No se puede eliminar')
                        ->body('El registro está en uso por otros elementos del sistema.')
                        ->danger()
                        ->persistent()
                        ->send();

                    $action->halt();

                    return false;
                }
            });
    }

    /**
     * Configura cualquier DeleteBulkAction para proteger registros con dependencias
     * y notificar resumen exacto (eliminados vs protegidos), sin generar HTTP 500.
     */
    public static function configurarDeleteBulkAction(DeleteBulkAction $action, bool $usaPapelera = true): DeleteBulkAction
    {
        return $action
            ->authorize(static function (DeleteBulkAction $bulkAction): bool {
                $user = auth()->user();
                if (! $user || ! $user->activo) {
                    return false;
                }

                if ($user->esAdmin()) {
                    return true;
                }

                return $bulkAction->getModel() === Inventario::class && $user->can('inventario.eliminar');
            })
            ->modalDescription($usaPapelera
                ? 'Los registros sin dependencias se enviarán a la papelera (restaurable). Los registros en uso serán protegidos.'
                : 'Solo se eliminarán los registros sin dependencias. Los registros en uso serán protegidos.')
            ->action(function (Collection $records) use ($usaPapelera): void {
                $res = self::eliminarLote($records);
                $eliminados = $res['eliminados'];
                $protegidos = $res['protegidos'];
                $primerMotivo = $res['motivos'][0] ?? null;

                if ($eliminados > 0 && $protegidos === 0) {
                    Notification::make()
                        ->title($usaPapelera ? 'Registros enviados a la papelera' : 'Registros eliminados')
                        ->body("Se eliminaron {$eliminados} registro(s)." . ($usaPapelera ? ' Puedes restaurarlos desde la papelera.' : ''))
                        ->success()
                        ->send();

                    return;
                }

                if ($eliminados > 0 && $protegidos > 0) {
                    Notification::make()
                        ->title('Eliminación parcial completada')
                        ->body("Se eliminaron {$eliminados}. {$protegidos} fueron protegidos por tener dependencias." . ($primerMotivo ? " Ejemplo: {$primerMotivo}" : ''))
                        ->warning()
                        ->persistent()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title('No se eliminó ningún registro')
                    ->body("{$protegidos} fueron protegidos por tener dependencias." . ($primerMotivo ? " {$primerMotivo}" : ''))
                    ->danger()
                    ->persistent()
                    ->send();
            });
    }

    private static function verificarInventario(Inventario $inv): ?string
    {
        $motivos = [];

        // REGLA 1: Equipo asignado a un área
        if ($inv->area_id !== null) {
            $area = Area::withTrashed()->find($inv->area_id);
            $areaNombre = $area?->nombre ?? "ID #{$inv->area_id}";
            $motivos[] = "está asignado al área \"{$areaNombre}\"";
        }

        // REGLA 2: Equipo dado de baja o en trámite de baja
        if (in_array($inv->estado, [
            EstadoInventario::DadoDeBaja->value,
            EstadoInventario::SolicitudDeBaja->value,
        ], true)) {
            $motivos[] = "está en estado \"{$inv->estado}\" (se conserva para reportes oficiales)";
        }

        // Mantenimientos activos
        $mantActivos = $inv->mantenimientos()
            ->whereIn('estado', EstadoMantenimiento::activos())
            ->count();
        if ($mantActivos > 0) {
            $motivos[] = "tiene {$mantActivos} mantenimiento(s) activo(s)";
        }

        // Solicitudes pendientes / autorizadas
        $solPendientes = $inv->detallesSolicitud()
            ->whereHas('solicitud', fn ($q) => $q->whereIn('estado', [
                EstadoSolicitud::Pendiente->value,
                EstadoSolicitud::Autorizado->value,
            ]))
            ->count();
        if ($solPendientes > 0) {
            $motivos[] = "está vinculado a {$solPendientes} solicitud(es) pendiente(s)";
        }

        // Renta activa sin devolver al proveedor
        if ($inv->tipo_propiedad === 'Rentado' && $inv->estado !== EstadoInventario::DevueltoAProveedor->value) {
            $motivos[] = 'está en renta activa (no devuelto al proveedor)';
        }

        if ($motivos === []) {
            return null;
        }

        return 'No se puede eliminar este equipo porque '
            . implode(', ', $motivos)
            . '. Usa "Dar de baja" si ya no lo necesitas.';
    }

    private static function verificarArea(Area $area): ?string
    {
        $equipos = $area->inventarios()->count();
        $receptores = $area->receptores()->count();
        $salones = $area->salones()->count();
        // FN-12: Proteger solicitudes de cambio de área pendientes que apuntan a esta área en ubicacion_solicitada
        $solicitudesCambio = Inventario::query()
            ->where('estado', EstadoInventario::CambioDeArea->value)
            ->whereNotNull('ubicacion_solicitada')
            ->get(['ubicacion_solicitada'])
            ->filter(fn (Inventario $inv): bool => (int) ($inv->ubicacion_solicitada['area_id'] ?? 0) === (int) $area->id_area)
            ->count();

        if (($equipos + $receptores + $salones + $solicitudesCambio) === 0) {
            return null;
        }

        $partes = [];
        if ($equipos > 0) {
            $partes[] = "{$equipos} equipo(s)";
        }
        if ($receptores > 0) {
            $partes[] = "{$receptores} receptor(es)";
        }
        if ($salones > 0) {
            $partes[] = "{$salones} salón(es)";
        }
        if ($solicitudesCambio > 0) {
            $partes[] = "{$solicitudesCambio} solicitud(es) de cambio de área pendiente(s)";
        }

        return "No se puede eliminar el área \"{$area->nombre}\": tiene "
            . implode(', ', $partes)
            . ' asignado(s). Primero reasigna o elimina esos registros.';
    }

    private static function verificarDepartamento(Departamento $depto): ?string
    {
        $areas = $depto->areas()->count();
        $equipos = $depto->inventarios()->count();
        // FN-12: Proteger solicitudes de cambio de área pendientes que apuntan a este departamento
        $solicitudesCambio = Inventario::query()
            ->where('estado', EstadoInventario::CambioDeArea->value)
            ->whereNotNull('ubicacion_solicitada')
            ->get(['ubicacion_solicitada'])
            ->filter(fn (Inventario $inv): bool => (int) ($inv->ubicacion_solicitada['departamento_id'] ?? 0) === (int) $depto->id_departamento)
            ->count();

        if (($areas + $equipos + $solicitudesCambio) === 0) {
            return null;
        }

        $partes = [];
        if ($areas > 0) {
            $partes[] = "{$areas} área(s)";
        }
        if ($equipos > 0) {
            $partes[] = "{$equipos} equipo(s) directo(s)";
        }
        if ($solicitudesCambio > 0) {
            $partes[] = "{$solicitudesCambio} solicitud(es) de cambio de área pendiente(s)";
        }

        return "No se puede eliminar el departamento \"{$depto->nombre}\": tiene "
            . implode(', ', $partes)
            . ' asociado(s). Primero reasigna o elimina esos registros.';
    }

    private static function verificarUsuario(User $user): ?string
    {
        $equipos = $user->inventarios()->count();
        $solicitudes = $user->solicitudes()->count();
        $mantenimientos = $user->mantenimientosSolicitados()->count();
        $historial = $user->historialEstados()->count();
        $actividad = Activity::query()
            ->where('causer_type', User::class)
            ->where('causer_id', $user->getKey())
            ->count();

        if (($equipos + $solicitudes + $mantenimientos + $historial + $actividad) === 0) {
            return null;
        }

        $partes = [];
        if ($equipos > 0) {
            $partes[] = "{$equipos} equipo(s)";
        }
        if ($solicitudes > 0) {
            $partes[] = "{$solicitudes} solicitud(es)";
        }
        if ($mantenimientos > 0) {
            $partes[] = "{$mantenimientos} mantenimiento(s)";
        }
        if ($historial > 0) {
            $partes[] = "{$historial} cambio(s) de estado";
        }
        if ($actividad > 0) {
            $partes[] = "{$actividad} evento(s) de bitácora";
        }

        return "No se puede eliminar al usuario \"{$user->name}\": tiene "
            . implode(', ', $partes)
            . ' registrado(s). Usa "Desactivar usuario" para bloquear su acceso sin perder el historial.';
    }

    private static function verificarMantenimiento(Mantenimiento $mant): ?string
    {
        if (in_array($mant->estado, EstadoMantenimiento::activos(), true)) {
            return "No se puede eliminar un mantenimiento \"{$mant->estado}\": tiene el equipo vinculado en proceso. "
                . 'Usa "Cancelar" para cerrarlo sin perder el historial.';
        }

        if ($mant->estado === EstadoMantenimiento::Completado->value) {
            return 'No se puede eliminar un mantenimiento completado: es parte del historial técnico del equipo. '
                . 'Se conserva para reportes y auditoría.';
        }

        return null;
    }

    private static function verificarSolicitud(Solicitud $sol): ?string
    {
        if ($sol->estado !== EstadoSolicitud::Pendiente->value) {
            return "No se puede eliminar una solicitud \"{$sol->estado}\": es un documento con folio oficial. "
                . 'Usa "Cancelar" o "Rechazar" si ya no aplica.';
        }

        return null;
    }

    /**
     * @param  array<string, int>  $conteos  Mapa etiqueta => cantidad
     */
    private static function verificarCatalogo(Model $record, string $tipo, array $conteos): ?string
    {
        $partes = [];
        foreach ($conteos as $etiqueta => $cantidad) {
            if ($cantidad > 0) {
                $partes[] = "{$cantidad} {$etiqueta}";
            }
        }

        if ($partes === []) {
            return null;
        }

        $nombre = (string) ($record->getAttribute('nombre')
            ?? $record->getAttribute('name')
            ?? $record->getAttribute('nombre_empresa')
            ?? 'este registro');

        return "No se puede eliminar {$tipo} \"{$nombre}\": tiene "
            . implode(', ', $partes)
            . ' asociado(s). Primero reasigna o elimina esos registros.';
    }
}
