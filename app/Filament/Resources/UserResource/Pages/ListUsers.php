<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Concerns\ConDashboardBreadcrumb;
use App\Filament\Concerns\ConSlideOver;
use App\Filament\Resources\UserResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListUsers extends ListRecords
{
    use ConDashboardBreadcrumb;
    use ConSlideOver;

    protected static string $resource = UserResource::class;

    public function getTitle(): string
    {
        return '👥 Usuarios';
    }

    public function getSubheading(): ?string
    {
        return 'Gestiona los usuarios del sistema y sus permisos de acceso.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Nuevo usuario')
                ->icon('heroicon-m-plus')
                ->color('primary')
                ->extraAttributes(['class' => 'sigem-btn sigem-btn--primary sigem-btn--md'])
                ->modalHeading('👥 Crear usuario')
                ->modalDescription('Registra un nuevo usuario en el sistema'),
        ];
    }

    protected function mutateSlideOverData(array $data): array
    {
        $data['tipo_usuario'] = isset($data['roles'])
            ? UserResource::mapRoleToTipoUsuario($data['roles'])
            : 'Pendiente';

        return $data;
    }
}
