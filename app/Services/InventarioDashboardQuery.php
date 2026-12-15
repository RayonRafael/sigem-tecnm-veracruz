<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Departamento;
use App\Models\Inventario;
use App\Models\TipoMaterial;
use App\Support\SigemReportExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class InventarioDashboardQuery
{
    public static function obtenerOpcionesFiltros(): array
    {
        $ver = SigemReportExporter::cacheVersion();
        $cacheKey = "sigem_dash_filtros_v{$ver}";

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && count($cached) === 3) {
            return $cached;
        }

        $huboError = false;

        $categoriasFiltro = ['' => 'Todas'];
        try {
            $categoriasFiltro += TipoMaterial::orderBy('nombre')->pluck('nombre', 'nombre')->toArray();
        } catch (\Throwable $e) {
            $huboError = true;
            Log::warning('InventarioDashboardQuery::obtenerOpcionesFiltros tipos error: ' . $e->getMessage());
        }

        $areasFiltro = ['' => 'Todas'];
        try {
            $areasFiltro += Area::orderBy('nombre')->pluck('nombre', 'nombre')->toArray();
        } catch (\Throwable $e) {
            $huboError = true;
            Log::warning('InventarioDashboardQuery::obtenerOpcionesFiltros areas error: ' . $e->getMessage());
        }

        $departamentosFiltro = ['' => 'Todos'];
        try {
            $departamentosFiltro += Departamento::orderBy('nombre')->pluck('nombre', 'nombre')->toArray();
        } catch (\Throwable $e) {
            $huboError = true;
            Log::warning('InventarioDashboardQuery::obtenerOpcionesFiltros deptos error: ' . $e->getMessage());
        }

        $resultado = [$categoriasFiltro, $areasFiltro, $departamentosFiltro];

        // No cachear fallos transitorios de BD (COD-05)
        if (! $huboError) {
            Cache::put($cacheKey, $resultado, SigemReportExporter::CACHE_TTL_SECONDS);
        }

        return $resultado;
    }

    public static function obtenerQuery(
        array $searches = [],
        string $sortColumn = 'created_at',
        string $sortDirection = 'desc'
    ): Builder {
        $invQuery = Inventario::query()
            ->with(['material.tipo', 'area.departamento', 'departamento', 'salon', 'usuario', 'usuarioBaja', 'ultimoHistorial.usuario'])
            ->select('inventario.*');

        $deptoSearch = $searches['departamento'] ?? $searches['departamento_nombre'] ?? null;
        if (filled($deptoSearch) && strtoupper(trim((string) $deptoSearch)) !== 'TODOS') {
            $termDepto = '%' . trim((string) $deptoSearch) . '%';
            $invQuery->where(function (Builder $q) use ($termDepto) {
                $q->whereHas('departamento', fn ($sub) => $sub->where('nombre', 'like', $termDepto))
                    ->orWhereHas('area.departamento', fn ($sub) => $sub->where('nombre', 'like', $termDepto))
                    ->orWhere('inventario.ubicacion_fisica', 'like', $termDepto);
            });
        }

        $equipoSearch = $searches['equipo'] ?? $searches['material_nombre'] ?? null;
        if (filled($equipoSearch)) {
            $termEquipo = '%' . trim((string) $equipoSearch) . '%';
            $invQuery->where(function (Builder $q) use ($termEquipo) {
                $q->whereHas('material', fn ($sub) => $sub->where('nombre', 'like', $termEquipo))
                    ->orWhere('inventario.subtipo', 'like', $termEquipo)
                    ->orWhere('inventario.codigo', 'like', $termEquipo)
                    ->orWhere('inventario.num_serie', 'like', $termEquipo)
                    ->orWhere('inventario.modelo', 'like', $termEquipo);
            });
        }

        $catSearch = $searches['categoria'] ?? $searches['material_tipo_nombre'] ?? null;
        if (filled($catSearch)) {
            $catTrim = trim((string) $catSearch);
            $invQuery->where(function (Builder $q) use ($catTrim) {
                $q->whereHas('material.tipo', fn ($sub) => $sub->where('nombre', 'like', $catTrim . '%'))
                    ->orWhere('inventario.subtipo', 'like', "%{$catTrim}%");
            });
        }

        if (filled($searches['estado'] ?? null)) {
            $estadoFiltro = trim((string) $searches['estado']);
            if ($estadoFiltro === '__requieren_atencion__') {
                $invQuery->where(function (Builder $q) {
                    $q->where(function (Builder $sub) {
                        $sub->where('inventario.estado_registro', 'Aprobado')
                            ->whereIn('inventario.estado', ['Cambio de área', 'Solicitud de baja', 'Dañado']);
                    })->orWhere(function (Builder $sub) {
                        $sub->where('inventario.estado_registro', 'Pendiente')
                            ->where('inventario.aprobado', false);
                    });
                });
            } elseif ($estadoFiltro === '__pendientes_aprobacion__') {
                $invQuery->where('inventario.estado_registro', 'Pendiente')
                    ->where('inventario.aprobado', false);
            } else {
                $invQuery->where('inventario.estado', $estadoFiltro);
            }
        }

        $areaSearch = $searches['area'] ?? $searches['ubicacion_fisica'] ?? null;
        if (filled($areaSearch)) {
            $termArea = '%' . trim((string) $areaSearch) . '%';
            $invQuery->where(function (Builder $q) use ($termArea) {
                $q->whereHas('area', fn ($sub) => $sub->where('nombre', 'like', $termArea))
                    ->orWhere('inventario.ubicacion_fisica', 'like', $termArea);
            });
        }

        if (filled($searches['aula'] ?? null)) {
            $termAula = '%' . trim((string) $searches['aula']) . '%';
            $invQuery->where(function (Builder $q) use ($termAula) {
                $q->where('inventario.aula', 'like', $termAula)
                    ->orWhereHas('salon', fn ($sub) => $sub->where('nombre', 'like', $termAula))
                    ->orWhere('inventario.especificaciones->aula', 'like', $termAula)
                    ->orWhere('inventario.ubicacion_fisica', 'like', $termAula);
            });
        }

        if (filled($searches['num_serie'] ?? null)) {
            $termSerie = '%' . trim((string) $searches['num_serie']) . '%';
            $invQuery->where(function (Builder $q) use ($termSerie) {
                $q->where('inventario.num_serie', 'like', $termSerie)
                    ->orWhere('inventario.codigo', 'like', $termSerie);
            });
        }

        if (filled($searches['ip_address'] ?? null)) {
            $termIp = '%' . trim((string) $searches['ip_address']) . '%';
            $invQuery->where(function (Builder $q) use ($termIp) {
                $q->where('inventario.ip_address', 'like', $termIp)
                    ->orWhere('inventario.especificaciones->ip_address', 'like', $termIp);
            });
        }

        if (filled($searches['mac_address'] ?? null)) {
            $termMac = '%' . trim((string) $searches['mac_address']) . '%';
            $invQuery->where(function (Builder $q) use ($termMac) {
                $q->where('inventario.mac_address', 'like', $termMac)
                    ->orWhere('inventario.especificaciones->mac_address', 'like', $termMac);
            });
        }

        if (filled($searches['busqueda'] ?? null)) {
            $term = '%' . trim((string) $searches['busqueda']) . '%';
            $invQuery->where(function (Builder $q) use ($term) {
                $q->where('inventario.num_serie', 'like', $term)
                    ->orWhere('inventario.codigo', 'like', $term)
                    ->orWhere('inventario.subtipo', 'like', $term)
                    ->orWhere('inventario.modelo', 'like', $term)
                    ->orWhere('inventario.aula', 'like', $term)
                    ->orWhere('inventario.ubicacion_fisica', 'like', $term)
                    ->orWhereHas('salon', fn ($s) => $s->where('nombre', 'like', $term))
                    ->orWhere('inventario.mac_address', 'like', $term)
                    ->orWhere('inventario.ip_address', 'like', $term)
                    ->orWhereHas('area', fn ($a) => $a->where('nombre', 'like', $term))
                    ->orWhereHas('material', fn ($m) => $m->where('nombre', 'like', $term)
                        ->orWhereHas('marca', fn ($b) => $b->where('nombre', 'like', $term)));
            });
        }

        if (filled($searches['fecha_desde'] ?? null)) {
            $invQuery->where('inventario.fecha_registro', '>=', $searches['fecha_desde']);
        }
        if (filled($searches['fecha_hasta'] ?? null)) {
            $invQuery->where('inventario.fecha_registro', '<=', $searches['fecha_hasta']);
        }

        $direction = strtolower($sortDirection) === 'asc' ? 'asc' : 'desc';

        return match ($sortColumn) {
            'departamento' => $invQuery->select('inventario.*')
                ->leftJoin('departamento', 'inventario.departamento_id', '=', 'departamento.id_departamento')
                ->orderBy('departamento.nombre', $direction),
            'equipo' => $invQuery->select('inventario.*')
                ->leftJoin('material', 'inventario.id_producto', '=', 'material.id_producto')
                ->orderBy('material.nombre', $direction),
            'categoria' => $invQuery->select('inventario.*')
                ->leftJoin('material', 'inventario.id_producto', '=', 'material.id_producto')
                ->leftJoin('tipo_material', 'material.id_tipodematerial', '=', 'tipo_material.id_tipodematerial')
                ->orderBy('tipo_material.nombre', $direction),
            'estado' => $invQuery->orderBy('inventario.estado', $direction),
            'area' => $invQuery->select('inventario.*')
                ->leftJoin('area', 'inventario.area_id', '=', 'area.id_area')
                ->orderBy('area.nombre', $direction),
            'aula' => $invQuery->select('inventario.*')
                ->leftJoin('salones', 'inventario.salon_id', '=', 'salones.id')
                ->orderByRaw("COALESCE(NULLIF(inventario.aula, ''), salones.nombre) " . ($direction === 'asc' ? 'ASC' : 'DESC')),
            'num_serie' => $invQuery->orderBy('inventario.num_serie', $direction),
            'ip_address' => $invQuery->orderBy('inventario.ip_address', $direction),
            'mac_address' => $invQuery->orderBy('inventario.mac_address', $direction),
            default => $invQuery->orderBy('inventario.created_at', $direction),
        };
    }

    public static function obtenerInventarios(array $searches): Collection
    {
        return static::obtenerQuery($searches)->take(50)->get();
    }

    public static function obtenerCategoriasTop(): array
    {
        $ver = SigemReportExporter::cacheVersion();

        return Cache::remember("sigem_dash_cat_top_v{$ver}", SigemReportExporter::CACHE_TTL_SECONDS, function () {
            $todasCategorias = Inventario::query()
                ->join('material', 'inventario.id_producto', '=', 'material.id_producto')
                ->leftJoin('tipo_material', 'material.id_tipodematerial', '=', 'tipo_material.id_tipodematerial')
                ->selectRaw("COALESCE(tipo_material.nombre, 'General') as cat, count(*) as total")
                ->groupBy('cat')
                ->orderByDesc('total')
                ->pluck('total', 'cat')
                ->toArray();

            $top = [];
            $otras = 0;
            $idx = 0;
            foreach ($todasCategorias as $catNom => $catCant) {
                if ($idx < 8) {
                    $top[$catNom] = $catCant;
                } else {
                    $otras += $catCant;
                }
                $idx++;
            }
            if ($otras > 0) {
                $top['Otras categorías'] = $otras;
            }

            return $top;
        });
    }
}
