<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Area extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'area';

    protected $primaryKey = 'id_area';

    protected $fillable = ['nombre', 'id_departamento'];

    // RELACIONES: Un área pertenece a un departamento
    public function departamento()
    {
        return $this->belongsTo(Departamento::class, 'id_departamento', 'id_departamento')->withTrashed();
    }

    // RELACIONES: Un área tiene muchos receptores
    public function receptores()
    {
        return $this->hasMany(Receptor::class, 'id_area', 'id_area');
    }

    // RELACIONES: Un área tiene muchos salones
    public function salones()
    {
        return $this->hasMany(Salon::class, 'area_id', 'id_area');
    }

    // RELACIONES: Un área tiene muchos equipos en inventario
    public function inventarios()
    {
        return $this->hasMany(Inventario::class, 'area_id', 'id_area');
    }
}
