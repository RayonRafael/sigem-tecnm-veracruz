<?php

namespace App\Filament\Concerns;

use App\Filament\Resources\InventarioResource;
use App\Filament\ServicioSocial\Resources\InventarioResource as SSInventarioResource;
use App\Models\Inventario;
use App\Support\SigemPdfGenerator;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/**
 * Acciones de slide-over (crear, ver, editar, cambio de área, baja y PDF) del Dashboard (COD-02).
 */
trait ConAccionesDashboard
{
    public function registrarEquipoAction(): Action
    {
        $action = CreateAction::make('registrarEquipo')
            ->authorize(fn (): bool => (bool) (auth()->user()?->activo && auth()->user()?->can('create', Inventario::class)))
            ->label('Registrar equipo')
            ->icon('heroicon-m-plus')
            ->model(Inventario::class)
            ->slideOver()
            ->closeModalByClickingAway(false)
            ->modalHeading('📦 Crear equipo')
            ->modalDescription('Registra un nuevo equipo en el inventario')
            ->createAnother(false)
            ->form(InventarioResource::getMockupFormSchema())
            ->modalSubmitActionLabel('Registrar')
            ->modalCancelActionLabel('Cancelar')
            ->extraAttributes([
                'class' => 'sigem-btn-primary',
                'title' => 'Registrar un nuevo equipo en el inventario',
            ])
            ->using(fn (array $data): Inventario => InventarioResource::registrarMultiplesEquipos($data))
            ->successNotificationTitle(fn (?Inventario $record, CreateAction $action): string => InventarioResource::obtenerMensajeExito($record ?? $action->getRecord()));

        if ($this->esDashboardServicioSocial()) {
            $action->mutateFormDataUsing(function (array $data): array {
                $data['aprobado'] = false;
                $data['estado_registro'] = 'Pendiente';
                $data['aprobado_por'] = null;
                $data['id_usuario'] = auth()->id();

                return $data;
            });
        }

        return $action;
    }

