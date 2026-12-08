<?php

namespace App\Models;

use App\Enums\EstadoInventario;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class HistorialEstado extends Model
{
    use HasFactory;

    protected $table = 'historial_estados';

    protected $primaryKey = 'id_historial';

    public $timestamps = false; // Desactiva created_at/updated_at

    protected $fillable = [
        'id_inventario',
        'id_usuario',
        'estado_anterior',
        'estado_nuevo',
        'motivo_cambio',
        'ubicacion_fisica',
        'fecha_cambio',
    ];

    protected $casts = [
        'fecha_cambio' => 'datetime',
    ];

    public function setEstadoAnteriorAttribute(?string $value): void
    {
        $this->attributes['estado_anterior'] = EstadoInventario::normalize($value);
    }

    public function setEstadoNuevoAttribute(?string $value): void
    {
        $this->attributes['estado_nuevo'] = EstadoInventario::normalize($value);
    }

    public function inventario()
    {
        return $this->belongsTo(Inventario::class, 'id_inventario', 'id_inventario')->withTrashed();
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'id_usuario', 'id');
    }
}
