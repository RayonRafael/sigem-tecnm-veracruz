<?php

namespace App\Filament\Resources\SolicitudResource\Pages;

use App\Enums\TipoSolicitud;
use App\Filament\Concerns\ConDashboardBreadcrumb;
use App\Filament\Resources\SolicitudResource;
use App\Models\DetalleSolicitud;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\DB;

class EditSolicitud extends EditRecord
{
    public static ?string $title = 'Editar';

    use ConDashboardBreadcrumb;

    protected static string $resource = SolicitudResource::class;

    protected function getHeaderActions(): array
    {
        return [
            \App\Services\SafeDeleteService::configurarDeleteAction(Actions\DeleteAction::make()),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['tipo_movimiento'] = TipoSolicitud::normalize($data['tipo_movimiento'] ?? null);

        $detalle = $this->record->detalles()->first();
        if ($detalle) {
            $data['id_producto'] = $detalle->id_producto;
            $data['cantidad'] = max(1, (int) ($detalle->cantidad ?? 1));
        } else {
            $data['cantidad'] = 1;
        }

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        unset($data['estado'], $data['id_usuario']);

        if (isset($data['tipo_movimiento']) || isset($data['tipo_solicitud'])) {
            $data['tipo_movimiento'] = TipoSolicitud::normalize((string) ($data['tipo_movimiento'] ?? $data['tipo_solicitud']));
            unset($data['tipo_solicitud']);
        }

        return $data;
    }

    protected function handleRecordUpdate(\Illuminate\Database\Eloquent\Model $record, array $data): \Illuminate\Database\Eloquent\Model
    {
        /** @var \App\Models\Solicitud $record */
        return DB::transaction(fn () => \App\Filament\Resources\SolicitudResource\Actions\SolicitudAcciones::actualizarConDetalle($record, $data));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Registro actualizado exitosamente';
    }

    protected function getDeletedNotificationTitle(): ?string
    {
        return 'Registro eliminado exitosamente';
    }
}
