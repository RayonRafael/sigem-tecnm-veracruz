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
                ->label('Nueva solicitud')
                ->icon('heroicon-m-plus')
                ->color('primary')
                ->extraAttributes(['class' => 'sigem-btn sigem-btn--primary sigem-btn--md'])
                ->modalHeading('📋 Crear solicitud')
                ->modalDescription('Registra una nueva solicitud de material/equipo')
                ->successNotificationTitle('Solicitud enviada exitosamente')
                ->using(fn (array $data): Model => DB::transaction(fn (): Solicitud => \App\Filament\Resources\SolicitudResource\Actions\SolicitudAcciones::crearConDetalle($data))),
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
}
