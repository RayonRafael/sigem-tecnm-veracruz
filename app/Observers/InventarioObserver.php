<?php

namespace App\Observers;

use App\Enums\EstadoInventario;
use App\Models\HistorialEstado;
use App\Models\Inventario;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Salon;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\SafeDeleteService;
use Illuminate\Validation\ValidationException;

class InventarioObserver
{
    // NOTA: el stock de Material ya NO se incrementa/decrementa aquí.
    // Es un valor derivado (ver Material::stockActual()).

    public function deleting(Inventario $inventario): void
    {
        $motivo = SafeDeleteService::verificar($inventario);
        if ($motivo !== null) {
            throw ValidationException::withMessages(['eliminar' => [$motivo]]);
        }
    }

    public function creating(Inventario $inventario): void
    {
        // 1. Validar integridad de salon_id para el area_id indicado
        if ($inventario->salon_id) {
            $salonValido = Salon::where('id', $inventario->salon_id)
                ->where('area_id', $inventario->area_id)
                ->whereNull('deleted_at')
                ->exists();

            if (! $salonValido) {
                $inventario->salon_id = null;
            }
        }

        // 2. Auto-match Material: Si no se selecciona material explícitamente
        if (empty($inventario->id_producto)) {
            $this->autoMatchMaterial($inventario);
        }

        // 3. Auto-generar código: MARCA-MODELO-### (ej. HP-LJ4103-001)
        if (empty($inventario->codigo)) {
            $inventario->codigo = $inventario->generarCodigo();
        }

        // 4. Sincronizar campo físico aula y ubicación física inicial si no vienen asignados
        if (empty($inventario->aula)) {
            $aulaFallback = $inventario->especificaciones['aula']
                ?? ($inventario->salon_id ? Salon::find($inventario->salon_id)?->nombre : null);
            if (! empty($aulaFallback)) {
                $inventario->aula = substr(trim((string) $aulaFallback), 0, 50);
            }
        }

        if (empty($inventario->ubicacion_fisica)) {
            $ubicacion = $this->construirUbicacion(
                $inventario->departamento_id,
                $inventario->area_id,
                $inventario->aula ?: $inventario->salon_id,
                $inventario->estacion
            );
            if (! empty($ubicacion)) {
                $inventario->ubicacion_fisica = substr($ubicacion, 0, 150);
            }
        }
    }

    public function created(Inventario $inventario): void
    {
        $ubicacion = $this->construirUbicacion(
            $inventario->departamento_id,
            $inventario->area_id,
            $inventario->aula ?: $inventario->salon_id,
            $inventario->estacion
        );

        $usuarioId = auth()->id() ?? $inventario->id_usuario ?? User::where('email', 'admin@tecnm.edu.mx')->value('id') ?? User::first()?->id;

        if ($usuarioId) {
            HistorialEstado::create([
                'id_inventario' => $inventario->id_inventario,
                'id_usuario' => $usuarioId,
                'estado_anterior' => null,
                'estado_nuevo' => $inventario->estado ?? EstadoInventario::Disponible->value,
                'motivo_cambio' => 'Alta inicial en el inventario',
                'ubicacion_fisica' => $ubicacion ?: ($inventario->ubicacion_fisica ?: 'Sin ubicación asignada'),
                'fecha_cambio' => now(),
            ]);
        }
    }

