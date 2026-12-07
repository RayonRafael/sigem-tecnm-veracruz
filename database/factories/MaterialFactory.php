<?php

namespace Database\Factories;

use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Material>
 */
class MaterialFactory extends Factory
{
    protected $model = Material::class;

    public function definition(): array
    {
        $unidad = UnidadMedida::firstOrCreate(['nombre' => 'Pieza']);
        $marca = MarcaMaterial::firstOrCreate(['nombre' => 'Dell']);
        $tipo = TipoMaterial::firstOrCreate(['nombre' => 'Computadora']);

        return [
            'nombre' => 'Equipo ' . $this->faker->unique()->bothify('MOD-####'),
            'descripcion' => $this->faker->sentence(),
            'modelo' => strtoupper($this->faker->bothify('M-###')),
            'id_unidad' => $unidad->id_unidad,
            'id_marca' => $marca->id_marca,
            'id_tipodematerial' => $tipo->id_tipodematerial,
            'requiere_control_individual' => true,
            'stock_minimo' => 1,
        ];
    }
}
