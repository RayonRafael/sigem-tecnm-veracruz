<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class TipoMaterial extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected $table = 'tipo_material';

    protected $primaryKey = 'id_tipodematerial';

    protected $fillable = ['nombre', 'familia'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['nombre', 'familia'])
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
        return $this->hasMany(Material::class, 'id_tipodematerial', 'id_tipodematerial');
    }

    public function scopePorFamilia($query, string $familia)
    {
        return $query->where('familia', $familia);
    }
}