    public function updating(Inventario $inventario): void
    {
        if ($inventario->isDirty('estado') && $inventario->estado === EstadoInventario::DadoDeBaja->value && empty($inventario->fecha_baja)) {
            $inventario->fecha_baja = now();
        }

        if ($inventario->isDirty('area_id') && $inventario->salon_id) {
            $salonValido = Salon::where('id', $inventario->salon_id)
                ->where('area_id', $inventario->area_id)
                ->whereNull('deleted_at')
                ->exists();

            if (! $salonValido) {
                $inventario->salon_id = null;
            }
        }

        if ($inventario->isDirty('salon_id') && ! $inventario->isDirty('aula')) {
            $inventario->aula = $inventario->salon_id
                ? Salon::find($inventario->salon_id)?->nombre
                : null;
        }

        if ($inventario->isDirty(['departamento_id', 'area_id', 'salon_id', 'aula', 'estacion'])) {
            $ubicacion = $this->construirUbicacion(
                $inventario->departamento_id,
                $inventario->area_id,
                $inventario->aula ?: $inventario->salon_id,
                $inventario->estacion
            );
            if (! empty($ubicacion)) {
                $inventario->ubicacion_fisica = substr($ubicacion, 0, 150);
            }
        }
    }

    public function updated(Inventario $inventario): void
    {
        if ($inventario->skipHistorialObserver) {
            return;
        }

        $cambioUbicacion = $inventario->wasChanged(['departamento_id', 'area_id', 'salon_id', 'aula', 'estacion']);

        if ($cambioUbicacion) {
            $ubicacionAnterior = $this->construirUbicacion(
                $inventario->getOriginal('departamento_id'),
                $inventario->getOriginal('area_id'),
                $inventario->getOriginal('aula') ?: $inventario->getOriginal('salon_id'),
                $inventario->getOriginal('estacion')
            );

            $ubicacionNueva = $this->construirUbicacion(
                $inventario->departamento_id,
                $inventario->area_id,
                $inventario->aula ?: $inventario->salon_id,
                $inventario->estacion
            );

            if ($ubicacionAnterior !== $ubicacionNueva) {
                $textoAnterior = $ubicacionAnterior ?: 'Sin ubicación previa';
                $textoNuevo = $ubicacionNueva ?: 'Sin ubicación asignada';
                $usuarioId = auth()->id() ?? $inventario->id_usuario ?? User::where('email', 'admin@tecnm.edu.mx')->value('id') ?? User::first()?->id;

                if ($usuarioId) {
                    HistorialEstado::create([
                        'id_inventario' => $inventario->id_inventario,
                        'id_usuario' => $usuarioId,
                        'estado_anterior' => $inventario->getOriginal('estado') ?? $inventario->estado ?? EstadoInventario::Disponible->value,
                        'estado_nuevo' => $inventario->estado ?? EstadoInventario::Disponible->value,
                        'motivo_cambio' => "Cambio de ubicación: {$textoAnterior} → {$textoNuevo}",
                        'ubicacion_fisica' => $ubicacionNueva ?: null,
                        'fecha_cambio' => now(),
                    ]);
                }
            }
        }
    }

    public function construirUbicacion(?int $departamentoId, ?int $areaId, int|string|null $salonId, ?string $estacion): string
    {
        return \App\Support\UbicacionHelper::construir($departamentoId, $areaId, $salonId, $estacion);
    }

