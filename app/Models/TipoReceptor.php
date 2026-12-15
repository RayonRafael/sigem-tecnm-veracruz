<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class TipoReceptor extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected $table = 'tipo_receptor';

    protected $primaryKey = 'id_tipo_receptor';

    protected $fillable = ['nombre', 'activo'];

    protected $casts = [
        'activo' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::updated(function (self $tipo): void {
            if ($tipo->wasChanged('nombre')) {
                Receptor::withTrashed()
                    ->where('id_tipo_receptor', $tipo->id_tipo_receptor)
                    ->update(['tipo' => $tipo->nombre]);
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['nombre', 'activo'])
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

    public function receptores()
    {
        return $this->hasMany(Receptor::class, 'id_tipo_receptor', 'id_tipo_receptor');
    }
}
