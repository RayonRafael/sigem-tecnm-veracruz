<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Receptor extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected $table = 'receptor';

    protected $primaryKey = 'id_receptor';

    protected $fillable = ['nombre', 'apellido_paterno', 'apellido_materno', 'tipo', 'id_tipo_receptor', 'num_control', 'cargo', 'email', 'telefono', 'id_area'];

    protected static function booted(): void
    {
        static::saving(function (self $receptor): void {
            if ($receptor->isDirty('id_tipo_receptor')) {
                if (filled($receptor->id_tipo_receptor)) {
                    $tipoRec = TipoReceptor::withTrashed()->find($receptor->id_tipo_receptor);
                    $receptor->tipo = $tipoRec?->nombre;
                } else {
                    $receptor->tipo = null;
                }

                return;
            }

            if (filled($receptor->tipo) && (blank($receptor->id_tipo_receptor) || $receptor->isDirty('tipo'))) {
                $nombreLimpio = trim((string) $receptor->tipo);
                $tipoRec = TipoReceptor::withTrashed()
                    ->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombreLimpio, 'UTF-8')])
                    ->first();

                if (! $tipoRec) {
                    $tipoRec = TipoReceptor::create(['nombre' => $nombreLimpio, 'activo' => true]);
                }

                $receptor->id_tipo_receptor = $tipoRec->id_tipo_receptor;
                $receptor->tipo = $tipoRec->nombre;
            } elseif ($receptor->isDirty('tipo') && blank($receptor->tipo)) {
                $receptor->id_tipo_receptor = null;
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['nombre', 'apellido_paterno', 'apellido_materno', 'tipo', 'id_tipo_receptor', 'num_control', 'cargo', 'email', 'telefono', 'id_area'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(function (string $eventName) {
                return match ($eventName) {
                    'created' => 'creado',
                    'updated' => 'actualizado',
                    'deleted' => 'eliminado',
                    default => $eventName,
                };
            });
    }

    public function getNombreCompletoAttribute(): string
    {
        return trim(implode(' ', array_filter([
            $this->nombre,
            $this->apellido_paterno,
            $this->apellido_materno,
        ])));
    }

    public function area()
    {
        return $this->belongsTo(Area::class, 'id_area', 'id_area')->withTrashed();
    }

    public function tipoReceptor()
    {
        return $this->belongsTo(TipoReceptor::class, 'id_tipo_receptor', 'id_tipo_receptor')->withTrashed();
    }

    public function solicitudes()
    {
        return $this->hasMany(Solicitud::class, 'id_receptor', 'id_receptor');
    }
}
