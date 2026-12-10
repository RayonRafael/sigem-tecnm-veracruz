<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class MarcaMaterial extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected $table = 'marca_material';

    protected $primaryKey = 'id_marca';

    protected $fillable = ['nombre'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['nombre'])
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

    // RELACIONES: Una marca tiene muchos materiales
    public function materiales()
    {
        return $this->hasMany(Material::class, 'id_marca', 'id_marca');
    }
}
