<?php

namespace App\Filament\Resources\MantenimientoResource\Schemas;

use App\Enums\EstadoMantenimiento;
use App\Filament\Resources\MantenimientoResource\Actions\MantenimientoAcciones;
use App\Filament\Schemas\CatalogoBaseTableSchema;
use App\Models\Mantenimiento;
use App\Support\SigemPagination;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MantenimientoTableSchema
{
    public static function getTable(Table $table, bool $esAdmin = true): Table
    {
        $columns = [
            CatalogoBaseTableSchema::columnaNumeracion(),

            Tables\Columns\TextColumn::make('id_mantenimiento')
                ->label('Folio')
                ->formatStateUsing(fn ($state) => '#' . str_pad($state, 4, '0', STR_PAD_LEFT))
                ->fontFamily('mono')
                ->weight(FontWeight::Bold)
                ->extraAttributes(['class' => 'sigem-td-folio sigem-cell-id'])
                ->extraHeaderAttributes(['style' => 'min-width: 72px;'])
                ->extraCellAttributes(['class' => 'sigem-cell-id', 'style' => 'min-width: 72px; white-space: nowrap;'])
                ->searchable(query: function (Builder $query, string $search): Builder {
                    $num = preg_replace('/[^0-9]/', '', $search);

                    return $query->where(function (Builder $q) use ($search, $num) {
                        $q->where('id_mantenimiento', 'like', "%{$search}%");
                        if ($num !== '') {
                            $q->orWhere('id_mantenimiento', $num);
                        }
                    });
                }, isIndividual: true)
                ->sortable(),

            Tables\Columns\TextColumn::make('inventario.num_serie')
                ->label('Equipo')
                ->html()
                ->wrap()
                ->extraHeaderAttributes(['style' => 'min-width: 220px;'])
                ->extraCellAttributes(['class' => 'sigem-cell-wrap-2-td', 'style' => 'min-width: 220px; max-width: 290px; white-space: normal; overflow: visible;'])
                ->getStateUsing(function (Mantenimiento $record): string {
                    $nombre = $record->inventario?->material?->nombre ?? $record->inventario?->subtipo ?? 'Equipo';
                    $codigo = $record->inventario?->codigo ?? $record->inventario?->num_serie ?? '—';

                    return '<div class="sigem-cell-primary sigem-cell-equipo" title="' . e($nombre) . '">' . e($nombre) . '</div>'
                        . '<div class="sigem-cell-id sigem-cell-equipo-id" title="' . e($codigo) . '">' . e($codigo) . '</div>';
                })
                ->tooltip(fn (Mantenimiento $record): ?string => trim(($record->inventario?->material?->nombre ?? $record->inventario?->subtipo ?? '') . ' · ' . ($record->inventario?->codigo ?? $record->inventario?->num_serie ?? '')))
                ->searchable(query: function (Builder $query, string $search): Builder {
                    return $query->whereHas('inventario', function (Builder $q) use ($search) {
                        $q->where('codigo', 'like', "%{$search}%")
                            ->orWhere('num_serie', 'like', "%{$search}%")
                            ->orWhereHas('material', fn ($m) => $m->where('nombre', 'like', "%{$search}%"));
                    });
                }, isIndividual: true),
        ];

        if ($esAdmin) {
            $columns[] = Tables\Columns\TextColumn::make('usuarioSolicita.name')
                ->label('Solicitó')
                ->placeholder('—')
                ->wrap()
                ->formatStateUsing(function ($state, Mantenimiento $record): string {
                    if (! $state) {
                        return '—';
                    }
                    $rol = $record->usuarioSolicita?->etiquetaRol() ?? ($record->tipo_servicio ?: 'Usuario');

                    return "{$state} ({$rol})";
                })
                ->extraHeaderAttributes(['style' => 'min-width: 150px;'])
                ->extraCellAttributes(['class' => 'sigem-cell-wrap sigem-cell-wrap-2-td', 'style' => 'min-width: 150px; max-width: 220px; white-space: normal; word-break: break-word;'])
                ->searchable(isIndividual: true)
                ->sortable();

            $columns[] = Tables\Columns\TextColumn::make('tipo_servicio')
                ->label('Tipo servicio')
                ->badge()
                ->placeholder('—')
                ->color(fn (?string $state): string => $state === 'Servicio Social' ? 'info' : 'gray')
                ->sortable();

            $columns[] = Tables\Columns\TextColumn::make('nombre_tecnico')
                ->label('Técnico')
                ->wrap()
                ->tooltip(fn ($state): ?string => $state)
                ->extraAttributes(['class' => 'sigem-cell-wrap', 'style' => 'white-space: normal; word-break: break-word;'])
                ->extraHeaderAttributes(['style' => 'min-width: 170px;'])
                ->extraCellAttributes(['class' => 'sigem-cell-wrap sigem-cell-wrap-2-td', 'style' => 'min-width: 170px; max-width: 260px; white-space: normal; word-break: break-word; overflow: visible;'])
                ->searchable(isIndividual: true)
                ->sortable();
        }

        $columns[] = Tables\Columns\TextColumn::make('tipo_mantenimiento')
            ->label('Tipo')
            ->html()
            ->formatStateUsing(function (?string $state): string {
                if (! $state) {
                    return '—';
                }
                $cls = match ($state) {
                    'Preventivo' => 'sigem-badge-pill--green',
                    'Correctivo' => 'sigem-badge-pill--red',
                    'Mejora' => 'sigem-badge-pill--blue',
                    default => 'sigem-badge-pill--gray',
                };

                return '<span class="sigem-badge sigem-badge-pill ' . $cls . '">' . e($state) . '</span>';
            })
            ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('tipo_mantenimiento', $search), isIndividual: true)
            ->sortable();

        $columns[] = Tables\Columns\TextColumn::make('estado')
            ->label('Estado')
            ->html()
            ->formatStateUsing(function (?string $state): string {
                $label = EstadoMantenimiento::labelFor($state);
                $cls = EstadoMantenimiento::badgeClassFor($state);

                return '<span class="sigem-badge sigem-badge-pill ' . $cls . '">' . e($label) . '</span>';
            })
            ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('estado', EstadoMantenimiento::normalize($search)), isIndividual: true)
            ->sortable();

        $columns[] = Tables\Columns\TextColumn::make('fecha_solicitud')
            ->label('Fecha')
            ->date('d/m/Y')
            ->extraHeaderAttributes(['style' => 'min-width: 100px;'])
            ->extraCellAttributes(['class' => 'sigem-cell-date', 'style' => 'min-width: 100px; white-space: nowrap;'])
            ->searchable(query: function (Builder $query, string $search): Builder {
                if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', trim($search), $m)) {
                    $search = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
                }

                return $query->where('fecha_solicitud', 'like', "%{$search}%");
            }, isIndividual: true)
            ->sortable();

        $table = $table
            ->columns($columns)
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->searchPlaceholder($esAdmin ? 'Buscar por folio, equipo, técnico o falla...' : 'Buscar por folio, equipo o falla...')
            ->defaultPaginationPageOption(fn () => SigemPagination::getPageOption())
            ->paginationPageOptions(fn () => SigemPagination::getPageOptions());

        return $table
            ->filters([])
            ->modifyQueryUsing(function (Builder $query, $livewire): Builder {
                $desde = $livewire->tableColumnSearches['fecha_desde'] ?? null;
                $hasta = $livewire->tableColumnSearches['fecha_hasta'] ?? null;
                if (filled($desde)) {
                    $query->whereDate('fecha_solicitud', '>=', $desde);
                }
                if (filled($hasta)) {
                    $query->whereDate('fecha_solicitud', '<=', $hasta);
                }
                $area = $livewire->tableColumnSearches['area'] ?? null;
                if (filled($area)) {
                    $query->whereHas('inventario', fn ($q) => $q->where('area_id', $area));
                }

                return $query;
            })
            ->emptyStateHeading('No hay reportes de mantenimiento')
            ->emptyStateDescription('Los reportes aparecerán cuando se soliciten')
            ->emptyStateIcon('heroicon-o-wrench-screwdriver')
            ->recordUrl(null)
            ->recordAction('view')
            ->actions(MantenimientoAcciones::getTableActions($esAdmin))
            ->bulkActions(MantenimientoAcciones::getBulkActions($esAdmin));
    }
}
