<?php

namespace App\Filament\Resources\SolicitudResource\Actions;

use App\Enums\TipoSolicitud;
use App\Models\DetalleSolicitud;
use App\Models\Material;
use App\Models\Solicitud;
use App\Services\NotificationService;
use App\Support\SigemPdfGenerator;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class SolicitudAcciones
{
    public static function getTableActions(bool $esAdmin = true): array
    {
        $actions = [
            static::viewAction($esAdmin),
            static::editAction(),
            ...static::getAccionesPdfSolicitud(false),
        ];

        if ($esAdmin) {
            $actions[] = static::autorizarAction();
            $actions[] = static::rechazarAction();
            $actions[] = static::completarAction();
            $actions[] = static::cancelarAction();
        } else {
            $actions[] = static::cancelarPropiaAction();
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

    /**
     * Crea Solicitud + DetalleSolicitud atómicamente con lockForUpdate sobre Material (FN-20).
     */
    public static function crearConDetalle(array $data): Solicitud
    {
        $productoId = isset($data['id_producto']) && filled($data['id_producto'])
            ? (int) $data['id_producto']
            : null;
        $cantidad = max(1, (int) ($data['cantidad'] ?? 1));
        $inventarioId = isset($data['id_inventario']) && filled($data['id_inventario'])
            ? (int) $data['id_inventario']
            : null;

        unset($data['id_producto'], $data['cantidad'], $data['id_inventario']);

        $tipoRaw = $data['tipo_movimiento'] ?? $data['tipo_solicitud'] ?? TipoSolicitud::AsignacionPermanente->value;
        $data['tipo_movimiento'] = TipoSolicitud::normalize((string) $tipoRaw);
        unset($data['tipo_solicitud']);

        $data['id_usuario'] = auth()->id() ?? ($data['id_usuario'] ?? null);
        $esAdminCreando = (bool) (auth()->user()?->esAdmin() && (int) $data['id_usuario'] === (int) auth()->id());

        // G-13: Prevenir solicitudes duplicadas en estado Pendiente para el mismo usuario, receptor y material
        if (! $esAdminCreando && $productoId !== null && ! empty($data['id_usuario']) && ! empty($data['id_receptor'])) {
            $duplicado = Solicitud::query()
                ->where('id_usuario', $data['id_usuario'])
                ->where('id_receptor', $data['id_receptor'])
                ->where('estado', 'Pendiente')
                ->whereHas('detalles', fn ($q) => $q->where('id_producto', $productoId))
                ->first();

            if ($duplicado) {
                $folioDup = 'FOLIO-' . str_pad((string) $duplicado->id_solicitud, 5, '0', STR_PAD_LEFT);
                Notification::make()
                    ->warning()
                    ->title('Solicitud duplicada')
                    ->body("Ya tienes una solicitud pendiente para este material ({$folioDup}). Espera a que sea resuelta antes de crear otra.")
                    ->send();

                throw ValidationException::withMessages([
                    'id_producto' => [
                        "Ya tienes una solicitud pendiente para este material ({$folioDup}). Espera a que sea resuelta antes de crear otra.",
                    ],
                ]);
            }
        }

        // G-10: Si la crea un Administrador, se auto-autoriza al momento (revalidando stock dentro del lock)
        if ($esAdminCreando) {
            $data['estado'] = 'Autorizado';
            $data['autorizado_por'] = auth()->id();
            $data['fecha_autorizacion'] = now();
        } else {
            $data['estado'] = 'Pendiente';
        }

        $solicitudCreada = DB::transaction(function () use ($data, $productoId, $cantidad, $inventarioId): Solicitud {
            if ($productoId !== null) {
                $material = Material::whereKey($productoId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $requiereStock = TipoSolicitud::tryFrom($data['tipo_movimiento'])?->requiereStock() ?? false;
                if ($requiereStock) {
                    $stockDisponible = $material->calcularStockActual();
                    if ($stockDisponible < $cantidad) {
                        throw ValidationException::withMessages([
                            'id_producto' => [
                                "Stock insuficiente para \"{$material->nombre}\": hay {$stockDisponible} disponibles, se solicitaron {$cantidad}.",
                            ],
                        ]);
                    }
                }
            }

            $solicitud = Solicitud::create($data);

            if ($productoId !== null) {
                DetalleSolicitud::create([
                    'id_solicitud' => $solicitud->id_solicitud,
                    'id_producto' => $productoId,
                    'id_inventario' => $inventarioId,
                    'cantidad' => $cantidad,
                ]);
            }

            return $solicitud;
        });

        if ($esAdminCreando) {
            Notification::make()
                ->success()
                ->title('Solicitud autorizada automáticamente')
                ->body('Como Administrador, tu solicitud fue autorizada al momento.')
                ->send();
        } else {
            $solicitanteNombre = $solicitudCreada->usuario?->name ?? auth()->user()?->name ?? 'Usuario';
            $materialNombre = $productoId ? (Material::find($productoId)?->nombre ?? 'Material') : 'Material';
            $folio = 'FOLIO-' . str_pad((string) $solicitudCreada->id_solicitud, 5, '0', STR_PAD_LEFT);
            NotificationService::notifyAdmins('solicitud_material', [
                'titulo' => 'Nueva solicitud de material',
                'mensaje' => "{$solicitanteNombre} solicita {$cantidad} × {$materialNombre} ({$folio}).",
                'solicitud_id' => $solicitudCreada->id_solicitud,
                'action_url' => '/admin/solicituds',
            ]);
        }

        return $solicitudCreada;
    }

    /**
     * Actualiza Solicitud + DetalleSolicitud en una única transacción atómica (FN-03, FN-04).
     */
    public static function actualizarConDetalle(Solicitud $record, array $data): Solicitud
    {
        unset($data['estado'], $data['id_usuario']);

        if (isset($data['tipo_movimiento']) || isset($data['tipo_solicitud'])) {
            $data['tipo_movimiento'] = TipoSolicitud::normalize((string) ($data['tipo_movimiento'] ?? $data['tipo_solicitud']));
            unset($data['tipo_solicitud']);
        }

        $tieneProducto = array_key_exists('id_producto', $data) && filled($data['id_producto']);
        $productoId = $tieneProducto ? (int) $data['id_producto'] : null;
        $cantidad = max(1, (int) ($data['cantidad'] ?? 1));

        unset($data['id_producto'], $data['cantidad'], $data['id_inventario']);

        return DB::transaction(function () use ($record, $data, $productoId, $cantidad): Solicitud {
            $solicitud = Solicitud::whereKey($record->id_solicitud)
                ->lockForUpdate()
                ->firstOrFail();

            if ($solicitud->estado !== 'Pendiente') {
                throw ValidationException::withMessages([
                    'estado' => ["Solo se pueden editar solicitudes en estado Pendiente (actual: {$solicitud->estado})."],
                ]);
            }

            $tipoFinal = $data['tipo_movimiento'] ?? $solicitud->tipo_movimiento;

            $requiereStock = TipoSolicitud::tryFrom($tipoFinal)?->requiereStock() ?? false;
            if ($productoId !== null && $requiereStock) {
                $material = Material::whereKey($productoId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $stockDisponible = $material->calcularStockActual();
                if ($stockDisponible < $cantidad) {
                    throw ValidationException::withMessages([
                        'id_producto' => [
                            "Stock insuficiente para \"{$material->nombre}\": hay {$stockDisponible} disponibles, se solicitaron {$cantidad}.",
                        ],
                    ]);
                }
            }

            $solicitud->update($data);

            if ($productoId !== null) {
                $detalle = $solicitud->detalles()->first();
                if ($detalle) {
                    $detalle->update([
                        'id_producto' => $productoId,
                        'cantidad' => $cantidad,
                    ]);
                } else {
                    DetalleSolicitud::create([
                        'id_solicitud' => $solicitud->id_solicitud,
                        'id_producto' => $productoId,
                        'cantidad' => $cantidad,
                    ]);
                }
            }

            return $solicitud->fresh();
        });
    }

    /**
     * Autoriza una solicitud en transacción atómica revalidando stock con lockForUpdate (FN-01).
     */
    public static function autorizar(Solicitud $record, ?int $userId = null): Solicitud
    {
        $solicitudAutorizada = DB::transaction(function () use ($record, $userId): Solicitud {
            $solicitud = Solicitud::whereKey($record->id_solicitud)
                ->lockForUpdate()
                ->firstOrFail();

            if ($solicitud->estado !== 'Pendiente') {
                throw ValidationException::withMessages([
                    'estado' => ["La solicitud ya fue procesada (estado: {$solicitud->estado})."],
                ]);
            }

            $requiereStock = in_array($solicitud->tipo_movimiento, [
                TipoSolicitud::AsignacionPermanente->value,
                TipoSolicitud::AsignacionTemporal->value,
            ], true);

            $detalles = $solicitud->detalles()->orderBy('id_producto')->get();
            foreach ($detalles as $detalle) {
                if (! $detalle->id_producto) {
                    continue;
                }

                $material = Material::whereKey($detalle->id_producto)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($requiereStock) {
                    $stockDisponible = $material->calcularStockActual();
                    $cantidadSolicitada = max(1, (int) $detalle->cantidad);

                    if ($stockDisponible < $cantidadSolicitada) {
                        throw ValidationException::withMessages([
                            'stock' => [
                                "Stock insuficiente para \"{$material->nombre}\": hay {$stockDisponible} disponibles, se solicitaron {$cantidadSolicitada}.",
                            ],
                        ]);
                    }
                }
            }

            $solicitud->update([
                'estado' => 'Autorizado',
                'autorizado_por' => $userId ?? auth()->id(),
                'fecha_autorizacion' => now(),
            ]);

            return $solicitud->fresh();
        });

        if ($solicitudAutorizada->id_usuario && (int) $solicitudAutorizada->id_usuario !== (int) ($userId ?? auth()->id())) {
            $folio = 'FOLIO-' . str_pad((string) $solicitudAutorizada->id_solicitud, 5, '0', STR_PAD_LEFT);
            NotificationService::notifyUser((int) $solicitudAutorizada->id_usuario, 'solicitud_autorizada', [
                'titulo' => "Solicitud {$folio} autorizada",
                'mensaje' => "Tu solicitud {$folio} fue autorizada por el administrador.",
                'solicitud_id' => $solicitudAutorizada->id_solicitud,
                'action_url' => '/servicio-social/solicituds',
            ]);
        }

        return $solicitudAutorizada;
    }

    /**
     * Rechaza una solicitud en estado Pendiente dentro de transacción atómica (G-06).
     */
    public static function rechazar(Solicitud $record, ?int $userId = null, ?string $motivoRechazo = null): Solicitud
    {
        $solicitudActualizada = DB::transaction(function () use ($record, $userId, $motivoRechazo): Solicitud {
            $solicitud = Solicitud::whereKey($record->id_solicitud)
                ->lockForUpdate()
                ->firstOrFail();

            if ($solicitud->estado !== 'Pendiente') {
                throw ValidationException::withMessages([
                    'estado' => ["Solo se puede rechazar una solicitud en estado Pendiente (actual: {$solicitud->estado})."],
                ]);
            }

            $adminId = $userId ?? auth()->id();
            $payload = [
                'estado' => 'Rechazado',
                'autorizado_por' => $adminId,
            ];

            $motivoLimpio = trim((string) ($motivoRechazo ?? ''));
            if ($motivoLimpio !== '') {
                $adminNombre = auth()->user()?->name ?? (\App\Models\User::find($adminId)?->name ?? 'Administrador');
                $obsActual = trim((string) ($solicitud->observaciones ?? ''));
                $lineaRechazo = "RECHAZADO por {$adminNombre}: {$motivoLimpio}";
                $payload['observaciones'] = $obsActual !== '' ? "{$obsActual}\n{$lineaRechazo}" : $lineaRechazo;
            }

            $solicitud->update($payload);

            return $solicitud->fresh();
        });

        if ($solicitudActualizada->id_usuario && (int) $solicitudActualizada->id_usuario !== (int) ($userId ?? auth()->id())) {
            $folio = 'FOLIO-' . str_pad((string) $solicitudActualizada->id_solicitud, 5, '0', STR_PAD_LEFT);
            $detalleMotivo = filled($motivoRechazo) ? ' Motivo: ' . trim((string) $motivoRechazo) : '';
            NotificationService::notifyUser((int) $solicitudActualizada->id_usuario, 'solicitud_rechazada', [
                'titulo' => "Solicitud {$folio} rechazada",
                'mensaje' => "Tu solicitud {$folio} fue rechazada.{$detalleMotivo}",
                'solicitud_id' => $solicitudActualizada->id_solicitud,
                'action_url' => '/servicio-social/solicituds',
            ]);
        }

        return $solicitudActualizada;
    }

    /**
     * Completa una solicitud Autorizada (Autorizado -> Completado) y registra fecha_devolucion_real (FN-02).
     */
    public static function completar(Solicitud $record): Solicitud
    {
        return DB::transaction(function () use ($record): Solicitud {
            $solicitud = Solicitud::whereKey($record->id_solicitud)
                ->lockForUpdate()
                ->firstOrFail();

            if ($solicitud->estado !== 'Autorizado') {
                throw ValidationException::withMessages([
                    'estado' => ["Solo se puede completar una solicitud Autorizada (actual: {$solicitud->estado})."],
                ]);
            }

            $solicitud->update([
                'estado' => 'Completado',
                'fecha_devolucion_real' => now(),
            ]);

            return $solicitud->fresh();
        });
    }

    /**
     * Cancela una solicitud en estado Pendiente o Autorizado (FN-02).
     */
    public static function cancelar(Solicitud $record): Solicitud
    {
        return DB::transaction(function () use ($record): Solicitud {
            $solicitud = Solicitud::whereKey($record->id_solicitud)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($solicitud->estado, ['Pendiente', 'Autorizado'], true)) {
                throw ValidationException::withMessages([
                    'estado' => ["No se puede cancelar una solicitud en estado {$solicitud->estado}."],
                ]);
            }

            $solicitud->update([
                'estado' => 'Cancelado',
            ]);

            return $solicitud->fresh();
        });
    }

    public static function viewAction(bool $esAdmin = true): Tables\Actions\ViewAction
    {
        $footerActions = $esAdmin
            ? [
                Tables\Actions\Action::make('rechazar_slideover')
                    ->label('Rechazar')
                    ->color('danger')
                    ->icon('heroicon-m-x-circle')
                    ->authorize(fn (): bool => (bool) (auth()->user()?->activo && auth()->user()?->can('aprobaciones.rechazar')))
                    ->visible(fn (?Solicitud $record): bool => $record?->estado === 'Pendiente')
                    ->alpineClickHandler(fn (?Solicitud $record) => "\$wire.replaceMountedTableAction('rechazar', '{$record?->getKey()}')"),
                Tables\Actions\Action::make('cancelar_slideover')
                    ->label('Cancelar solicitud')
                    ->color('danger')
                    ->icon('heroicon-m-no-symbol')
                    ->authorize(fn (): bool => (bool) (auth()->user()?->activo && (auth()->user()?->esAdmin() || auth()->user()?->can('aprobaciones.rechazar'))))
                    ->visible(fn (?Solicitud $record): bool => in_array($record?->estado, ['Pendiente', 'Autorizado'], true))
                    ->alpineClickHandler(fn (?Solicitud $record) => "\$wire.replaceMountedTableAction('cancelar', '{$record?->getKey()}')"),
                ...static::getAccionesPdfSolicitud(true),
                Tables\Actions\Action::make('completar_slideover')
                    ->label('Completar / Entregar')
                    ->color('success')
                    ->icon('heroicon-m-check-badge')
                    ->authorize(fn (): bool => (bool) (auth()->user()?->activo && auth()->user()?->can('solicitudes.completar')))
                    ->visible(fn (?Solicitud $record): bool => $record?->estado === 'Autorizado')
                    ->alpineClickHandler(fn (?Solicitud $record) => "\$wire.replaceMountedTableAction('completar', '{$record?->getKey()}')"),
                Tables\Actions\Action::make('autorizar_slideover')
                    ->label('Autorizar')
                    ->color('primary')
                    ->icon('heroicon-m-check-circle')
                    ->authorize(fn (): bool => (bool) (auth()->user()?->activo && auth()->user()?->can('solicitudes.autorizar')))
                    ->visible(fn (?Solicitud $record): bool => $record?->estado === 'Pendiente')
                    ->alpineClickHandler(fn (?Solicitud $record) => "\$wire.replaceMountedTableAction('autorizar', '{$record?->getKey()}')"),
            ]
            : [
                Tables\Actions\Action::make('cancelar_propia_slideover')
                    ->label('Cancelar solicitud')
                    ->color('danger')
                    ->icon('heroicon-m-no-symbol')
                    ->visible(fn (?Solicitud $record): bool => $record !== null
                        && $record->estado === 'Pendiente'
                        && (int) $record->id_usuario === (int) auth()->id())
                    ->alpineClickHandler(fn (?Solicitud $record) => "\$wire.replaceMountedTableAction('cancelar_solicitud', '{$record?->getKey()}')"),
                ...static::getAccionesPdfSolicitud(true),
            ];

        return Tables\Actions\ViewAction::make()
            ->iconButton()
            ->tooltip('Ver detalle')
            ->extraAttributes(['title' => 'Ver detalle'])
            ->slideOver()
            ->modalHeading(fn (?Solicitud $record) => $record?->id_solicitud ? 'FOLIO-' . str_pad($record->id_solicitud, 5, '0', STR_PAD_LEFT) : 'Detalle de solicitud')
            ->modalDescription(fn (?Solicitud $record) => new HtmlString(
                'Solicitud de <b>' . e(match ($record?->tipo_movimiento) {
                    'Asignacion Permanente' => 'Asignación Permanente',
                    'Asignacion Temporal' => 'Asignación Temporal',
                    'Renta Externa' => 'Renta Externa',
                    default => $record?->tipo_movimiento ?? 'Solicitud',
                }) . '</b> · ' . e($record?->fecha_solicitud?->format('d/m/Y') ?? '—')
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
            ->visible(fn (Solicitud $record): bool => $record->estado === 'Pendiente' && (bool) auth()->user()?->can('update', $record))
            ->modalHeading(fn (?Solicitud $record) => 'Editar Solicitud ' . ($record?->id_solicitud ? 'FOLIO-' . str_pad($record->id_solicitud, 5, '0', STR_PAD_LEFT) : ''))
            ->using(function (Solicitud $record, array $data, Tables\Actions\EditAction $action): Solicitud {
                try {
                    return static::actualizarConDetalle($record, $data);
                } catch (ValidationException $e) {
                    $msg = collect($e->errors())->flatten()->first() ?: 'No se pudo actualizar la solicitud.';
                    Notification::make()
                        ->danger()
                        ->title('Error al actualizar la solicitud')
                        ->body($msg)
                        ->send();
                    $action->halt();

                    return $record;
                }
            })
            ->successNotificationTitle('Solicitud actualizada exitosamente');
    }

    public static function autorizarAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('autorizar')
            ->label('Autorizar')
            ->iconButton()
            ->color('primary')
            ->icon('heroicon-m-check-circle')
            ->tooltip('Autorizar solicitud')
            ->extraAttributes(['title' => 'Autorizar solicitud'])
            ->authorize(fn (): bool => (bool) (auth()->user()?->activo && auth()->user()?->can('solicitudes.autorizar')))
            ->visible(fn (Solicitud $record): bool => $record->estado === 'Pendiente')
            ->requiresConfirmation()
            ->modalHeading(fn (Solicitud $record) => 'Autorizar FOLIO-' . str_pad($record->id_solicitud, 5, '0', STR_PAD_LEFT))
            ->modalDescription('¿Deseas autorizar esta solicitud de material?')
            ->modalSubmitActionLabel('Sí, autorizar')
            ->action(function (Solicitud $record) {
                try {
                    static::autorizar($record);
                    Notification::make()->title('Solicitud autorizada correctamente')->success()->send();
                } catch (ValidationException $e) {
                    $msg = collect($e->errors())->flatten()->first() ?: 'No se pudo autorizar la solicitud.';
                    Notification::make()->title('No se pudo autorizar')->body($msg)->danger()->send();
                }
            });
    }

    public static function rechazarAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('rechazar')
            ->label('Rechazar')
            ->iconButton()
            ->color('danger')
            ->icon('heroicon-m-x-circle')
            ->tooltip('Rechazar solicitud')
            ->extraAttributes(['title' => 'Rechazar solicitud'])
            ->authorize(fn (): bool => (bool) (auth()->user()?->activo && auth()->user()?->can('aprobaciones.rechazar')))
            ->visible(fn (Solicitud $record): bool => $record->estado === 'Pendiente')
            ->form([
                Textarea::make('motivo_rechazo')
                    ->label('Motivo de rechazo')
                    ->required()
                    ->maxLength(500)
                    ->placeholder('Explica por qué se rechaza esta solicitud...'),
            ])
            ->modalHeading(fn (Solicitud $record) => 'Rechazar FOLIO-' . str_pad($record->id_solicitud, 5, '0', STR_PAD_LEFT))
            ->modalDescription(function (Solicitud $record): HtmlString {
                $folio = 'FOLIO-' . str_pad((string) $record->id_solicitud, 5, '0', STR_PAD_LEFT);
                $material = e($record->detalles()->with('material')->first()?->material?->nombre ?? '—');
                $solicitante = e($record->usuario?->name ?? '—');
                $rol = e($record->usuario?->etiquetaRol() ?? 'Servicio Social');

                return new HtmlString(
                    "<strong>Solicitud:</strong> {$folio}<br>"
                    . "<strong>Material:</strong> {$material}<br>"
                    . "<strong>Solicitó:</strong> {$solicitante} ({$rol})<br><br>"
                    . 'Indica el motivo del rechazo:'
                );
            })
            ->modalSubmitActionLabel('Confirmar rechazo')
            ->action(function (Solicitud $record, array $data) {
                try {
                    static::rechazar($record, auth()->id(), (string) ($data['motivo_rechazo'] ?? ''));
                    Notification::make()->title('Solicitud rechazada')->danger()->send();
                } catch (ValidationException $e) {
                    $msg = collect($e->errors())->flatten()->first() ?: 'No se pudo rechazar la solicitud.';
                    Notification::make()->title('No se pudo rechazar')->body($msg)->danger()->send();
                }
            });
    }

    public static function completarAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('completar')
            ->label('Completar / Entregar')
            ->iconButton()
            ->icon('heroicon-m-check-badge')
            ->color('success')
            ->tooltip('Entregar solicitud')
            ->extraAttributes(['title' => 'Entregar solicitud'])
            ->authorize(fn (): bool => (bool) (auth()->user()?->activo && auth()->user()?->can('solicitudes.completar')))
            ->visible(fn (Solicitud $record): bool => $record->estado === 'Autorizado')
            ->requiresConfirmation()
            ->modalHeading(fn (Solicitud $record) => 'Completar FOLIO-' . str_pad($record->id_solicitud, 5, '0', STR_PAD_LEFT))
            ->modalDescription('Confirma que el material fue entregado o devuelto según el tipo de solicitud.')
            ->modalSubmitActionLabel('Sí, completar')
            ->action(function (Solicitud $record) {
                try {
                    static::completar($record);
                    Notification::make()->title('Solicitud completada')->success()->send();
                } catch (ValidationException $e) {
                    $msg = collect($e->errors())->flatten()->first() ?: 'No se pudo completar la solicitud.';
                    Notification::make()->title('No se pudo completar')->body($msg)->danger()->send();
                }
            });
    }

    public static function cancelarAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('cancelar')
            ->label('Cancelar solicitud')
            ->iconButton()
            ->icon('heroicon-m-no-symbol')
            ->color('danger')
            ->tooltip('Cancelar solicitud')
            ->extraAttributes(['title' => 'Cancelar solicitud'])
            ->authorize(fn (): bool => (bool) (auth()->user()?->activo && (auth()->user()?->esAdmin() || auth()->user()?->can('aprobaciones.rechazar'))))
            ->visible(fn (Solicitud $record): bool => in_array($record->estado, ['Pendiente', 'Autorizado'], true))
            ->requiresConfirmation()
            ->modalHeading(fn (Solicitud $record) => 'Cancelar FOLIO-' . str_pad($record->id_solicitud, 5, '0', STR_PAD_LEFT))
            ->modalDescription('¿Confirmas que deseas cancelar esta solicitud?')
            ->modalSubmitActionLabel('Sí, cancelar')
            ->action(function (Solicitud $record) {
                try {
                    static::cancelar($record);
                    Notification::make()->title('Solicitud cancelada')->warning()->send();
                } catch (ValidationException $e) {
                    $msg = collect($e->errors())->flatten()->first() ?: 'No se pudo cancelar la solicitud.';
                    Notification::make()->title('No se pudo cancelar')->body($msg)->danger()->send();
                }
            });
    }

    /**
     * Permite a Servicio Social cancelar su propia solicitud mientras esté en estado Pendiente (G-11).
     */
    public static function cancelarPropiaAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('cancelar_solicitud')
            ->label('Cancelar')
            ->iconButton()
            ->color('danger')
            ->icon('heroicon-m-x-circle')
            ->tooltip('Cancelar mi solicitud')
            ->extraAttributes(['title' => 'Cancelar solicitud'])
            ->visible(fn (Solicitud $record): bool => $record->estado === 'Pendiente'
                && (int) $record->id_usuario === (int) auth()->id())
            ->form([
                Textarea::make('motivo_cancelacion')
                    ->label('Motivo de cancelación')
                    ->required()
                    ->maxLength(500)
                    ->placeholder('Explica por qué deseas cancelar tu solicitud...'),
            ])
            ->modalHeading(fn (Solicitud $record) => 'Cancelar FOLIO-' . str_pad($record->id_solicitud, 5, '0', STR_PAD_LEFT))
            ->modalDescription(fn (Solicitud $record) => '¿Seguro que deseas cancelar la solicitud FOLIO-' . str_pad($record->id_solicitud, 5, '0', STR_PAD_LEFT) . '?')
            ->modalSubmitActionLabel('Confirmar cancelación')
            ->action(function (Solicitud $record, array $data): void {
                static::cancelarPropia($record, (string) ($data['motivo_cancelacion'] ?? ''));
                Notification::make()->title('Solicitud cancelada')->success()->send();
            });
    }

    /**
     * Cancela una solicitud propia en estado Pendiente con verificación estricta en servidor (G-11).
     */
    public static function cancelarPropia(Solicitud $record, string $motivoCancelacion): Solicitud
    {
        $user = auth()->user();
        if (! $user || ! $user->activo || (int) $record->id_usuario !== (int) $user->id) {
            abort(403, 'Solo puedes cancelar tus propias solicitudes.');
        }

        return DB::transaction(function () use ($record, $user, $motivoCancelacion): Solicitud {
            $solicitud = Solicitud::whereKey($record->id_solicitud)
                ->lockForUpdate()
                ->firstOrFail();

            if ($solicitud->estado !== 'Pendiente') {
                throw ValidationException::withMessages([
                    'estado' => ["Solo puedes cancelar una solicitud en estado Pendiente (actual: {$solicitud->estado})."],
                ]);
            }

            $motivoLimpio = trim($motivoCancelacion);
            $obsActual = trim((string) ($solicitud->observaciones ?? ''));
            $linea = "CANCELADO por {$user->name}: {$motivoLimpio}";

            $solicitud->update([
                'estado' => 'Cancelado',
                'observaciones' => $obsActual !== '' ? "{$obsActual}\n{$linea}" : $linea,
            ]);

            return $solicitud->fresh();
        });
    }

    public static function puedeDescargarActaEntrega(?Solicitud $record): bool
    {
        if (! $record || ! in_array($record->estado, ['Autorizado', 'Completado'], true)) {
            return false;
        }

        return in_array($record->tipo_movimiento, [
            'Asignacion Permanente',
            'Asignacion Temporal',
            'Renta Externa',
            'Salida',
            'Traslado',
            'Préstamo',
            'Adaptación',
            'Asignación',
        ], true);
    }

    /**
     * Construye las acciones de descarga de Acta de Entrega (Formato 1) para fila o slide-over.
     *
     * @return array<int, Tables\Actions\Action>
     */
    public static function getAccionesPdfSolicitud(bool $enSlideOver = false): array
    {
        $sufijo = $enSlideOver ? 'Detalle' : '';

        $acta = Tables\Actions\Action::make('actaEntrega' . $sufijo)
            ->label('Acta de Entrega')
            ->color('gray')
            ->icon('heroicon-m-document-text')
            ->tooltip('Descargar Acta de Entrega (PDF)')
            ->visible(fn (?Solicitud $record): bool => static::puedeDescargarActaEntrega($record))
            ->action(fn (Solicitud $record) => SigemPdfGenerator::descargarActaEntrega($record));

        if ($enSlideOver) {
            $acta->extraAttributes(['class' => 'sigem-pdf-btn']);
        } else {
            $acta->iconButton()->extraAttributes([
                'class' => 'sigem-pdf-row-btn',
                'title' => 'Descargar Acta de Entrega (PDF)',
            ]);
        }

        return [$acta];
    }
}
