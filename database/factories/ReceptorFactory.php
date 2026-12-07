<?php

namespace Database\Factories;

use App\Models\Area;
use App\Models\Receptor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Receptor>
 */
class ReceptorFactory extends Factory
{
    protected $model = Receptor::class;

    public function definition(): array
    {
        return [
            'nombre' => $this->faker->firstName(),
            'apellido_paterno' => $this->faker->lastName(),
            'apellido_materno' => $this->faker->lastName(),
            'tipo' => $this->faker->randomElement(['Docente', 'Administrativo', 'Auxiliar', 'Alumno', 'Externo']),
            'cargo' => 'Responsable de laboratorio',
            'email' => $this->faker->unique()->safeEmail(),
            'telefono' => $this->faker->numerify('229#######'),
            'id_area' => Area::factory(),
        ];
    }
}
