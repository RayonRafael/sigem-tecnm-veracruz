<?php

namespace App\Notifications;

use Filament\Notifications\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Notification;

class SigemNotification extends Notification
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        private string $sigemType,
        private array $data
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Payload compatible nativamente con Filament v3 databaseNotifications (campana 🔔)
     * más metadatos estructurados de SIGEM.
     *
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $titulo = (string) ($this->data['titulo'] ?? 'Notificación SIGEM');
        $mensaje = (string) ($this->data['mensaje'] ?? '');
        $actionUrl = $this->data['action_url'] ?? null;

        [$icon, $color] = match (true) {
            str_contains($this->sigemType, 'rechazad') || str_contains($this->sigemType, 'cancelad') => ['heroicon-o-x-circle', 'danger'],
            str_contains($this->sigemType, 'aprobad') || str_contains($this->sigemType, 'autorizad') || str_contains($this->sigemType, 'completad') => ['heroicon-o-check-circle', 'success'],
            str_contains($this->sigemType, 'baja') => ['heroicon-o-exclamation-triangle', 'warning'],
            str_contains($this->sigemType, 'cambio') => ['heroicon-o-arrows-right-left', 'info'],
            str_contains($this->sigemType, 'mantenimiento') => ['heroicon-o-wrench-screwdriver', 'warning'],
            default => ['heroicon-o-bell', 'primary'],
        };

        $filamentNotif = FilamentNotification::make()
            ->title($titulo)
            ->body($mensaje)
            ->icon($icon)
            ->iconColor($color);

        if (is_string($actionUrl) && trim($actionUrl) !== '') {
            $filamentNotif->actions([
                Action::make('ver')
                    ->label('Ver')
                    ->url($actionUrl)
                    ->markAsRead(),
            ]);
        }

        return array_merge($filamentNotif->getDatabaseMessage(), [
            'sigem_type' => $this->sigemType,
            'type' => $this->sigemType,
            'message' => $mensaje,
            'action_url' => $actionUrl,
            'metadata' => $this->data,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->toDatabase($notifiable);
    }
}
