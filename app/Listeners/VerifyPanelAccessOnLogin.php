<?php

namespace App\Listeners;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Attempting;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class VerifyPanelAccessOnLogin
{
    public function handle(Attempting $event): void
    {
        $panel = Filament::getCurrentPanel();
        if (! $panel) {
            return;
        }

        $user = User::where('email', $event->credentials['email'] ?? '')->first();

        if ($user && ! $user->canAccessPanel($panel)) {
            // Mitigación V-09 (Timing attack): ejecutar hash con bcrypt (~250ms)
            // para equiparar el tiempo de respuesta con una verificación de credenciales regular.
            Hash::check($event->credentials['password'] ?? '', $user->password);

            throw ValidationException::withMessages([
                'data.email' => __('filament-panels::pages/auth/login.messages.failed'),
            ]);
        }
    }
}
