<?php

namespace App\Filament\ServicioSocial\Pages;

use App\Filament\Concerns\ConDashboardComun;
use App\Models\HistorialEstado;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Support\Facades\Schema;

class Dashboard extends BaseDashboard
{
    use ConDashboardComun;

    protected static ?string $navigationIcon = 'heroicon-o-home';
    protected static ?string $navigationLabel = 'Panel principal';
    protected static ?string $navigationGroup = 'Panel principal';
    protected static ?int $navigationSort = 0;
    protected static ?string $title = 'SIGEM - Servicio Social';
    protected static string $view = 'filament.servicio-social.pages.dashboard';

    public function mount(): void
    {
        $user = auth()->user();
        if (! $user || ! $user->esServicioSocial()) {
            return;
        }

        $resueltos = 0;
        try {
            if (Schema::hasTable('notifications')) {
                $resueltos = $user->unreadNotifications()->count();
            }
        } catch (\Throwable) {
            $resueltos = 0;
        }

        if ($resueltos === 0) {
            $resueltos = HistorialEstado::where('id_usuario', $user->id)
                ->where('fecha_cambio', '>', now()->subDay())
                ->where(function ($q): void {
                    $q->where('motivo_cambio', 'like', '%aprobad%')
                        ->orWhere('motivo_cambio', 'like', '%rechazad%');
                })
                ->count();
        }

        if ($resueltos > 0) {
            Notification::make()
                ->info()
                ->title("Tienes {$resueltos} trámite(s) resuelto(s)")
                ->body('Revisa la campana de notificaciones o el estado de tus equipos en la tabla.')
                ->send();
        }
    }

    protected function esDashboardServicioSocial(): bool { return true; }

    public function solicitarCambioAreaAction(): Action { return $this->construirCambioAreaAction(false); }

    public function solicitarCambioArea($id): void { $this->mountAction('solicitarCambioArea', ['id' => $id, 'record' => $id]); }

    public function solicitarBajaAction(): Action { return $this->construirBajaAction(false); }

    public function solicitarBaja($id): void { $this->mountAction('solicitarBaja', ['id' => $id, 'record' => $id]); }

    public function getViewData(): array
    {
        return array_merge(
            $this->obtenerEstadisticasServicioSocial(),
            $this->obtenerDatosTablaYEstadoComun()
        );
    }
}
