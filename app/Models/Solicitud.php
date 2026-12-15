<?php

namespace App\Models;

use App\Enums\EstadoSolicitud;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id_solicitud
 * @property \Illuminate\Support\Carbon|null $fecha_solicitud
 * @property string|null $observaciones
 * @property \Illuminate\Support\Carbon|null $fecha_autorizacion
 * @property int|null $autorizado_por
 * @property string|null $estado
 * @property \Illuminate\Support\Carbon|null $fecha_devolucion_estimada
 * @property \Illuminate\Support\Carbon|null $fecha_devolucion_real
 * @property int|null $id_usuario
 * @property int|null $id_receptor
 * @property string|null $tipo_movimiento
 */
class Solicitud extends Model
{
    use HasFactory, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['estado', 'fecha_autorizacion', 'autorizado_por', 'fecha_devolucion_real', 'observaciones', 'tipo_movimiento'])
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

    protected $table = 'solicitud';

    protected $primaryKey = 'id_solicitud';

    protected $fillable = [
        'fecha_solicitud', 'observaciones', 'fecha_autorizacion', 'autorizado_por',
        'estado', 'fecha_devolucion_estimada', 'fecha_devolucion_real',
        'id_usuario', 'id_receptor', 'tipo_movimiento',
    ];

    protected $casts = [
        'fecha_solicitud' => 'date',
        'fecha_autorizacion' => 'date',
        'fecha_devolucion_estimada' => 'date',
        'fecha_devolucion_real' => 'date',
    ];

    public function setEstadoAttribute(?string $value): void
    {
        $this->attributes['estado'] = EstadoSolicitud::normalize($value);
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'id_usuario', 'id');
    }

    public function receptor()
    {
        return $this->belongsTo(Receptor::class, 'id_receptor', 'id_receptor')->withTrashed();
    }

    public function autorizadoPor()
    {
        return $this->belongsTo(User::class, 'autorizado_por', 'id');
    }

    public function detalles()
    {
        return $this->hasMany(DetalleSolicitud::class, 'id_solicitud', 'id_solicitud');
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
