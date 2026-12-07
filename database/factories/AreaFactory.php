<?php

namespace Database\Factories;

use App\Models\Area;
use App\Models\Departamento;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Area>
 */
class AreaFactory extends Factory
{
    protected $model = Area::class;

    public function definition(): array
    {
        return [
            'nombre' => 'Área ' . $this->faker->unique()->words(2, true),
            'id_departamento' => Departamento::factory(),
        ];
    }
}
