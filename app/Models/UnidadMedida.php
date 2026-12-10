<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class UnidadMedida extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected $table = 'unidad_medida';

    protected $primaryKey = 'id_unidad';

    protected $fillable = ['nombre', 'abreviatura'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['nombre', 'abreviatura'])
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

    public function materiales()
    {
        return $this->hasMany(Material::class, 'id_unidad', 'id_unidad');
    }
}
