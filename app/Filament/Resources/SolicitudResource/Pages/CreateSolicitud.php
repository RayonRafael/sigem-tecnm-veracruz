<?php

namespace App\Filament\Resources\SolicitudResource\Pages;

use App\Enums\TipoSolicitud;
use App\Filament\Concerns\ConDashboardBreadcrumb;
use App\Filament\Resources\SolicitudResource;
use App\Models\DetalleSolicitud;
use App\Models\Solicitud;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateSolicitud extends CreateRecord
{
    use ConDashboardBreadcrumb;

    protected static string $resource = SolicitudResource::class;

    protected static bool $canCreateAnother = false;

    protected ?int $productoIdParaDetalle = null;

    protected int $cantidadParaDetalle = 1;

    public function getTitle(): string
    {
        return '＋ Nueva Solicitud';
    }

    public function getSubheading(): ?string
    {
        return 'Completa la información y envíala. El administrador la revisará y verás el cambio de estado aquí.';
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()
            ->label('Enviar solicitud →')
            ->requiresConfirmation()
            ->modalHeading('Confirmar envío de solicitud')
            ->modalDescription('Tu registro se enviará al administrador para su revisión.')
            ->modalSubmitActionLabel('Sí, enviar solicitud');
    }

    protected function getSubmitFormAction(): Action
    {
        return $this->getCreateFormAction();
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()
            ->label('Cancelar')
            ->url(static::getResource()::getUrl('index'));
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $tipoRaw = $data['tipo_movimiento'] ?? $data['tipo_solicitud'] ?? TipoSolicitud::AsignacionPermanente->value;
        $data['tipo_movimiento'] = TipoSolicitud::normalize((string) $tipoRaw);
        unset($data['tipo_solicitud']);

        $data['id_usuario'] = auth()->id();
        $data['estado'] = 'Pendiente';

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(fn (): Solicitud => \App\Filament\Resources\SolicitudResource\Actions\SolicitudAcciones::crearConDetalle($data));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Solicitud enviada exitosamente';
    }
}