    public function verEquipoAction(): Action
    {
        $esSS = $this->esDashboardServicioSocial();

        return ViewAction::make('verEquipo')
            ->authorize(fn (?Inventario $record = null): bool => (bool) (auth()->user()?->activo && ($record ? auth()->user()?->can('view', $record) : auth()->user()?->can('viewAny', Inventario::class))))
            ->label('Ver equipo')
            ->modalHeading(fn (?Inventario $record) => $record?->material?->nombre ?? $record?->subtipo ?? 'Detalle de equipo')
            ->modalDescription(fn (?Inventario $record) => new HtmlString(
                'ID: ' . e($record?->codigo ?? $record?->num_serie ?? '—') . ' · ' . e($record?->material?->tipo?->nombre ?? $record?->subtipo ?? 'Sin categoría')
            ))
            ->model(Inventario::class)
            ->record(function (array $arguments) {
                $id = $arguments['id'] ?? $arguments['record'] ?? null;
                if ($id instanceof Inventario) {
                    return $id;
                }

                return Inventario::with([
                    'material.marca',
                    'material.tipo',
                    'proveedor',
                    'usuario',
                    'departamento',
                    'area.departamento',
                    'salon',
                ])->find($id);
            })
            ->slideOver()
            ->infolist(fn (Infolist $infolist): Infolist => $esSS ? SSInventarioResource::infolist($infolist) : InventarioResource::infolist($infolist))
            ->modalCancelActionLabel('Cerrar')
            ->extraModalFooterActions([
                Action::make('desde_detalle_editar')
                    ->label('Modificar')
                    ->color('warning')
                    ->icon('heroicon-m-pencil-square')
                    ->visible(fn (?Inventario $record) => $esSS
                        ? ($record !== null && SSInventarioResource::canEdit($record))
                        : ($record !== null && auth()->user()?->can('update', $record)))
                    ->alpineClickHandler(fn (?Inventario $record) => "\$wire.replaceMountedAction('editarEquipo', { id: '{$record?->getKey()}', record: '{$record?->getKey()}' })"),
                Action::make('desde_detalle_cambio')
                    ->label('Cambio')
                    ->color('info')
                    ->icon('heroicon-m-arrows-right-left')
                    ->visible(fn (?Inventario $record) => $esSS
                        ? ($record && ! in_array($record->estado, ['Dado de baja', 'Cambio de área', 'Solicitud de baja'], true))
                        : ($record && ! in_array($record->estado, ['Dado de baja', 'Cambio de área', 'Solicitud de baja'], true) && auth()->user()?->can('update', $record)))
                    ->alpineClickHandler(fn (?Inventario $record) => "\$wire.replaceMountedAction('" . ($esSS ? 'solicitarCambioArea' : 'cambiarArea') . "', { id: '{$record?->getKey()}', record: '{$record?->getKey()}' })"),
                Action::make('desde_detalle_baja')
                    ->label('Baja')
                    ->color('danger')
                    ->icon('heroicon-m-arrow-down-circle')
                    ->visible(fn (?Inventario $record) => $esSS
                        ? ($record && ! in_array($record->estado, ['Dado de baja', 'Solicitud de baja', 'Cambio de área'], true))
                        : ($record && ! in_array($record->estado, ['Dado de baja', 'Solicitud de baja', 'Cambio de área'], true) && auth()->user()?->can('delete', $record)))
                    ->alpineClickHandler(fn (?Inventario $record) => "\$wire.replaceMountedAction('" . ($esSS ? 'solicitarBaja' : 'darBaja') . "', { id: '{$record?->getKey()}', record: '{$record?->getKey()}' })"),
                Action::make('aprobar_alta_dash')
                    ->label('Aprobar alta')
                    ->color('success')
                    ->icon('heroicon-m-check-circle')
                    ->authorize(fn (): bool => ! $esSS && (bool) auth()->user()?->esAdmin())
                    ->visible(fn (?Inventario $record) => ! $esSS && $record && ($record->estado_registro === 'Pendiente' || ! $record->aprobado) && auth()->user()?->esAdmin())
                    ->requiresConfirmation()
                    ->modalHeading('Aprobar alta de equipo')
                    ->modalDescription('El equipo registrado por Servicio Social quedará aprobado e incorporado oficialmente al inventario.')
                    ->modalSubmitActionLabel('Sí, aprobar alta')
                    ->modalCancelActionLabel('Cancelar')
                    ->action(function (?Inventario $record) {
                        if (! $record) {
                            return;
                        }
                        $record->update(['aprobado' => true, 'estado_registro' => 'Aprobado']);
                        \App\Support\SigemReportExporter::clearCache();
                        Notification::make()->title('Alta de equipo aprobada exitosamente')->success()->send();
                    }),
                Action::make('rechazar_alta_dash')
                    ->label('Rechazar alta')
                    ->color('danger')
                    ->icon('heroicon-m-x-circle')
                    ->authorize(fn (): bool => ! $esSS && (bool) auth()->user()?->esAdmin())
                    ->visible(fn (?Inventario $record) => ! $esSS && $record && ($record->estado_registro === 'Pendiente' || ! $record->aprobado) && auth()->user()?->esAdmin())
                    ->form([
                        \Filament\Forms\Components\Textarea::make('motivo_rechazo')
                            ->label('Motivo del rechazo')
                            ->placeholder('Indica por qué se rechaza el alta de este equipo...')
                            ->maxLength(500)
                            ->required(),
                    ])
                    ->modalHeading('Rechazar alta de equipo')
                    ->modalDescription('El registro quedará marcado como Rechazado.')
                    ->modalSubmitActionLabel('Confirmar rechazo')
                    ->modalCancelActionLabel('Cancelar')
                    ->action(function (?Inventario $record, array $data) {
                        if (! $record) {
                            return;
                        }
                        $specs = is_array($record->especificaciones) ? $record->especificaciones : [];
                        $specs['motivo_rechazo_alta'] = trim((string) ($data['motivo_rechazo'] ?? ''));
                        $record->update([
                            'aprobado' => false,
                            'estado_registro' => 'Rechazado',
                            'especificaciones' => $specs,
                        ]);
                        \App\Support\SigemReportExporter::clearCache();
                        Notification::make()->title('Alta de equipo rechazada')->warning()->send();
                    }),
                Action::make('aprobar_cambio_dash')
                    ->label('Aprobar cambio')
                    ->color('success')
                    ->icon('heroicon-m-check-circle')
                    ->authorize(fn (): bool => ! $esSS && (bool) auth()->user()?->esAdmin())
                    ->visible(fn (?Inventario $record) => ! $esSS && $record && $record->estado === 'Cambio de área' && auth()->user()?->esAdmin())
                    ->requiresConfirmation()
                    ->modalHeading('Aprobar cambio de área')
                    ->modalDescription('¿Deseas autorizar el cambio de área solicitado? Se actualizará la ubicación del equipo.')
                    ->modalSubmitActionLabel('Sí, autorizar cambio')
                    ->modalCancelActionLabel('Cancelar')
                    ->action(function (?Inventario $record) {
                        if (! $record) {
                            return;
                        }
                        try {
                            $record->aprobarCambioArea(auth()->id());
                            Notification::make()->title('Cambio de área aprobado exitosamente')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('No se pudo aprobar el cambio')->body($e->getMessage())->warning()->send();
                        }
                    }),
                Action::make('rechazar_cambio_dash')
                    ->label('Rechazar cambio')
                    ->color('danger')
                    ->icon('heroicon-m-x-circle')
                    ->authorize(fn (): bool => ! $esSS && (bool) auth()->user()?->esAdmin())
                    ->visible(fn (?Inventario $record) => ! $esSS && $record && $record->estado === 'Cambio de área' && auth()->user()?->esAdmin())
                    ->form([
                        \Filament\Forms\Components\Textarea::make('motivo_rechazo')
                            ->label('Motivo del rechazo')
                            ->placeholder('Explica por qué se rechaza el cambio de área...')
                            ->maxLength(500)
                            ->required(),
                    ])
                    ->modalHeading('Rechazar cambio de área')
                    ->modalDescription('El equipo regresará al estado previo y la solicitud quedará cancelada.')
                    ->modalSubmitActionLabel('Confirmar rechazo')
                    ->modalCancelActionLabel('Cancelar')
                    ->action(function (?Inventario $record, array $data) {
                        if (! $record) {
                            return;
                        }
                        try {
                            $record->rechazarCambioArea($data['motivo_rechazo'] ?? null, auth()->id());
                            Notification::make()->title('Solicitud de cambio de área rechazada')->warning()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('No se pudo rechazar el cambio')->body($e->getMessage())->warning()->send();
                        }
                    }),
                Action::make('aprobar_baja_dash')
                    ->label('Aprobar baja')
                    ->color('success')
                    ->icon('heroicon-m-check-circle')
                    ->authorize(fn (): bool => ! $esSS && (bool) auth()->user()?->esAdmin())
                    ->visible(fn (?Inventario $record) => ! $esSS && $record && $record->estado === 'Solicitud de baja' && auth()->user()?->esAdmin())
                    ->requiresConfirmation()
                    ->modalHeading('Aprobar baja del equipo')
                    ->modalDescription('¿Deseas autorizar la baja definitiva de este equipo? El estado pasará a Dado de baja.')
                    ->modalSubmitActionLabel('Sí, autorizar baja')
                    ->modalCancelActionLabel('Cancelar')
                    ->action(function (?Inventario $record) {
                        if (! $record) {
                            return;
                        }
                        try {
                            $record->aprobarBaja(auth()->id());
                            Notification::make()->title('Baja aprobada exitosamente')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('No se pudo aprobar la baja')->body($e->getMessage())->warning()->send();
                        }
                    }),
                Action::make('rechazar_baja_dash')
                    ->label('Rechazar baja')
                    ->color('danger')
                    ->icon('heroicon-m-x-circle')
                    ->authorize(fn (): bool => ! $esSS && (bool) auth()->user()?->esAdmin())
                    ->visible(fn (?Inventario $record) => ! $esSS && $record && $record->estado === 'Solicitud de baja' && auth()->user()?->esAdmin())
                    ->form([
                        \Filament\Forms\Components\Textarea::make('motivo_rechazo')
                            ->label('Motivo del rechazo')
                            ->placeholder('Explica por qué se rechaza la solicitud de baja...')
                            ->maxLength(500)
                            ->required(),
                    ])
                    ->modalHeading('Rechazar solicitud de baja')
                    ->modalDescription('El equipo regresará al estado previo y la solicitud quedará cancelada.')
                    ->modalSubmitActionLabel('Confirmar rechazo')
                    ->modalCancelActionLabel('Cancelar')
                    ->action(function (?Inventario $record, array $data) {
                        if (! $record) {
                            return;
                        }
                        try {
                            $record->rechazarBaja($data['motivo_rechazo'] ?? null, auth()->id());
                            Notification::make()->title('Solicitud de baja rechazada')->warning()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('No se pudo rechazar la baja')->body($e->getMessage())->warning()->send();
                        }
                    }),
                Action::make('reactivar_equipo_dash')
                    ->label('Reactivar')
                    ->color('success')
                    ->icon('heroicon-m-arrow-path')
                    ->authorize(fn (): bool => ! $esSS && (bool) auth()->user()?->esAdmin())
                    ->visible(fn (?Inventario $record) => ! $esSS && $record && $record->estado === 'Dado de baja' && auth()->user()?->esAdmin())
                    ->requiresConfirmation()
                    ->modalHeading('Reactivar equipo')
                    ->modalDescription('El equipo volverá al estado Disponible y se limpiará la información de baja.')
                    ->modalSubmitActionLabel('Sí, reactivar')
                    ->modalCancelActionLabel('Cancelar')
                    ->action(function (?Inventario $record) {
                        if (! $record) {
                            return;
                        }
                        try {
                            $record->reactivar(auth()->id());
                            Notification::make()->title('Equipo reactivado y disponible')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('No se pudo reactivar el equipo')->body($e->getMessage())->warning()->send();
                        }
                    }),
            ]);
    }