    protected function autoMatchMaterial(Inventario $inventario): void
    {
        // Resolver TipoMaterial
        $tipoId = $inventario->id_tipodematerial
            ?? $inventario->tipo_material_id
            ?? null;
        $tipoNombre = $inventario->subtipo
            ?? ($inventario->especificaciones['componente'] ?? null)
            ?? $inventario->tipo_equipo
            ?? ($inventario->especificaciones['tipo_equipo'] ?? null)
            ?? null;

        $tipoMaterial = null;
        if ($tipoId) {
            $tipoMaterial = TipoMaterial::withTrashed()->find($tipoId);
        } elseif ($tipoNombre) {
            $tipoBusqueda = match (strtolower(trim($tipoNombre))) {
                'mouse', 'raton', 'ratón' => 'Muse',
                'pc' => 'CPU',
                default => $tipoNombre,
            };

            $tipoMaterial = TipoMaterial::withTrashed()->where('nombre', $tipoBusqueda)->first()
                ?? TipoMaterial::withTrashed()->where('nombre', 'LIKE', "%{$tipoBusqueda}%")->first()
                ?? TipoMaterial::withTrashed()->where('nombre', $tipoNombre)->first()
                ?? TipoMaterial::withTrashed()->where('nombre', 'LIKE', "%{$tipoNombre}%")->first();

            if (! $tipoMaterial) {
                $tipoMaterial = TipoMaterial::create(['nombre' => $tipoNombre]);
            }
        }

        if (! $tipoMaterial) {
            $tipoMaterial = TipoMaterial::withTrashed()->where('nombre', 'Equipo de Cómputo')->first()
                ?? TipoMaterial::create(['nombre' => 'Equipo de Cómputo']);
        }
        if ($tipoMaterial->trashed()) {
            $tipoMaterial->restore();
        }

        // Resolver Marca
        $marcaId = $inventario->id_marca
            ?? $inventario->marca_id
            ?? null;
        $marcaNombre = $inventario->marca
            ?? ($inventario->especificaciones['marca'] ?? null)
            ?? ($inventario->especificaciones['cpu_marca'] ?? null)
            ?? null;

        $marca = null;
        if ($marcaId) {
            $marca = MarcaMaterial::withTrashed()->find($marcaId);
        } elseif ($marcaNombre) {
            $marca = MarcaMaterial::withTrashed()->where('nombre', $marcaNombre)->first()
                ?? MarcaMaterial::withTrashed()->where('nombre', 'LIKE', "%{$marcaNombre}%")->first();

            if (! $marca) {
                $marca = MarcaMaterial::create(['nombre' => $marcaNombre]);
            }
        }

        if (! $marca) {
            $marca = MarcaMaterial::withTrashed()->where('nombre', 'Genérico')->first()
                ?? MarcaMaterial::create(['nombre' => 'Genérico']);
        }
        if ($marca->trashed()) {
            $marca->restore();
        }

        // Resolver Modelo
        $modelo = $inventario->modelo
            ?? ($inventario->especificaciones['modelo'] ?? null)
            ?? null;

        // Buscar material existente por tipo_material + marca + modelo
        $materialQuery = Material::withTrashed()
            ->where('id_tipodematerial', $tipoMaterial->id_tipodematerial)
            ->where('id_marca', $marca->id_marca);

        if (! empty($modelo)) {
            $materialQuery->where('modelo', $modelo);
        } else {
            $materialQuery->whereNull('modelo');
        }

        $material = $materialQuery->first();
        if ($material && $material->trashed()) {
            $material->restore();
        }

        // Si no existe → crear automáticamente
        if (! $material) {
            $unidad = UnidadMedida::withTrashed()
                ->where(fn ($q) => $q->where('nombre', 'like', 'Pieza%')->orWhere('nombre', 'like', 'Pza%'))
                ->first()
                ?? UnidadMedida::withTrashed()->first();

            if ($unidad && $unidad->trashed()) {
                $unidad->restore();
            } elseif (! $unidad) {
                $unidad = UnidadMedida::create(['nombre' => 'Pieza']);
            }

            $nombreCompuesto = trim($marca->nombre . ' ' . $tipoMaterial->nombre . ($modelo ? ' ' . $modelo : ''));

            $material = Material::create([
                'nombre' => substr($nombreCompuesto, 0, 150),
                'modelo' => $modelo ? substr($modelo, 0, 100) : null,
                'id_marca' => $marca->id_marca,
                'id_tipodematerial' => $tipoMaterial->id_tipodematerial,
                'id_unidad' => $unidad->id_unidad,
                'requiere_control_individual' => 1,
                'stock_actual' => 0,
                'stock_minimo' => 0,
            ]);
        }

        $inventario->id_producto = $material->id_producto;
        $inventario->setRelation('material', $material);

        if (empty($inventario->modelo) && ! empty($material->modelo)) {
            $inventario->modelo = $material->modelo;
        }
    }
}
