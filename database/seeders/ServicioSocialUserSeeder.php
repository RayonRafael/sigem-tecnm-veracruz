<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ServicioSocialUserSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            return; // No tocar usuarios en producción
        }

        $defaultPassword = app()->environment('local', 'testing') ? 'servicio123' : Str::random(24);
        $envPassword = env('SEED_SERVICIO_PASSWORD');
        $password = filled($envPassword) ? $envPassword : $defaultPassword;

        // Solo crear si NO existe — nunca sobrescribir
        $servicio = User::firstOrCreate(
            ['email' => 'servicio@tecnm.edu.mx'],
            [
                'name' => 'Alumno Servicio Social',
                'password' => Hash::make($password),
                'tipo_usuario' => 'Servicio',
                'num_control' => '20240001',
                'carrera' => 'Ingeniería en Sistemas Computacionales',
                'activo' => true,
            ]
        );

        $servicio->assignRole('Servicio Social');
    }
}
