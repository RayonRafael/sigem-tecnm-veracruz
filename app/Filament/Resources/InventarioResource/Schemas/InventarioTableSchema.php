<?php

namespace App\Filament\Resources\InventarioResource\Schemas;

use App\Enums\EstadoInventario;
use App\Filament\Resources\InventarioResource;
use App\Filament\Resources\InventarioResource\Actions\EditarEquipoAction;
use App\Filament\Resources\InventarioResource\Actions\VerDetalleAction;
use App\Filament\Schemas\CatalogoBaseTableSchema;
use App\Models\Inventario;
use App\Support\SigemBajaFormatHelper;
use App\Support\SigemPagination;
use App\Support\SigemPdfGenerator;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class InventarioTableSchema
{
    public static function getColumns(): array
    {
        return [
            CatalogoBaseTableSchema::columnaNumeracion(),

            Tables\Columns\TextColumn::make('departamento.nombre')
                ->label('Departamento')
                ->extraHeaderAttributes(['style' => 'min-width: 180px;'])
                ->extraCellAttributes(['class' => 'sigem-cell-wrap-2-td', 'style' => 'min-width: 180px; max-width: 260px;'])
                ->html()
                ->tooltip(fn (Inventario $record): ?string => $record->departamento?->nombre ?? $record->area?->departamento?->nombre)
                ->getStateUsing(function (Inventario $record): string {
                    $depto = $record->departamento?->nombre
                        ?? $record->area?->departamento?->nombre
                        ?? ($record->ubicacion_fisica ? explode(' > ', $record->ubicacion_fisica)[0] ?? null : null)
                        ?? '—';

                    return '<div class="sigem-cell-wrap-2" title="' . e($depto) . '">' . e($depto) . '</div>';
                })
                ->searchable(query: function (Builder $query, string $search): Builder {
                    return $query->where(function (Builder $q) use ($search) {
                        $q->whereHas('departamento', fn ($sub) => $sub->where('nombre', 'like', "%{$search}%"))
                            ->orWhereHas('area.departamento', fn ($sub) => $sub->where('nombre', 'like', "%{$search}%"))
                            ->orWhere('ubicacion_fisica', 'like', "%{$search}%");
                    });
                }, isIndividual: true)
                ->sortable(query: function (Builder $query, string $direction): Builder {
                    return $query->leftJoin('departamento', 'inventario.departamento_id', '=', 'departamento.id_departamento')
                        ->orderBy('departamento.nombre', $direction)
                        ->select('inventario.*');
                })
                ->placeholder('—'),

            Tables\Columns\TextColumn::make('equipo')
                ->label('Equipo')
                ->html()
                ->extraHeaderAttributes(['style' => 'min-width: 250px;'])
                ->extraCellAttributes(['style' => 'min-width: 250px; max-width: 320px;'])
                ->getStateUsing(function (Inventario $record): string {
                    $nombre = $record->material?->nombre ?? $record->subtipo ?? 'Equipo';
                    $cod = ! empty($record->codigo) ? $record->codigo : null;
                    if ($cod) {
                        $sub = str_starts_with($cod, 'ID: ') ? $cod : 'ID: ' . $cod;
                    } else {
                        $sub = 'ID: #' . ($record->id_inventario ?? $record->id);
                    }
                    $titleMain = e($nombre);
                    $titleSub = e($cod ?? ('#' . ($record->id_inventario ?? $record->id)));

                    return '<div class="td-main sigem-cell-primary sigem-cell-truncate" title="' . $titleMain . '" style="line-height:1.25;">' . $titleMain . '</div>'
                        . '<div class="td-sub sigem-cell-id sigem-cell-truncate" title="' . $titleSub . '" style="margin-top:1px;">' . e($sub) . '</div>';
                })
                ->searchable(query: function (Builder $query, string $search): Builder {
                    return $query->where(function (Builder $q) use ($search) {
                        $q->whereHas('material', fn ($sub) => $sub->where('nombre', 'like', "%{$search}%"))
                            ->orWhere('inventario.subtipo', 'like', "%{$search}%")
                            ->orWhere('inventario.codigo', 'like', "%{$search}%")
                            ->orWhere('inventario.num_serie', 'like', "%{$search}%")
                            ->orWhere('inventario.modelo', 'like', "%{$search}%");
                    });
                }, isIndividual: true)
                ->sortable(query: function (Builder $query, string $direction): Builder {
                    return $query->leftJoin('material', 'inventario.id_producto', '=', 'material.id_producto')
                        ->orderBy('material.nombre', $direction)
                        ->select('inventario.*');
                }),

            Tables\Columns\TextColumn::make('categoria')
                ->label('Categoría')
                ->badge()
                ->color('gray')
                ->extraHeaderAttributes(['style' => 'min-width: 120px;'])
                ->extraCellAttributes(['style' => 'min-width: 120px;'])
                ->getStateUsing(fn (Inventario $record): string => $record->material?->tipo?->nombre ?? $record->subtipo ?? 'General')
                ->searchable(query: function (Builder $query, string $search): Builder {
                    return $query->where(function (Builder $q) use ($search) {
                        $q->whereHas('material.tipo', fn ($sub) => $sub->where('nombre', 'like', trim($search) . '%'))
                            ->orWhere('subtipo', 'like', "%{$search}%");
                    });
                }, isIndividual: true)
                ->sortable(query: function (Builder $query, string $direction): Builder {
                    return $query->leftJoin('material', 'inventario.id_producto', '=', 'material.id_producto')
                        ->leftJoin('tipo_material', 'material.id_tipodematerial', '=', 'tipo_material.id_tipodematerial')
                        ->orderBy('tipo_material.nombre', $direction)
                        ->select('inventario.*');
                }),

            Tables\Columns\TextColumn::make('estado')
                ->label('Estado')
                ->html()
                ->extraHeaderAttributes(['style' => 'min-width: 130px;'])
                ->extraCellAttributes(['style' => 'min-width: 130px;'])
                ->getStateUsing(function (Inventario $record): string {
                    $estado = EstadoInventario::normalize($record->estado ?? EstadoInventario::Disponible->value) ?? EstadoInventario::Disponible->value;
                    $badgeCls = EstadoInventario::badgeClassFor($estado);
                    $html = '<span class="sigem-badge sigem-badge-pill ' . $badgeCls . '">'
                        . '<span class="sigem-dot" style="margin-right:0;"></span>'
                        . e($estado)
                        . '</span>';

                    if ($record->estado_registro === 'Pendiente' || ! $record->aprobado) {
                        $html .= '<span class="sigem-badge sigem-badge-pill sigem-badge-pill--yellow" style="margin-top:3px;display:inline-flex;">Pendiente de aprobación</span>';
                    }

                    return $html;
                })
                ->searchable(query: function (Builder $query, string $search): Builder {
                    return $query->where('estado', 'like', "%{$search}%");
                }, isIndividual: true)
                ->sortable(),

            Tables\Columns\TextColumn::make('area.nombre')
                ->label('Área')
                ->extraHeaderAttributes(['style' => 'min-width: 180px;'])
                ->extraCellAttributes(['class' => 'sigem-cell-truncate', 'style' => 'min-width: 180px; max-width: 220px;'])
                ->tooltip(function (Inventario $record): ?string {
                    if ($record->area?->nombre) {
                        return $record->area->nombre;
                    }
                    if (! empty($record->ubicacion_fisica)) {
                        $parts = explode(' > ', $record->ubicacion_fisica);

                        return $parts[1] ?? $parts[0] ?? null;
                    }

                    return null;
                })
                ->getStateUsing(function (Inventario $record): ?string {
                    if ($record->area?->nombre) {
                        return $record->area->nombre;
                    }
                    if (! empty($record->ubicacion_fisica)) {
                        $parts = explode(' > ', $record->ubicacion_fisica);

                        return $parts[1] ?? $parts[0] ?? null;
                    }

                    return '—';
                })
                ->searchable(query: function (Builder $query, string $search): Builder {
                    return $query->where(function (Builder $q) use ($search) {
                        $q->whereHas('area', fn ($sub) => $sub->where('nombre', 'like', "%{$search}%"))
                            ->orWhere('ubicacion_fisica', 'like', "%{$search}%");
                    });
                }, isIndividual: true)
                ->sortable(query: function (Builder $query, string $direction): Builder {
                    return $query->leftJoin('area', 'inventario.area_id', '=', 'area.id_area')
                        ->orderBy('area.nombre', $direction)
                        ->select('inventario.*');
                })
                ->placeholder('—'),

            Tables\Columns\TextColumn::make('aula')
                ->label('Aula')
                ->extraHeaderAttributes(['style' => 'min-width: 80px;'])
                ->extraCellAttributes(['style' => 'min-width: 80px;'])
                ->getStateUsing(function (Inventario $record): string {
                    return $record->aula
                        ?? $record->salon?->nombre
                        ?? ($record->especificaciones['aula'] ?? null)
                        ?? (preg_match('/Aula\s+([A-Za-z0-9_-]+)/i', $record->ubicacion_fisica ?? '', $m) ? $m[1] : null)
                        ?? '—';
                })
                ->searchable(query: function (Builder $query, string $search): Builder {
                    return $query->where(function (Builder $q) use ($search) {
                        $q->where('inventario.aula', 'like', "%{$search}%")
                            ->orWhereHas('salon', fn ($sub) => $sub->where('nombre', 'like', "%{$search}%"))
                            ->orWhere('especificaciones->aula', 'like', "%{$search}%")
                            ->orWhere('ubicacion_fisica', 'like', "%{$search}%");
                    });
                }, isIndividual: true)
                ->sortable(query: function (Builder $query, string $direction): Builder {
                    $dir = strtolower($direction) === 'desc' ? 'DESC' : 'ASC';

                    return $query->leftJoin('salones', 'inventario.salon_id', '=', 'salones.id')
                        ->orderByRaw("COALESCE(NULLIF(inventario.aula, ''), salones.nombre) {$dir}")
                        ->select('inventario.*');
                })
                ->placeholder('—'),

            Tables\Columns\TextColumn::make('num_serie')
                ->label('No. de serie')
                ->extraHeaderAttributes(['style' => 'min-width: 150px;'])
                ->extraCellAttributes(['class' => 'sigem-cell-truncate', 'style' => 'min-width: 150px;'])
                ->tooltip(fn (?string $state): ?string => $state)
                ->searchable(isIndividual: true)
                ->sortable()
                ->placeholder('—'),

            Tables\Columns\TextColumn::make('ip_address')
                ->label('IP')
                ->extraHeaderAttributes(['style' => 'min-width: 120px;'])
                ->extraCellAttributes(['style' => 'min-width: 120px; white-space: nowrap;'])
                ->getStateUsing(fn (Inventario $record): string => $record->ip_address ?? ($record->especificaciones['ip_address'] ?? null) ?? '—')
                ->searchable(query: function (Builder $query, string $search): Builder {
                    return $query->where(function (Builder $q) use ($search) {
                        $q->where('ip_address', 'like', "%{$search}%")
                            ->orWhere('especificaciones->ip_address', 'like', "%{$search}%");
                    });
                }, isIndividual: true)
                ->sortable()
                ->placeholder('—'),

            Tables\Columns\TextColumn::make('mac_address')
                ->label('MAC')
                ->extraHeaderAttributes(['style' => 'min-width: 150px;'])
                ->extraCellAttributes(['style' => 'min-width: 150px; white-space: nowrap;'])
                ->getStateUsing(fn (Inventario $record): string => $record->mac_address ?? ($record->especificaciones['mac_address'] ?? null) ?? '—')
                ->searchable(query: function (Builder $query, string $search): Builder {
                    return $query->where(function (Builder $q) use ($search) {
                        $q->where('mac_address', 'like', "%{$search}%")
                            ->orWhere('especificaciones->mac_address', 'like', "%{$search}%");
                    });
                }, isIndividual: true)
                ->sortable()
                ->placeholder('—'),
        ];
    }

    public static function aplicarFiltros(Builder $query, $livewire): Builder
    {
        $desde = $livewire->tableColumnSearches['fecha_desde'] ?? null;
        $hasta = $livewire->tableColumnSearches['fecha_hasta'] ?? null;
        if (filled($desde)) {
            $desdeStr = (string) $desde;
            $desdeInicio = strlen($desdeStr) === 10 ? $desdeStr . ' 00:00:00' : $desdeStr;
            $query->where(function (Builder $q) use ($desdeStr, $desdeInicio) {
                $q->where('inventario.fecha_registro', '>=', $desdeStr)
                    ->orWhere(fn ($sub) => $sub->whereNull('inventario.fecha_registro')->where('inventario.created_at', '>=', $desdeInicio));
            });
        }
        if (filled($hasta)) {
            $hastaStr = (string) $hasta;
            $hastaFin = strlen($hastaStr) === 10 ? $hastaStr . ' 23:59:59' : $hastaStr;
            $query->where(function (Builder $q) use ($hastaStr, $hastaFin) {
                $q->where('inventario.fecha_registro', '<=', $hastaStr)
                    ->orWhere(fn ($sub) => $sub->whereNull('inventario.fecha_registro')->where('inventario.created_at', '<=', $hastaFin));
            });
        }
        $estadoResumen = $livewire->tableFilters['estado']['value'] ?? null;
        if (filled($estadoResumen)) {
            $query->where('inventario.estado', $estadoResumen);
        }

        return $query;
    }

    public static function getTable(Table $table): Table
    {
        return $table
            ->columns(static::getColumns())
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->searchPlaceholder('Buscar por equipo, código, IP, MAC, marca...')
            ->defaultPaginationPageOption(fn () => SigemPagination::getPageOption())
            ->paginationPageOptions(fn () => SigemPagination::getPageOptions())
            ->filters([
                Tables\Filters\TrashedFilter::make()
                    ->label('Registros eliminados')
                    ->visible(fn (): bool => InventarioResource::esAdmin()),
            ])
            ->modifyQueryUsing(fn (Builder $query, $livewire): Builder => static::aplicarFiltros($query, $livewire))
            ->emptyStateHeading('No hay equipos registrados')
            ->emptyStateDescription('Registra equipos usando el botón "+ Registrar equipo"')
            ->emptyStateIcon('heroicon-o-cube')
            ->recordUrl(null)
            ->recordAction(null)
            ->headerActions([
                Tables\Actions\Action::make('export')
                    ->label('↓ Exportar')
                    ->color('gray')
                    ->authorize(fn (): bool => (bool) (auth()->user()?->activo && auth()->user()?->can('reportes.inventario')))
                    ->action(fn ($livewire) => InventarioResource::exportarInventarioExcel($livewire)),
            ])
            ->actions([
                VerDetalleAction::make(),
                EditarEquipoAction::make(),
                VerDetalleAction::checklistCambioAreaAction(),
                Tables\Actions\RestoreAction::make()
                    ->iconButton()
                    ->tooltip('Restaurar equipo')
                    ->visible(fn (Inventario $record): bool => $record->trashed() && InventarioResource::esAdmin()),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('aprobarMasivo')
                        ->label('Aprobar seleccionados')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->visible(fn (): bool => (bool) (auth()->user()?->activo && auth()->user()?->can('aprobaciones.aprobar')))
                        ->authorize(fn (): bool => (bool) (auth()->user()?->activo && auth()->user()?->can('aprobaciones.aprobar')))
                        ->action(function (Collection $records) {
                            DB::transaction(function () use ($records) {
                                foreach ($records as $record) {
                                    if (! $record->aprobado) {
                                        $record->update(['aprobado' => true, 'estado_registro' => 'Aprobado', 'aprobado_por' => auth()->id(), 'fecha_aprobacion' => now()]);
                                    }
                                }
                            });
                            Notification::make()->title('Registros aprobados exitosamente')->success()->send();
                        })
                        ->requiresConfirmation(),
                    Tables\Actions\BulkAction::make('formatosBajaLote')
                        ->label('📄 Formatos de Baja (lote)')
                        ->icon('heroicon-o-document-text')
                        ->color('primary')
                        ->authorize(fn (): bool => (bool) auth()->user()?->esAdmin())
                        ->action(function (Collection $records) {
                            $bajas = SigemBajaFormatHelper::filtrarInventariosEnBaja($records);
                            if ($error = SigemBajaFormatHelper::mensajeErrorLote($bajas)) {
                                Notification::make()
                                    ->title($error)
                                    ->warning()
                                    ->send();

                                return null;
                            }

                            return SigemPdfGenerator::descargarFormatosBajaLote($bajas);
                        }),
                    Tables\Actions\RestoreBulkAction::make()
                        ->label('Restaurar seleccionados')
                        ->visible(fn (): bool => InventarioResource::esAdmin())
                        ->authorize(fn (): bool => InventarioResource::esAdmin()),
                    \App\Services\SafeDeleteService::configurarDeleteBulkAction(
                        Tables\Actions\DeleteBulkAction::make(),
                        true
                    ),
                ]),
            ]);
    }
}
