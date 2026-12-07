<?php

namespace Database\Factories;

use App\Models\Proveedor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Proveedor>
 */
class ProveedorFactory extends Factory
{
    protected $model = Proveedor::class;

    public function definition(): array
    {
        return [
            'nombre_empresa' => 'Proveedor ' . $this->faker->unique()->company(),
            'rfc' => strtoupper($this->faker->unique()->bothify('???######???')),
            'direccion' => $this->faker->address(),
            'contacto_nombre' => $this->faker->name(),
            'contacto_telefono' => $this->faker->numerify('229#######'),
            'contacto_email' => $this->faker->unique()->companyEmail(),
            'activo' => true,
        ];
    }
}