    public function verEquipo($id): void
    {
        if (! Inventario::whereKey($id)->exists()) {
            Notification::make()
                ->title('Registro no disponible')
                ->body('Este equipo ya no está disponible o fue eliminado por otro usuario.')
                ->warning()
                ->send();

            return;
        }

        $this->mountAction('verEquipo', ['id' => $id, 'record' => $id]);
    }

    public function checklistCambioAreaAction(): Action
    {
        return Action::make('checklistCambioArea')
            ->authorize(fn (?Inventario $record = null): bool => (bool) (auth()->user()?->activo && ($record ? auth()->user()?->can('view', $record) : auth()->user()?->can('viewAny', Inventario::class))))
            ->label('Generar Formato PDF')
            ->slideOver()
            ->modalHeading(fn (?Inventario $record) => ($record?->estado === 'Cambio de área' || ! auth()->user()?->esAdmin()) ? 'Solicitud de cambio enviada' : 'Cambio registrado')
            ->modalDescription('Selecciona qué datos mostrar en el formato de Cambio de Área.')
            ->model(Inventario::class)
            ->record(function (array $arguments) {
                $id = $arguments['id'] ?? $arguments['record'] ?? null;

                return $id ? Inventario::find($id) : null;
            })
            ->form(ConModalesBajaCambio::getChecklistCambioAreaSchema())
            ->modalSubmitActionLabel('Generar Formato PDF')
            ->modalCancelActionLabel('Cerrar')
            ->action(function (?Inventario $record, array $data) {
                if (! $record) {
                    Notification::make()
                        ->title('Registro no disponible')
                        ->body('Este equipo ya no está disponible o fue eliminado por otro usuario.')
                        ->warning()
                        ->send();

                    return null;
                }

                try {
                    $campos = $data['campos_pdf'] ?? [];

                    return SigemPdfGenerator::descargarCambioArea(
                        $record,
                        $record->especificaciones['cambio_motivo'] ?? null,
                        $record->especificaciones['jefe_destino'] ?? null,
                        null,
                        $campos
                    );
                } catch (\RuntimeException $e) {
                    Notification::make()
                        ->title('No se pudo generar el formato PDF')
                        ->body($e->getMessage())
                        ->warning()
                        ->persistent()
                        ->send();

                    return null;
                } catch (\Throwable $e) {
                    Log::error("Error generando PDF cambio_area #{$record->id_inventario}: " . $e->getMessage());
                    Notification::make()
                        ->title('Error al generar el formato PDF')
                        ->body('Ocurrió un problema inesperado. Intenta de nuevo o contacta al administrador.')
                        ->danger()
                        ->send();

                    return null;
                }
            });
    }

