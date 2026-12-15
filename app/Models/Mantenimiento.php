<?php

namespace App\Models;

use App\Enums\EstadoMantenimiento;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id_mantenimiento
 * @property int|null $id_inventario
 * @property int|null $id_usuario_solicita
 * @property string|null $nombre_tecnico
 * @property string|null $num_control_tecnico
 * @property string|null $tipo_servicio
 * @property string|null $tipo_mantenimiento
 * @property string|null $descripcion_falla
 * @property string|null $descripcion_trabajo
 * @property \Illuminate\Support\Carbon|null $fecha_solicitud
 * @property \Illuminate\Support\Carbon|null $fecha_inicio
 * @property \Illuminate\Support\Carbon|null $fecha_fin
 * @property string|null $estado
 * @property string|null $observaciones
 */
class Mantenimiento extends Model
{
    use HasFactory, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['estado', 'tipo_servicio', 'tipo_mantenimiento', 'descripcion_falla', 'descripcion_trabajo', 'fecha_inicio', 'fecha_fin', 'observaciones'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(function (string $eventName) {
                $acciones = [
                    'created' => 'creado',
                    'updated' => 'actualizado',
                    'deleted' => 'eliminado',
                ];

                return $acciones[$eventName] ?? $eventName;
            });
    }

    protected $table = 'mantenimiento';

    protected $primaryKey = 'id_mantenimiento';

    protected $fillable = [
        'id_inventario', 'id_usuario_solicita', 'nombre_tecnico', 'num_control_tecnico',
        'tipo_servicio', 'tipo_mantenimiento', 'descripcion_falla', 'descripcion_trabajo',
        'fecha_solicitud', 'fecha_inicio', 'fecha_fin', 'estado', 'observaciones',
    ];

    protected $casts = [
        'fecha_solicitud' => 'date',
        'fecha_inicio' => 'date',
        'fecha_fin' => 'date',
    ];

    public function setEstadoAttribute(?string $value): void
    {
        $this->attributes['estado'] = EstadoMantenimiento::normalize($value);
    }

    public function inventario()
    {
        return $this->belongsTo(Inventario::class, 'id_inventario', 'id_inventario')->withTrashed();
    }

    /**
     * Usuario que solicita el mantenimiento.
     */
    public function usuarioSolicita()
    {
        return $this->belongsTo(User::class, 'id_usuario_solicita');
    }

    /**
     * Extrae el motivo de rechazo/cancelación registrado en observaciones (G-06).
     */
    public function obtenerMotivoRechazo(): ?string
    {
        $obs = (string) ($this->observaciones ?? '');
        if ($obs === '') {
            return null;
        }

        if (preg_match('/(?:RECHAZADO|CANCELADO)\s+por\s+[^:\n]+:\s*(.+)$/mi', $obs, $m)) {
            return trim($m[1]);
        }

        return null;
    }
}
