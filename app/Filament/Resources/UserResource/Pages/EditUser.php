<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Concerns\ConDashboardBreadcrumb;
use App\Filament\Resources\UserResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    public static ?string $title = 'Editar';

    use ConDashboardBreadcrumb;

    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            \App\Services\SafeDeleteService::configurarDeleteAction(
                Actions\DeleteAction::make()
                    ->hidden(fn ($record) => $record->esSuperAdmin() || (int) $record->id === (int) auth()->id())
            ),
        ];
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

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if ($this->record instanceof \App\Models\User) {
            UserResource::validarEdicionUsuario($this->record, $data);
        }

        if (isset($data['roles'])) {
            $data['tipo_usuario'] = UserResource::mapRoleToTipoUsuario($data['roles']);
        }

        return $data;
    }
}