    public function editarEquipoAction(): Action
    {
        $esSS = $this->esDashboardServicioSocial();

        $action = EditAction::make('editarEquipo')
            ->label('Editar equipo')
            ->modalHeading(fn (?Inventario $record) => 'Editar: ' . ($record?->material?->nombre ?? $record?->subtipo ?? 'equipo'))
            ->modalDescription(fn (?Inventario $record) => new HtmlString(
                'ID: ' . e($record?->codigo ?? ('#' . $record?->id_inventario)) . ' · ' . e($record?->material?->tipo?->nombre ?? $record?->subtipo ?? 'General')
            ))
            ->model(Inventario::class)
            ->record(function (array $arguments) {
                $id = $arguments['id'] ?? $arguments['record'] ?? null;

                return $id ? Inventario::with(['material.marca', 'material.tipo', 'area', 'salon'])->find($id) : null;
            })
            ->form($esSS ? SSInventarioResource::getEditFormTabs() : InventarioResource::getEditFormTabs())
            ->slideOver()
            ->modalSubmitActionLabel('Guardar cambios')
            ->modalCancelActionLabel('Cancelar')
            ->mutateRecordDataUsing(fn (array $data, ?Inventario $record = null): array => InventarioResource::hidratarDatosEdicion($data, $record))
            ->using(function (?Inventario $record, array $data) use ($esSS): ?Inventario {
                if (! $record || ! Inventario::whereKey($record->getKey())->exists()) {
                    Notification::make()
                        ->title('Registro no disponible')
                        ->body('Este equipo ya no está disponible o fue eliminado por otro usuario.')
                        ->warning()
                        ->send();

                    return $record;
                }

                if ($esSS) {
                    abort_unless(SSInventarioResource::canEdit($record), 403);
                }

                return InventarioResource::guardarCambiosEquipo($record, $data);
            })
            ->successNotificationTitle('Registro actualizado correctamente');

        if ($esSS) {
            $action->authorize(fn (?Inventario $record = null): bool => (bool) (auth()->user()?->activo && ($record ? SSInventarioResource::canEdit($record) : auth()->user()?->can('inventario.editar'))));
        } else {
            $action->authorize(fn (?Inventario $record = null): bool => (bool) (auth()->user()?->activo && ($record ? auth()->user()?->can('update', $record) : auth()->user()?->can('inventario.editar'))));
        }

        return $action;
    }

