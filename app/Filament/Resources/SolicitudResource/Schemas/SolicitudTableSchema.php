<?php

namespace App\Filament\Resources\SolicitudResource\Schemas;

use App\Filament\Resources\SolicitudResource\Actions\SolicitudAcciones;
use App\Filament\Schemas\CatalogoBaseTableSchema;
use App\Support\SigemPagination;
use Filament\Support\Enums\FontWeight;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SolicitudTableSchema
{
    public static function getTable(Table $table, bool $esAdmin = true): Table
    {
        $columns = [
            CatalogoBaseTableSchema::columnaNumeracion(),

            Tables\Columns\TextColumn::make('id_solicitud')
                ->label('Folio')
                ->formatStateUsing(fn ($state) => 'FOLIO-' . str_pad($state, 5, '0', STR_PAD_LEFT))
                ->fontFamily('mono')
                ->weight(FontWeight::Bold)
                ->wrap(false)
                ->extraAttributes(['class' => 'sigem-td-folio sigem-cell-id sigem-cell-folio', 'style' => 'white-space: nowrap;'])
                ->extraHeaderAttributes(['style' => 'min-width: 125px; white-space: nowrap;'])
                ->extraCellAttributes(['class' => 'sigem-cell-id sigem-cell-folio', 'style' => 'min-width: 125px; white-space: nowrap; overflow: visible;'])
                ->searchable(query: function (Builder $query, string $search): Builder {
                    $num = preg_replace('/[^0-9]/', '', $search);

                    return $query->where(function (Builder $q) use ($search, $num) {
                        $q->where('id_solicitud', 'like', "%{$search}%");
                        if ($num !== '') {
                            $q->orWhere('id_solicitud', $num);
                        }
                    });
                }, isIndividual: true)
                ->sortable(),
        ];

        if ($esAdmin) {
            $columns[] = Tables\Columns\TextColumn::make('usuario.name')
                ->label('Solicitante')
                ->wrap()
                ->tooltip(fn ($state): ?string => $state)
                ->extraAttributes(['class' => 'sigem-cell-primary sigem-cell-wrap', 'style' => 'white-space: normal; word-break: break-word;'])
                ->extraHeaderAttributes(['style' => 'min-width: 180px;'])
                ->extraCellAttributes(['class' => 'sigem-cell-primary sigem-cell-wrap sigem-cell-wrap-2-td', 'style' => 'min-width: 180px; max-width: 280px; white-space: normal; word-break: break-word; overflow: visible;'])
                ->searchable(isIndividual: true)
                ->sortable();
        }

        $columns[] = Tables\Columns\TextColumn::make('tipo_movimiento')
            ->label('Tipo')
            ->html()
            ->formatStateUsing(function (?string $state): string {
                $label = match ($state) {
                    'Asignacion Permanente', 'Salida' => 'Asignación Permanente',
                    'Asignacion Temporal', 'Entrada' => 'Préstamo temporal',
                    'Entrega' => 'Entrega',
                    'Baja' => 'Baja',
                    'Renta Externa', 'Traslado' => 'Renta Externa',
                    default => $state ?? '—',
                };
                $cls = match ($label) {
                    'Préstamo temporal' => 'sigem-badge-pill--blue sigem-badge-tipo--entrada',
                    'Asignación Permanente' => 'sigem-badge-pill--orange sigem-badge-tipo--salida',
                    'Entrega' => 'sigem-badge-pill--green sigem-badge-tipo--entrega',
                    'Baja' => 'sigem-badge-pill--red sigem-badge-tipo--baja',
                    'Renta Externa' => 'sigem-badge-pill--purple sigem-badge-tipo--traslado',
                    default => 'sigem-badge-pill--gray sigem-badge-sol--cancelado',
                };

                return '<span class="sigem-badge sigem-badge-pill ' . $cls . '">' . e($label) . '</span>';
            })
            ->searchable(query: function (Builder $query, string $search): Builder {
                $mapped = match (trim($search)) {
                    'Salida', 'Asignación Permanente' => 'Asignacion Permanente',
                    'Entrada', 'Temporal', 'Préstamo temporal', 'Asignación Temporal' => 'Asignacion Temporal',
                    'Traslado', 'Renta Externa' => 'Renta Externa',
                    default => $search,
                };

                return $query->where('tipo_movimiento', $mapped);
            }, isIndividual: true)
            ->sortable();

        $columns[] = Tables\Columns\TextColumn::make('estado')
            ->label('Estado')
            ->html()
            ->formatStateUsing(function (?string $state): string {
                $label = $state ?? 'Pendiente';
                $cls = match ($label) {
                    'Pendiente' => 'sigem-badge-pill--yellow sigem-badge-sol--pendiente',
                    'Autorizado', 'Entregado', 'Completado' => 'sigem-badge-pill--green sigem-badge-sol--autorizado',
                    'Rechazado' => 'sigem-badge-pill--red sigem-badge-sol--rechazado',
                    'Cancelado' => 'sigem-badge-pill--gray sigem-badge-sol--cancelado',
                    default => 'sigem-badge-pill--gray sigem-badge-sol--cancelado',
                };

                return '<span class="sigem-badge sigem-badge-pill ' . $cls . '">' . e($label) . '</span>';
            })
            ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('estado', $search), isIndividual: true)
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
            ->searchPlaceholder($esAdmin ? 'Buscar por folio, solicitante o detalle...' : 'Buscar por folio o detalle...')
            ->defaultPaginationPageOption(fn () => SigemPagination::getPageOption())
            ->paginationPageOptions(fn () => SigemPagination::getPageOptions());

        return $table
            ->filters([])
            ->modifyQueryUsing(function (Builder $query, $livewire): Builder {
                $desde = $livewire->tableColumnSearches['fecha_desde'] ?? null;
                $hasta = $livewire->tableColumnSearches['fecha_hasta'] ?? null;
                if (filled($desde)) {
                    $query->where('fecha_solicitud', '>=', $desde);
                }
                if (filled($hasta)) {
                    $query->where('fecha_solicitud', '<=', $hasta);
                }

                return $query;
            })
            ->emptyStateHeading('No hay solicitudes')
            ->emptyStateDescription('Las solicitudes aparecerán cuando se registren')
            ->emptyStateIcon('heroicon-o-clipboard-document-list')
            ->recordUrl(null)
            ->recordAction('view')
            ->actions(SolicitudAcciones::getTableActions($esAdmin))
            ->bulkActions(SolicitudAcciones::getBulkActions($esAdmin));
    }
}
