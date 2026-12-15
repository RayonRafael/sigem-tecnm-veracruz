<?php

namespace App\Filament\Resources\MantenimientoResource\Actions;

use App\Enums\EstadoMantenimiento;
use App\Filament\Resources\MantenimientoResource\Schemas\MantenimientoFormSchema;
use App\Models\Mantenimiento;
use App\Services\NotificationService;
use App\Support\SigemPdfGenerator;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class MantenimientoAcciones
{
    public static function getTableActions(bool $esAdmin = true): array
    {
        $actions = [
            static::viewAction($esAdmin),
            static::editAction(),
            ...static::getAccionesPdfMantenimiento(false),
        ];

        if ($esAdmin) {
            $actions[] = static::autorizarAction();
            $actions[] = static::completarAction();
            $actions[] = static::cancelarAction();
        } else {
            $actions[] = static::cancelarPropioAction();
        }

        return $actions;
    }

    public static function getBulkActions(bool $esAdmin = true): array
    {
        if (! $esAdmin) {
            return [];
        }

        return [
            Tables\Actions\BulkActionGroup::make([
                \App\Services\SafeDeleteService::configurarDeleteBulkAction(
                    Tables\Actions\DeleteBulkAction::make(),
                    false
                ),
            ]),
        ];
    }

    public static function viewAction(bool $esAdmin = true): Tables\Actions\ViewAction
    {
        $footerActions = $esAdmin
            ? [
                Tables\Actions\Action::make('rechazar_slideover')
                    ->label('Rechazar')
                    ->color('danger')
                    ->icon('heroicon-m-x-circle')
                    ->authorize(fn (): bool => (bool) (auth()->user()?->activo && auth()->user()?->can('mantenimiento.completar')))
                    ->visible(fn (?Mantenimiento $record): bool => $record?->estado === EstadoMantenimiento::PendienteRevisionAdmin->value)
                    ->form([
                        Textarea::make('motivo_rechazo')
                            ->label('Motivo de rechazo')
                            ->required()
                            ->maxLength(500)
                            ->placeholder('Explica por qué se rechaza este reporte de mantenimiento...'),
                    ])
                    ->modalHeading('Rechazar mantenimiento')
                    ->modalDescription(fn (?Mantenimiento $record): HtmlString => static::formatearContextoRechazoMantenimiento($record))
                    ->modalSubmitActionLabel('Confirmar rechazo')
                    ->action(fn (?Mantenimiento $record, array $data) => static::ejecutarAccionSegura($record, 'No se pudo rechazar', fn (Mantenimiento $m) => static::rechazarMantenimiento($m, (string) ($data['motivo_rechazo'] ?? '')))),
                Tables\Actions\Action::make('cancelar_slideover')
                    ->label('Cancelar mantenimiento')
                    ->color('danger')
                    ->icon('heroicon-m-no-symbol')
                    ->authorize(fn (): bool => (bool) (auth()->user()?->activo && (auth()->user()?->esAdmin() || auth()->user()?->can('mantenimiento.completar'))))
                    ->visible(fn (?Mantenimiento $record): bool => $record?->estado === EstadoMantenimiento::EnProceso->value)
                    ->form([
                        Textarea::make('motivo_rechazo')
                            ->label('Motivo de cancelación')
                            ->required()
                            ->maxLength(500)
                            ->placeholder('Indica por qué se cancela el mantenimiento en curso...'),
                    ])
                    ->modalHeading('Cancelar mantenimiento en curso')
                    ->modalDescription(fn (?Mantenimiento $record): HtmlString => static::formatearContextoRechazoMantenimiento($record, 'El servicio se cancelará y el equipo volverá a Asignado o Disponible según su área.'))
                    ->modalSubmitActionLabel('Confirmar cancelación')
                    ->action(fn (?Mantenimiento $record, array $data) => static::ejecutarAccionSegura($record, 'No se pudo cancelar', fn (Mantenimiento $m) => static::cancelarMantenimiento($m, (string) ($data['motivo_rechazo'] ?? '')))),
                ...static::getAccionesPdfMantenimiento(true),
                Tables\Actions\Action::make('completar_slideover')
                    ->label('Completar')
                    ->color('success')
                    ->icon('heroicon-m-check-badge')
                    ->authorize(fn (): bool => (bool) (auth()->user()?->activo && auth()->user()?->can('mantenimiento.completar')))
                    ->visible(fn (?Mantenimiento $record): bool => $record?->estado === EstadoMantenimiento::EnProceso->value)
                    ->modalHeading('Completar mantenimiento')
                    ->modalDescription('Se marcará el servicio como finalizado y el equipo volverá a su estado correspondiente.')
                    ->form(MantenimientoFormSchema::getCompletarFormSchema())
                    ->modalSubmitActionLabel('Completar')
                    ->action(fn (?Mantenimiento $record, array $data) => static::ejecutarAccionSegura($record, 'No se pudo completar', fn (Mantenimiento $m) => static::completarMantenimiento($m, $data))),
                Tables\Actions\Action::make('autorizar_slideover')
                    ->label('Autorizar servicio')
                    ->color('primary')
                    ->icon('heroicon-m-check-circle')
                    ->authorize(fn (): bool => (bool) (auth()->user()?->activo && auth()->user()?->can('mantenimiento.completar')))
                    ->visible(fn (?Mantenimiento $record): bool => $record?->estado === EstadoMantenimiento::PendienteRevisionAdmin->value)
                    ->requiresConfirmation()
                    ->modalHeading('Autorizar mantenimiento')
                    ->modalDescription('El reporte pasará a En proceso y el equipo permanecerá en estado En mantenimiento.')
                    ->modalSubmitActionLabel('Sí, autorizar')
                    ->action(fn (?Mantenimiento $record) => static::ejecutarAccionSegura($record, 'No se pudo autorizar', fn (Mantenimiento $m) => static::autorizarMantenimiento($m))),
            ]
            : [
                Tables\Actions\Action::make('cancelar_propio_slideover')
                    ->label('Cancelar reporte')
                    ->color('danger')
                    ->icon('heroicon-m-no-symbol')
                    ->visible(fn (?Mantenimiento $record): bool => $record !== null
                        && $record->estado === EstadoMantenimiento::PendienteRevisionAdmin->value
                        && (int) $record->id_usuario_solicita === (int) auth()->id())
                    ->alpineClickHandler(fn (?Mantenimiento $record) => "\$wire.replaceMountedTableAction('cancelar_mantenimiento', '{$record?->getKey()}')"),
                ...static::getAccionesPdfMantenimiento(true),
            ];

        return Tables\Actions\ViewAction::make()
            ->iconButton()
            ->tooltip('Ver detalle')
            ->extraAttributes(['title' => 'Ver detalle'])
            ->slideOver()
            ->modalHeading(fn (?Mantenimiento $record) => 'Mantenimiento #' . ($record?->id_mantenimiento ? str_pad($record->id_mantenimiento, 4, '0', STR_PAD_LEFT) : '—'))
            ->modalDescription(fn (?Mantenimiento $record) => new HtmlString(
                'Equipo: <b>' . e($record?->inventario?->codigo ?? $record?->inventario?->num_serie ?? '—') . '</b> · ' . e($record?->fecha_solicitud?->format('d/m/Y') ?? '—')
            ))
            ->modalCancelActionLabel('Cerrar')
            ->extraModalFooterActions($footerActions);
    }

    public static function editAction(): Tables\Actions\EditAction
    {
        return Tables\Actions\EditAction::make()
            ->iconButton()
            ->tooltip('Editar')
            ->extraAttributes(['title' => 'Editar'])
            ->visible(fn (Mantenimiento $record): bool => (bool) auth()->user()?->can('update', $record))
            ->modalHeading(fn (?Mantenimiento $record) => 'Editar Mantenimiento #' . ($record?->id_mantenimiento ? str_pad($record->id_mantenimiento, 4, '0', STR_PAD_LEFT) : '—'))
            ->successNotificationTitle('Mantenimiento actualizado exitosamente');
    }

    public static function autorizarAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('autorizar')
            ->iconButton()
            ->color('primary')
            ->icon('heroicon-m-check-circle')
            ->tooltip('Autorizar mantenimiento')
            ->extraAttributes(['title' => 'Autorizar mantenimiento'])
            ->authorize(fn (): bool => (bool) (auth()->user()?->activo && auth()->user()?->can('mantenimiento.completar')))
            ->visible(fn (Mantenimiento $record): bool => $record->estado === EstadoMantenimiento::PendienteRevisionAdmin->value)
            ->requiresConfirmation()
            ->modalHeading(fn (Mantenimiento $record) => 'Autorizar mantenimiento #' . str_pad($record->id_mantenimiento, 4, '0', STR_PAD_LEFT))
            ->modalDescription('El reporte pasará a En proceso y el equipo permanecerá en estado En mantenimiento.')
            ->modalSubmitActionLabel('Sí, autorizar')
            ->action(fn (?Mantenimiento $record) => static::ejecutarAccionSegura($record, 'No se pudo autorizar', fn (Mantenimiento $m) => static::autorizarMantenimiento($m)));
    }

    public static function completarAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('completar')
            ->iconButton()
            ->color('success')
            ->icon('heroicon-m-check-badge')
            ->tooltip('Completar mantenimiento')
            ->extraAttributes(['title' => 'Completar mantenimiento'])
            ->authorize(fn (): bool => (bool) (auth()->user()?->activo && auth()->user()?->can('mantenimiento.completar')))
            ->visible(fn (Mantenimiento $record): bool => $record->estado === EstadoMantenimiento::EnProceso->value)
            ->modalHeading(fn (Mantenimiento $record) => 'Completar mantenimiento #' . str_pad($record->id_mantenimiento, 4, '0', STR_PAD_LEFT))
            ->modalDescription('Se marcará el servicio como finalizado y el equipo volverá a su estado correspondiente.')
            ->form(MantenimientoFormSchema::getCompletarFormSchema())
            ->modalSubmitActionLabel('Completar')
            ->action(fn (?Mantenimiento $record, array $data) => static::ejecutarAccionSegura($record, 'No se pudo completar', fn (Mantenimiento $m) => static::completarMantenimiento($m, $data)));
    }

    public static function cancelarAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('cancelar')
            ->label('Cancelar mantenimiento')
            ->iconButton()
            ->color('danger')
            ->icon('heroicon-m-no-symbol')
            ->tooltip('Cancelar / Rechazar mantenimiento')
            ->extraAttributes(['title' => 'Cancelar mantenimiento'])
            ->authorize(fn (): bool => (bool) (auth()->user()?->activo && (auth()->user()?->esAdmin() || auth()->user()?->can('mantenimiento.completar'))))
            ->visible(fn (Mantenimiento $record): bool => in_array($record->estado, [
                EstadoMantenimiento::PendienteRevisionAdmin->value,
                EstadoMantenimiento::EnProceso->value,
            ], true))
            ->form([
                Textarea::make('motivo_rechazo')
                    ->label('Motivo de rechazo / cancelación')
                    ->required()
                    ->maxLength(500)
                    ->placeholder('Indica el motivo del rechazo o cancelación...'),
            ])
            ->modalHeading(fn (Mantenimiento $record) => ($record->estado === EstadoMantenimiento::PendienteRevisionAdmin->value ? 'Rechazar mantenimiento #' : 'Cancelar mantenimiento #') . str_pad($record->id_mantenimiento, 4, '0', STR_PAD_LEFT))
            ->modalDescription(fn (Mantenimiento $record): HtmlString => static::formatearContextoRechazoMantenimiento($record))
            ->modalSubmitActionLabel('Confirmar')
            ->action(function (?Mantenimiento $record, array $data): void {
                $motivo = (string) ($data['motivo_rechazo'] ?? '');
                if ($record?->estado === EstadoMantenimiento::PendienteRevisionAdmin->value) {
                    static::ejecutarAccionSegura($record, 'No se pudo rechazar', fn (Mantenimiento $m) => static::rechazarMantenimiento($m, $motivo));
                } else {
                    static::ejecutarAccionSegura($record, 'No se pudo cancelar', fn (Mantenimiento $m) => static::cancelarMantenimiento($m, $motivo));
                }
            });
    }

    /**
     * Permite a Servicio Social cancelar su propio reporte mientras esté en Pendiente Revision Admin (G-11).
     */
    public static function cancelarPropioAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('cancelar_mantenimiento')
            ->label('Cancelar')
            ->iconButton()
            ->color('danger')
            ->icon('heroicon-m-x-circle')
            ->tooltip('Cancelar mi reporte')
            ->extraAttributes(['title' => 'Cancelar mantenimiento'])
            ->visible(fn (Mantenimiento $record): bool => $record->estado === EstadoMantenimiento::PendienteRevisionAdmin->value
                && (int) $record->id_usuario_solicita === (int) auth()->id())
            ->form([
                Textarea::make('motivo_cancelacion')
                    ->label('Motivo de cancelación')
                    ->required()
                    ->maxLength(500)
                    ->placeholder('Explica por qué deseas cancelar este reporte de mantenimiento...'),
            ])
            ->modalHeading(fn (Mantenimiento $record) => 'Cancelar mantenimiento #' . str_pad($record->id_mantenimiento, 4, '0', STR_PAD_LEFT))
            ->modalDescription('El reporte se cancelará y el equipo volverá a su estado anterior (Asignado o Disponible).')
            ->modalSubmitActionLabel('Confirmar cancelación')
            ->action(function (?Mantenimiento $record, array $data): void {
                if (! $record) {
                    return;
                }
                static::cancelarPropioMantenimiento($record, (string) ($data['motivo_cancelacion'] ?? ''));
                Notification::make()->title('Mantenimiento cancelado')->success()->send();
            });
    }

    /**
     * Cancela un reporte de mantenimiento propio en revisión con verificación estricta en servidor (G-11).
     */
    public static function cancelarPropioMantenimiento(Mantenimiento $record, string $motivoCancelacion): void
    {
        $user = auth()->user();
        if (! $user || ! $user->activo || (int) $record->id_usuario_solicita !== (int) $user->id) {
            abort(403, 'Solo puedes cancelar tus propios reportes de mantenimiento.');
        }

        DB::transaction(function () use ($record, $user, $motivoCancelacion): void {
            $mant = Mantenimiento::whereKey($record->id_mantenimiento)
                ->lockForUpdate()
                ->firstOrFail();

            if ($mant->estado !== EstadoMantenimiento::PendienteRevisionAdmin->value) {
                throw ValidationException::withMessages([
                    'estado' => ['Solo puedes cancelar un mantenimiento mientras está en revisión.'],
                ]);
            }

            $motivoLimpio = trim($motivoCancelacion);
            $obsActual = trim((string) ($mant->observaciones ?? ''));
            $linea = "CANCELADO por {$user->name}: {$motivoLimpio}";

            // MantenimientoObserver::updated() libera el equipo automáticamente a Asignado/Disponible.
            $mant->update([
                'estado' => EstadoMantenimiento::Cancelado->value,
                'observaciones' => $obsActual !== '' ? "{$obsActual}\n{$linea}" : $linea,
            ]);
        });
    }

    protected static function formatearContextoRechazoMantenimiento(?Mantenimiento $record, ?string $nota = null): HtmlString
    {
        if (! $record) {
            return new HtmlString('Indica el motivo del rechazo:');
        }

        $codigo = e($record->inventario?->codigo ?? $record->inventario?->num_serie ?? ('#' . $record->id_inventario));
        $falla = e(\Illuminate\Support\Str::limit((string) ($record->descripcion_falla ?? '—'), 160));
        $reporto = e($record->usuarioSolicita?->name ?? '—');
        $rol = e($record->tipo_servicio ?: ($record->usuarioSolicita?->etiquetaRol() ?? 'Servicio Social'));

        $lineas = [
            "<strong>Equipo:</strong> {$codigo}",
            "<strong>Falla:</strong> {$falla}",
            "<strong>Reportó:</strong> {$reporto} ({$rol})",
        ];
        if (filled($nota)) {
            $lineas[] = e($nota);
        }
        $lineas[] = 'Indica el motivo:';

        return new HtmlString(implode('<br>', $lineas));
    }

    protected static function ejecutarAccionSegura(?Mantenimiento $record, string $tituloError, callable $accion): void
    {
        if (! $record) {
            Notification::make()
                ->title('Registro no disponible')
                ->body('Este reporte de mantenimiento ya no está disponible o fue eliminado por otro usuario.')
                ->warning()
                ->send();

            return;
        }

        try {
            $accion($record);
        } catch (ValidationException $e) {
            $mensaje = collect($e->errors())->flatten()->first() ?: $tituloError;
            Notification::make()
                ->title($tituloError)
                ->body($mensaje)
                ->warning()
                ->persistent()
                ->send();
        } catch (ModelNotFoundException) {
            Notification::make()
                ->title('Registro no disponible')
                ->body('Este reporte de mantenimiento ya no está disponible o fue eliminado por otro usuario.')
                ->warning()
                ->send();
        } catch (\Throwable $e) {
            Log::error("{$tituloError} (mantenimiento #{$record->id_mantenimiento}): " . $e->getMessage());
            Notification::make()
                ->title('Error inesperado')
                ->body('Ocurrió un problema al procesar el mantenimiento. Intenta de nuevo o contacta al administrador.')
                ->danger()
                ->send();
        }
    }

    public static function autorizarMantenimiento(Mantenimiento $record): void
    {
        DB::transaction(function () use ($record): void {
            $mant = Mantenimiento::whereKey($record->id_mantenimiento)
                ->lockForUpdate()
                ->firstOrFail();

            if ($mant->estado !== EstadoMantenimiento::PendienteRevisionAdmin->value) {
                $estadoActual = EstadoMantenimiento::labelFor($mant->estado);

                throw ValidationException::withMessages([
                    'estado' => ["Solo se puede autorizar un mantenimiento en revisión (actual: {$estadoActual})."],
                ]);
            }

            // MantenimientoObserver::updated() corre dentro de esta misma transacción (FN-13).
            $mant->update([
                'estado' => EstadoMantenimiento::EnProceso->value,
                'fecha_inicio' => now(),
            ]);
        });

        Notification::make()->title('Mantenimiento autorizado correctamente')->success()->send();

        if ($record->id_usuario_solicita && (int) $record->id_usuario_solicita !== (int) auth()->id()) {
            $folio = '#' . str_pad((string) $record->id_mantenimiento, 4, '0', STR_PAD_LEFT);
            $codigo = $record->inventario?->codigo ?? $record->inventario?->num_serie ?? 'equipo';
            NotificationService::notifyUser((int) $record->id_usuario_solicita, 'mantenimiento_autorizado', [
                'titulo' => "Mantenimiento {$folio} autorizado",
                'mensaje' => "Tu reporte {$folio} ({$codigo}) fue autorizado y pasó a En proceso.",
                'mantenimiento_id' => $record->id_mantenimiento,
                'action_url' => '/servicio-social/mantenimientos',
            ]);
        }
    }

    public static function rechazarMantenimiento(Mantenimiento $record, ?string $motivoRechazo = null): void
    {
        DB::transaction(function () use ($record, $motivoRechazo): void {
            $mant = Mantenimiento::whereKey($record->id_mantenimiento)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($mant->estado, [
                EstadoMantenimiento::PendienteRevisionAdmin->value,
                EstadoMantenimiento::EnProceso->value,
            ], true)) {
                $estadoActual = EstadoMantenimiento::labelFor($mant->estado);

                throw ValidationException::withMessages([
                    'estado' => ["No se puede rechazar un mantenimiento en estado {$estadoActual}."],
                ]);
            }

            $payload = ['estado' => EstadoMantenimiento::Cancelado->value];
            $motivoLimpio = trim((string) ($motivoRechazo ?? ''));
            if ($motivoLimpio !== '') {
                $adminNombre = auth()->user()?->name ?? 'Administrador';
                $obsActual = trim((string) ($mant->observaciones ?? ''));
                $lineaRechazo = "RECHAZADO por {$adminNombre}: {$motivoLimpio}";
                $payload['observaciones'] = $obsActual !== '' ? "{$obsActual}\n{$lineaRechazo}" : $lineaRechazo;
            }

            // MantenimientoObserver::updated() restaura Asignado/Disponible dentro de esta transacción (FN-05, FN-13).
            $mant->update($payload);
        });

        Notification::make()->title('Mantenimiento rechazado')->danger()->send();

        if ($record->id_usuario_solicita && (int) $record->id_usuario_solicita !== (int) auth()->id()) {
            $folio = '#' . str_pad((string) $record->id_mantenimiento, 4, '0', STR_PAD_LEFT);
            $detalleMotivo = filled($motivoRechazo) ? ' Motivo: ' . trim((string) $motivoRechazo) : '';
            NotificationService::notifyUser((int) $record->id_usuario_solicita, 'mantenimiento_rechazado', [
                'titulo' => "Mantenimiento {$folio} rechazado",
                'mensaje' => "Tu reporte {$folio} fue rechazado.{$detalleMotivo}",
                'mantenimiento_id' => $record->id_mantenimiento,
                'action_url' => '/servicio-social/mantenimientos',
            ]);
        }
    }

    public static function cancelarMantenimiento(Mantenimiento $record, ?string $motivoCancelacion = null): void
    {
        DB::transaction(function () use ($record, $motivoCancelacion): void {
            $mant = Mantenimiento::whereKey($record->id_mantenimiento)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($mant->estado, [
                EstadoMantenimiento::PendienteRevisionAdmin->value,
                EstadoMantenimiento::EnProceso->value,
            ], true)) {
                $estadoActual = EstadoMantenimiento::labelFor($mant->estado);

                throw ValidationException::withMessages([
                    'estado' => ["No se puede cancelar un mantenimiento en estado {$estadoActual}."],
                ]);
            }

            $payload = ['estado' => EstadoMantenimiento::Cancelado->value];
            $motivoLimpio = trim((string) ($motivoCancelacion ?? ''));
            if ($motivoLimpio !== '') {
                $adminNombre = auth()->user()?->name ?? 'Administrador';
                $obsActual = trim((string) ($mant->observaciones ?? ''));
                $linea = "CANCELADO por {$adminNombre}: {$motivoLimpio}";
                $payload['observaciones'] = $obsActual !== '' ? "{$obsActual}\n{$linea}" : $linea;
            }

            // MantenimientoObserver::updated() restaura Asignado/Disponible dentro de esta transacción (FN-05, FN-07, FN-13).
            $mant->update($payload);
        });

        Notification::make()->title('Mantenimiento cancelado')->warning()->send();

        if ($record->id_usuario_solicita && (int) $record->id_usuario_solicita !== (int) auth()->id()) {
            $folio = '#' . str_pad((string) $record->id_mantenimiento, 4, '0', STR_PAD_LEFT);
            $detalleMotivo = filled($motivoCancelacion) ? ' Motivo: ' . trim((string) $motivoCancelacion) : '';
            NotificationService::notifyUser((int) $record->id_usuario_solicita, 'mantenimiento_cancelado', [
                'titulo' => "Mantenimiento {$folio} cancelado",
                'mensaje' => "Tu reporte {$folio} fue cancelado.{$detalleMotivo}",
                'mantenimiento_id' => $record->id_mantenimiento,
                'action_url' => '/servicio-social/mantenimientos',
            ]);
        }
    }

    public static function completarMantenimiento(Mantenimiento $record, array $data = []): void
    {
        DB::transaction(function () use ($record, $data): void {
            $mant = Mantenimiento::whereKey($record->id_mantenimiento)
                ->lockForUpdate()
                ->firstOrFail();

            if ($mant->estado !== EstadoMantenimiento::EnProceso->value) {
                $estadoActual = EstadoMantenimiento::labelFor($mant->estado);

                throw ValidationException::withMessages([
                    'estado' => ["Solo se puede completar un mantenimiento En proceso (actual: {$estadoActual})."],
                ]);
            }

            $update = [
                'estado' => EstadoMantenimiento::Completado->value,
                'fecha_fin' => now(),
            ];

            if (filled($data['descripcion_trabajo'] ?? null)) {
                $update['descripcion_trabajo'] = trim((string) $data['descripcion_trabajo']);
            }

            // MantenimientoObserver::updated() restaura Asignado/Disponible dentro de esta transacción (FN-13).
            $mant->update($update);
        });

        Notification::make()->title('Mantenimiento completado')->success()->send();
    }

    public static function puedeDescargarOrdenTrabajo(?Mantenimiento $record): bool
    {
        return $record !== null && in_array($record->estado, [
            EstadoMantenimiento::PendienteRevisionAdmin->value,
            EstadoMantenimiento::EnProceso->value,
            EstadoMantenimiento::Completado->value,
        ], true);
    }

    public static function puedeDescargarListaVerificacion(?Mantenimiento $record): bool
    {
        return $record !== null && $record->estado === EstadoMantenimiento::Completado->value;
    }

    /**
     * Construye las acciones de descarga PDF (Formato 2 y Formato 3) para filas o slide-over.
     *
     * @return array<int, Tables\Actions\Action>
     */
    public static function getAccionesPdfMantenimiento(bool $enSlideOver = false): array
    {
        $sufijo = $enSlideOver ? 'Detalle' : '';

        $ordenTrabajo = Tables\Actions\Action::make('ordenTrabajo' . $sufijo)
            ->label('Orden de Trabajo')
            ->color('gray')
            ->icon('heroicon-m-document-text')
            ->tooltip('Descargar Orden de Trabajo (PDF)')
            ->visible(fn (?Mantenimiento $record): bool => static::puedeDescargarOrdenTrabajo($record))
            ->action(fn (Mantenimiento $record) => SigemPdfGenerator::descargarOrdenTrabajo($record));

        $listaVerificacion = Tables\Actions\Action::make('listaVerificacion' . $sufijo)
            ->label('Lista Verificación')
            ->color('gray')
            ->icon('heroicon-m-clipboard-document-check')
            ->tooltip('Descargar Lista de Verificación (PDF)')
            ->visible(fn (?Mantenimiento $record): bool => static::puedeDescargarListaVerificacion($record))
            ->action(fn (Mantenimiento $record) => SigemPdfGenerator::descargarListaVerificacion($record));

        if ($enSlideOver) {
            $ordenTrabajo->extraAttributes(['class' => 'sigem-pdf-btn']);
            $listaVerificacion->extraAttributes(['class' => 'sigem-pdf-btn']);
        } else {
            $ordenTrabajo->iconButton()->extraAttributes([
                'class' => 'sigem-pdf-row-btn',
                'title' => 'Descargar Orden de Trabajo (PDF)',
            ]);
            $listaVerificacion->iconButton()->extraAttributes([
                'class' => 'sigem-pdf-row-btn',
                'title' => 'Descargar Lista de Verificación (PDF)',
            ]);
        }

        return [$ordenTrabajo, $listaVerificacion];
    }
}