    public function editarEquipo($id): void
    {
        if (! Inventario::whereKey($id)->exists()) {
            Notification::make()
                ->title('Registro no disponible')
                ->body('Este equipo ya no está disponible o fue eliminado por otro usuario.')
                ->warning()
                ->send();

            return;
        }

        $this->mountAction('editarEquipo', ['id' => $id, 'record' => $id]);
    }

    protected function construirCambioAreaAction(bool $esDirecto): Action
    {
        return Action::make($esDirecto ? 'cambiarArea' : 'solicitarCambioArea')
            ->authorize(fn (?Inventario $record = null): bool => (bool) (auth()->user()?->activo && ($esDirecto ? ($record ? auth()->user()?->can('update', $record) : auth()->user()?->can('viewAny', Inventario::class)) : auth()->user()?->can('viewAny', Inventario::class))))
            ->label($esDirecto ? 'Cambiar área' : 'Solicitar cambio de área')
            ->color('primary')
            ->icon('heroicon-m-arrows-right-left')
            ->slideOver()
            ->modalHeading($esDirecto ? 'Cambiar área de equipo' : 'Solicitar cambio de área')
            ->modalDescription($esDirecto
                ? 'Se actualizará la ubicación física del equipo de forma inmediata.'
                : 'La solicitud quedará registrada en espera de revisión y aprobación por el Administrador.')
            ->model(Inventario::class)
            ->record(function (array $arguments) {
                $id = $arguments['id'] ?? $arguments['record'] ?? null;

                return $id ? Inventario::find($id) : null;
            })
            ->form(ConModalesBajaCambio::getModalCambioAreaFormSchema($esDirecto))
            ->modalSubmitActionLabel($esDirecto ? 'Confirmar cambio' : 'Solicitar cambio')
            ->modalCancelActionLabel('Cancelar')
            ->action(function (?Inventario $record, array $data) use ($esDirecto) {
                if (! $record) {
                    Notification::make()
                        ->title('Registro no disponible')
                        ->body('Este equipo ya no está disponible o fue eliminado por otro usuario.')
                        ->warning()
                        ->send();

                    return;
                }

                try {
                    $origenDeptoObj = $record->departamento ?? $record->area?->departamento;
                    $origenAreaObj = $record->area;

                    if ($esDirecto) {
                        $record->cambiarAreaDirecto($data['departamento_id'], $data['area_id'], $data['aula'] ?? null, null, $data['motivo'] ?? null, auth()->id());
                        ConModalesBajaCambio::guardarMetadatosCambioArea($record, $data, $origenDeptoObj, $origenAreaObj, true);
                        $origenLbl = $origenAreaObj?->nombre ?? 'Sin área';
                        $destinoLbl = $record->fresh(['area'])?->area?->nombre ?? 'Nueva área';
                        $codigo = $record->codigo ?: ('#' . $record->id_inventario);
                        Notification::make()
                            ->title('Cambio registrado')
                            ->body("{$codigo}: {$origenLbl} → {$destinoLbl}")
                            ->success()
                            ->send();
                    } else {
                        $record->solicitarCambioArea($data['departamento_id'], $data['area_id'], $data['aula'] ?? null, null, $data['motivo'] ?? null, auth()->id());
                        ConModalesBajaCambio::guardarMetadatosCambioArea($record, $data, $origenDeptoObj, $origenAreaObj, false);
                        Notification::make()
                            ->title('Solicitud de cambio enviada')
                            ->body('Tu solicitud está pendiente de autorización por el administrador.')
                            ->warning()
                            ->send();
                    }

                    $this->replaceMountedAction('checklistCambioArea', ['id' => $record->getKey(), 'record' => $record->getKey()]);
                } catch (ValidationException $e) {
                    $mensaje = collect($e->errors())->flatten()->first() ?: 'No se pudo procesar el cambio de área.';
                    Notification::make()
                        ->title('No se pudo realizar el cambio de área')
                        ->body($mensaje)
                        ->warning()
                        ->persistent()
                        ->send();
                } catch (ModelNotFoundException) {
                    Notification::make()
                        ->title('Registro no disponible')
                        ->body('Este equipo ya no está disponible o fue eliminado por otro usuario.')
                        ->warning()
                        ->send();
                } catch (AuthorizationException $e) {
                    Notification::make()
                        ->title('Acción no autorizada')
                        ->body($e->getMessage() ?: 'No tienes permisos para realizar esta acción.')
                        ->danger()
                        ->send();
                } catch (\Throwable $e) {
                    Log::error("Error en cambio de área equipo #{$record->id_inventario}: " . $e->getMessage());
                    Notification::make()
                        ->title('Error inesperado')
                        ->body('Ocurrió un problema al cambiar de área. Intenta de nuevo o contacta al administrador.')
                        ->danger()
                        ->send();
                }
            });
    }

