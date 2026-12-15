<?php

namespace App\Filament\Resources\SolicitudResource\Schemas;

use App\Models\Solicitud;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\Tabs;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Infolists\Infolist;
use Filament\Support\Enums\FontWeight;

class SolicitudInfolistSchema
{
    public static function getInfolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Tabs::make('Detalle')
                    ->extraAttributes(['style' => 'display: flex; flex-direction: column;'])
                    ->tabs([
                        Tabs\Tab::make('informacion')
                            ->label('🔖 Información')
                            ->schema([
                                Section::make('ℹ️ Información de la solicitud')
                                    ->schema([
                                        TextEntry::make('id_solicitud')
                                            ->label('Folio')
                                            ->formatStateUsing(fn ($state) => $state ? 'FOLIO-' . str_pad($state, 5, '0', STR_PAD_LEFT) : '—')
                                            ->fontFamily('mono')
                                            ->weight(FontWeight::Bold),
                                        TextEntry::make('tipo_movimiento')
                                            ->label('Tipo')
                                            ->badge()
                                            ->formatStateUsing(fn (?string $state): string => match ($state) {
                                                'Asignacion Permanente', 'Salida' => 'Asignación Permanente',
                                                'Asignacion Temporal', 'Entrada' => 'Préstamo temporal',
                                                'Renta Externa', 'Traslado' => 'Renta Externa',
                                                default => $state ?? '—',
                                            })
                                            ->color('info'),
                                        TextEntry::make('estado')
                                            ->label('Estado')
                                            ->badge()
                                            ->formatStateUsing(fn (?string $state): string => $state ? '● ' . $state : '—')
                                            ->color(fn (?string $state): string => match ($state) {
                                                'Pendiente' => 'warning',
                                                'Autorizado' => 'success',
                                                'Completado', 'Entregado' => 'info',
                                                'Rechazado' => 'danger',
                                                default => 'gray',
                                            }),
                                        TextEntry::make('fecha_solicitud')
                                            ->label('Fecha')
                                            ->date('d/m/Y'),
                                        TextEntry::make('fecha_devolucion_estimada')
                                            ->label('Fecha estimada de devolución')
                                            ->date('d/m/Y')
                                            ->visible(fn (?Solicitud $record): bool => filled($record?->fecha_devolucion_estimada)),
                                        TextEntry::make('material_solicitado')
                                            ->label('Material solicitado')
                                            ->icon('heroicon-m-cube')
                                            ->getStateUsing(function (?Solicitud $record): string {
                                                if (! $record) {
                                                    return '—';
                                                }
                                                $items = $record->detalles()
                                                    ->with('material')
                                                    ->get()
                                                    ->map(function ($detalle): ?string {
                                                        $nombre = $detalle->material?->nombre;
                                                        if (! $nombre) {
                                                            return null;
                                                        }
                                                        $cant = max(1, (int) ($detalle->cantidad ?? 1));

                                                        return "{$nombre} (× {$cant})";
                                                    })
                                                    ->filter()
                                                    ->values();

                                                return $items->isNotEmpty() ? $items->implode(', ') : '—';
                                            }),
                                        TextEntry::make('cantidad_total')
                                            ->label('Cantidad')
                                            ->icon('heroicon-m-hashtag')
                                            ->getStateUsing(function (?Solicitud $record): string {
                                                if (! $record) {
                                                    return '—';
                                                }
                                                $total = (int) $record->detalles()->sum('cantidad');

                                                return $total > 0 ? (string) $total : '—';
                                            }),
                                    ])
                                    ->columns(2),

                                Section::make('👥 Participantes')
                                    ->schema([
                                        TextEntry::make('usuario.name')
                                            ->label('Solicitante')
                                            ->getStateUsing(function (?Solicitud $record): string {
                                                if (! $record?->usuario) {
                                                    return '—';
                                                }

                                                return "{$record->usuario->name} ({$record->usuario->etiquetaRol()})";
                                            }),
                                        TextEntry::make('receptor.nombre_completo')
                                            ->label('Receptor')
                                            ->default('—'),
                                        TextEntry::make('autorizadoPor.name')
                                            ->label(fn (?Solicitud $record): string => $record?->estado === 'Rechazado' ? 'Rechazado por' : 'Autorizado por')
                                            ->default('— Sin autorizar —'),
                                    ])
                                    ->columns(3),

                                Section::make('❌ Motivo de rechazo')
                                    ->visible(fn (?Solicitud $record): bool => $record?->estado === 'Rechazado')
                                    ->schema([
                                        TextEntry::make('motivo_rechazo_display')
                                            ->label('Motivo de rechazo')
                                            ->getStateUsing(fn (?Solicitud $record): string => $record?->obtenerMotivoRechazo() ?? 'No especificado')
                                            ->color('danger')
                                            ->columnSpanFull(),
                                    ]),

                                Section::make('')
                                    ->schema([
                                        TextEntry::make('observaciones')
                                            ->label('Detalle (observaciones)')
                                            ->default('Sin observaciones registradas.')
                                            ->columnSpanFull(),
                                    ]),
                            ]),

                        Tabs\Tab::make('historial')
                            ->label('🕘 Historial')
                            ->schema([
                                ViewEntry::make('historial')
                                    ->label('')
                                    ->view('filament.infolists.components.solicitud-historial')
                                    ->columnSpanFull(),
                            ]),
                    ])
                    ->columnSpanFull(),
            ]);
    }
}
