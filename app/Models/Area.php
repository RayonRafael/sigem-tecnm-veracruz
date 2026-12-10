<?php

namespace App\Models;

use App\Support\SigemReportExporter;
use App\Support\UbicacionHelper;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Area extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    protected $table = 'area';

    protected $primaryKey = 'id_area';

    protected $fillable = ['nombre', 'id_departamento'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['nombre', 'id_departamento'])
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

    protected static function booted(): void
    {
        static::updated(function (Area $area): void {
            if (! $area->wasChanged('id_departamento')) {
                return;
            }

            $deptoAnteriorId = $area->getOriginal('id_departamento');
            $deptoAnteriorNombre = $deptoAnteriorId
                ? (Departamento::withTrashed()->find($deptoAnteriorId)?->nombre ?? "Depto #{$deptoAnteriorId}")
                : 'Sin departamento';
            $deptoNuevoNombre = Departamento::withTrashed()->find($area->id_departamento)?->nombre
                ?? "Depto #{$area->id_departamento}";

            DB::transaction(function () use ($area, $deptoAnteriorNombre, $deptoNuevoNombre): void {
                $equipos = Inventario::where('area_id', $area->id_area)->get();
                $userId = auth()->id()
                    ?? User::where('email', 'admin@tecnm.edu.mx')->value('id')
                    ?? User::first()?->id;

                foreach ($equipos as $equipo) {
                    $equipo->skipHistorialObserver = true;
                    $equipo->update(['departamento_id' => $area->id_departamento]);

                    if ($userId) {
                        HistorialEstado::create([
                            'id_inventario' => $equipo->id_inventario,
                            'id_usuario' => $userId,
                            'estado_anterior' => $equipo->estado ?? 'Disponible',
                            'estado_nuevo' => $equipo->estado ?? 'Disponible',
                            'motivo_cambio' => "Cambio de departamento del área \"{$area->nombre}\": {$deptoAnteriorNombre} → {$deptoNuevoNombre}",
                            'ubicacion_fisica' => $equipo->ubicacion_fisica,
                            'fecha_cambio' => now(),
                        ]);
                    }
                }
            });

            UbicacionHelper::clearMemoryCache();
            SigemReportExporter::clearCache();
        });
    }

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
