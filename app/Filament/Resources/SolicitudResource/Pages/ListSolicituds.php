<?php

namespace App\Filament\Resources\SolicitudResource\Pages;

use App\Enums\TipoSolicitud;
use App\Filament\Concerns\ConDashboardBreadcrumb;
use App\Filament\Concerns\ConSlideOver;
use App\Filament\Resources\SolicitudResource;
use App\Models\DetalleSolicitud;
use App\Models\Solicitud;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ListSolicituds extends ListRecords
{
    use ConDashboardBreadcrumb;
    use ConSlideOver;

    protected static string $resource = SolicitudResource::class;

    public function getTitle(): string
    {
        return '📋 Solicitud de Material/Equipo';
    }

    public function getSubheading(): ?string
    {
        return 'Peticiones de salida de material. Clic en el ojo 👁 o en la fila para desplegar el detalle en el panel lateral.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('＋ Nueva solicitud')
                ->modalHeading('📋 Crear solicitud')
                ->modalDescription('Registra una nueva solicitud de material/equipo')
                ->successNotificationTitle('Solicitud enviada exitosamente')
                ->using(function (array $data): Model {
                    $productoId = isset($data['id_producto']) ? (int) $data['id_producto'] : null;
                    $cantidad = max(1, (int) ($data['cantidad'] ?? 1));
                    $inventarioId = isset($data['id_inventario']) && filled($data['id_inventario'])
                        ? (int) $data['id_inventario']
                        : null;

                    unset($data['id_producto'], $data['cantidad'], $data['id_inventario']);

                    $tipoRaw = $data['tipo_movimiento'] ?? $data['tipo_solicitud'] ?? TipoSolicitud::AsignacionPermanente->value;
                    $data['tipo_movimiento'] = TipoSolicitud::normalize((string) $tipoRaw);
                    unset($data['tipo_solicitud']);

                    $data['id_usuario'] = auth()->id();
                    $data['estado'] = 'Pendiente';

                    return DB::transaction(function () use ($data, $productoId, $cantidad, $inventarioId): Solicitud {
                        $solicitud = Solicitud::create($data);

                        if ($productoId) {
                            DetalleSolicitud::create([
                                'id_solicitud' => $solicitud->id_solicitud,
                                'id_producto' => $productoId,
                                'id_inventario' => $inventarioId,
                                'cantidad' => $cantidad,
                            ]);
                        }

                        return $solicitud;
                    });
                }),
        ];
    }

    protected function mutateSlideOverFillData(array $data, $record): array
    {
        $data['tipo_movimiento'] = TipoSolicitud::normalize($data['tipo_movimiento'] ?? null);

        $detalle = $record->detalles()->first();
        if ($detalle) {
            $data['id_producto'] = $detalle->id_producto;
            $data['cantidad'] = max(1, (int) ($detalle->cantidad ?? 1));
        } else {
            $data['cantidad'] = 1;
        }

        return $data;
    }

    protected function mutateSlideOverSaveData(array $data, $record): array
    {
        unset($data['estado'], $data['id_usuario']);

        if (isset($data['tipo_movimiento']) || isset($data['tipo_solicitud'])) {
            $data['tipo_movimiento'] = TipoSolicitud::normalize((string) ($data['tipo_movimiento'] ?? $data['tipo_solicitud']));
            unset($data['tipo_solicitud']);
        }

        $productoId = isset($data['id_producto']) ? (int) $data['id_producto'] : null;
        $cantidad = max(1, (int) ($data['cantidad'] ?? 1));

        if ($productoId !== null) {
            DB::transaction(function () use ($record, $productoId, $cantidad): void {
                $detalle = $record->detalles()->first();
                if ($detalle) {
                    $detalle->update([
                        'id_producto' => $productoId,
                        'cantidad' => $cantidad,
                    ]);
                } else {
                    DetalleSolicitud::create([
                        'id_solicitud' => $record->id_solicitud,
                        'id_producto' => $productoId,
                        'cantidad' => $cantidad,
                    ]);
                }
            });
        }

        unset($data['id_producto'], $data['cantidad'], $data['id_inventario']);

        return $data;
    }
}