    protected function construirBajaAction(bool $esDirecto): Action
    {
        return Action::make($esDirecto ? 'darBaja' : 'solicitarBaja')
            ->authorize(fn (?Inventario $record = null): bool => (bool) (auth()->user()?->activo && ($esDirecto ? ($record ? auth()->user()?->can('delete', $record) : auth()->user()?->can('viewAny', Inventario::class)) : auth()->user()?->can('viewAny', Inventario::class))))
            ->label($esDirecto ? 'Dar de baja' : 'Solicitar baja')
            ->color('danger')
            ->icon('heroicon-m-exclamation-triangle')
            ->slideOver()
            ->modalHeading($esDirecto ? 'Confirmar baja de equipo' : 'Solicitar baja de equipo')
            ->modalDescription($esDirecto
                ? 'El equipo pasará a estado Dado de baja de manera inmediata.'
                : 'La solicitud quedará registrada en espera de revisión y aprobación por el Administrador.')
            ->model(Inventario::class)
            ->record(function (array $arguments) {
                $id = $arguments['id'] ?? $arguments['record'] ?? null;

                return $id ? Inventario::find($id) : null;
            })
            ->form(ConModalesBajaCambio::getModalBajaFormSchema())
            ->modalSubmitActionLabel($esDirecto ? 'Confirmar baja' : 'Solicitar baja')
            ->modalCancelActionLabel('Cancelar')
            ->action(function (?Inventario $record, array $data) use ($esDirecto) {
                if (! $record) {
                    Notification::make()
                        ->title('Registro no disponible')
                        ->body('Este equipo ya no está disponible o fue eliminado por otro usuario.')
                        ->warning()
                        ->send();

                    return;
                }

                try {
                    $datosAdicionales = ConModalesBajaCambio::extraerDatosAdicionalesBaja($data);
                    if ($esDirecto) {
                        $record->darBajaDirecta($data['motivo_baja'], $data['observaciones_baja'], auth()->id(), $datosAdicionales);
                        Notification::make()->title('Equipo dado de baja correctamente')->success()->send();
                    } else {
                        $record->solicitarBaja($data['motivo_baja'], $data['observaciones_baja'], auth()->id(), $datosAdicionales);
                        Notification::make()->title('Solicitud de baja enviada a revisión')->warning()->send();
                    }
                } catch (ValidationException $e) {
                    $mensaje = collect($e->errors())->flatten()->first() ?: 'No se pudo procesar la baja del equipo.';
                    Notification::make()
                        ->title('No se pudo procesar la baja')
                        ->body($mensaje)
                        ->warning()
                        ->persistent()
                        ->send();
                } catch (ModelNotFoundException) {
                    Notification::make()
                        ->title('Registro no disponible')
                        ->body('Este equipo ya no está disponible o fue eliminado por otro usuario.')
                        ->warning()
                        ->send();
                } catch (AuthorizationException $e) {
                    Notification::make()
                        ->title('Acción no autorizada')
                        ->body($e->getMessage() ?: 'No tienes permisos para realizar esta acción.')
                        ->danger()
                        ->send();
                } catch (\Throwable $e) {
                    Log::error("Error en baja de equipo #{$record->id_inventario}: " . $e->getMessage());
                    Notification::make()
                        ->title('Error inesperado')
                        ->body('Ocurrió un problema al dar de baja el equipo. Intenta de nuevo o contacta al administrador.')
                        ->danger()
                        ->send();
                }
            });
    }
}
