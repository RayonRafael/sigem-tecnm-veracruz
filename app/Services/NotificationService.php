<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\SigemNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class NotificationService
{
    private static ?bool $tablaExiste = null;

    /**
     * Notifica a todos los Administradores activos (vía databaseNotifications de Filament).
     *
     * @param  array<string, mixed>  $data
     */
    public static function notifyAdmins(string $type, array $data): void
    {
        if (! self::tablaDisponible()) {
            return;
        }

        try {
            $admins = User::query()
                ->where('activo', true)
                ->where(function ($q): void {
                    $q->where('tipo_usuario', 'Administrador')
                        ->orWhereHas('roles', fn ($r) => $r->whereIn('name', ['Administrador', 'Admin', 'Super Admin']));
                })
                ->get();

            $actor = auth()->user();
            $omitirActor = $actor && $actor->esAdmin();

            foreach ($admins as $admin) {
                if ($omitirActor && (int) $admin->id === (int) $actor->id) {
                    continue;
                }

                $admin->notify(new SigemNotification($type, $data));
            }
        } catch (\Throwable $e) {
            Log::warning("NotificationService::notifyAdmins({$type}) falló: " . $e->getMessage());
        }
    }

    /**
     * Notifica a un usuario específico activo (por ejemplo, Servicio Social al resolver un trámite).
     *
     * @param  array<string, mixed>  $data
     */
    public static function notifyUser(?int $userId, string $type, array $data): void
    {
        if (! $userId || ! self::tablaDisponible()) {
            return;
        }

        try {
            $user = User::where('id', $userId)
                ->where('activo', true)
                ->first();

            if (! $user) {
                return;
            }

            $user->notify(new SigemNotification($type, $data));
        } catch (\Throwable $e) {
            Log::warning("NotificationService::notifyUser({$userId}, {$type}) falló: " . $e->getMessage());
        }
    }

    public static function resetTableCache(): void
    {
        self::$tablaExiste = null;
    }

    private static function tablaDisponible(): bool
    {
        if (self::$tablaExiste === null) {
            try {
                self::$tablaExiste = Schema::hasTable('notifications');
            } catch (\Throwable) {
                return false;
            }
        }

        return self::$tablaExiste;
    }
}
