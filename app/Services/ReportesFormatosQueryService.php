<?php

namespace App\Services;

use App\Models\Inventario;
use App\Models\Mantenimiento;
use App\Models\Solicitud;
use App\Support\SigemBajaFormatHelper;
use App\Support\SigemReportExporter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Servicio de consultas, contadores cacheados y mapeo de filas para Formatos PDF (COD-02).
 */
class ReportesFormatosQueryService
{
    /**
     * @return list<array{id: string, emoji: string, titulo: string, subtitulo: string, descripcion: string}>
     */
    public static function getFormatosInstitucionales(bool $incluirCambioArea = false): array
    {
        $formatos = [
            [
                'id' => 'entrega',
                'emoji' => '📄',
                'titulo' => 'Entrega de Equipo',
                'subtitulo' => 'Formato 1',
                'descripcion' => 'Genera acta oficial de entrega de equipo o bien con receptor y unidad orgánica.',
            ],
            [
                'id' => 'orden_trabajo',
                'emoji' => '📄',
                'titulo' => 'Orden de Trabajo',
                'subtitulo' => 'Formato 2',
                'descripcion' => 'Genera orden de trabajo de mantenimiento y servicio técnico del Centro de Cómputo.',
            ],
            [
                'id' => 'lista_verificacion',
                'emoji' => '📄',
                'titulo' => 'Lista Verificación',
                'subtitulo' => 'Formato 3',
                'descripcion' => 'Genera lista de verificación con hallazgo, atención y validación técnica.',
            ],
            [
                'id' => 'baja',
                'emoji' => '📄',
                'titulo' => 'Trámite de Baja',
                'subtitulo' => 'Formato 4',
                'descripcion' => 'Genera trámite de baja de mobiliario y equipo individual o en lote multipágina.',
            ],
        ];

        if ($incluirCambioArea) {
            $formatos[] = [
                'id' => 'cambio_area',
                'emoji' => '🔄',
                'titulo' => 'Formato de Cambio de Área',
                'subtitulo' => 'Formato 5',
                'descripcion' => 'Constancia oficial de reubicación y traslado de bienes entre departamentos y áreas.',
            ];
        }

        return $formatos;
    }

    public static function aplicarFiltroFecha($query, string $columnaFecha, ?string $fechaDesde, ?string $fechaHasta): void
    {
        if (filled($fechaDesde)) {
            $desde = (string) $fechaDesde;
            $desdeInicio = strlen($desde) === 10 ? $desde . ' 00:00:00' : $desde;
            $query->where(function ($q) use ($columnaFecha, $desde, $desdeInicio): void {
                $q->where($columnaFecha, '>=', $desde)
                    ->orWhere(fn ($sub) => $sub->whereNull($columnaFecha)->where('created_at', '>=', $desdeInicio));
            });
        }

        if (filled($fechaHasta)) {
            $hasta = (string) $fechaHasta;
            $hastaFin = strlen($hasta) === 10 ? $hasta . ' 23:59:59' : $hasta;
            $query->where(function ($q) use ($columnaFecha, $hastaFin): void {
                $q->where($columnaFecha, '<=', $hastaFin)
                    ->orWhere(fn ($sub) => $sub->whereNull($columnaFecha)->where('created_at', '<=', $hastaFin));
            });
        }
    }

    public static function aplicarFiltroDeptoInventario($query, ?int $deptoId): void
    {
        if (! $deptoId) {
            return;
        }

        $query->where(function ($q) use ($deptoId): void {
            $q->where('departamento_id', $deptoId)
                ->orWhereHas('area', fn ($a) => $a->where('id_departamento', $deptoId));
        });
    }

    public static function baseQuerySolicitudes(array $filtros, bool $esAdmin, int $userId)
    {
        // PDF-01: Solo solicitudes Autorizadas o Completadas son elegibles para Acta de Entrega
        $query = Solicitud::query()
            ->whereIn('estado', ['Autorizado', 'Completado'])
            ->whereIn('tipo_movimiento', [
                'Asignacion Permanente',
                'Asignacion Temporal',
                'Renta Externa',
            ]);

        if (! $esAdmin) {
            $query->where('id_usuario', $userId);
        }

        self::aplicarFiltroFecha($query, 'fecha_solicitud', $filtros['desde'] ?? null, $filtros['hasta'] ?? null);

        $deptoId = filled($filtros['depto_id'] ?? null) ? (int) $filtros['depto_id'] : null;
        if ($deptoId) {
            $query->whereHas('receptor.area', fn ($a) => $a->where('id_departamento', $deptoId));
        }

        if (filled($filtros['estado'] ?? null)) {
            $query->where('estado', (string) $filtros['estado']);
        }

        if (filled($filtros['search'] ?? null)) {
            $term = trim((string) $filtros['search']);
            $num = preg_replace('/[^0-9]/', '', $term);
            $query->where(function ($q) use ($term, $num): void {
                $q->where('observaciones', 'like', "%{$term}%")
                    ->orWhere('tipo_movimiento', 'like', "%{$term}%")
                    ->orWhereHas('receptor', fn ($rq) => $rq->where('nombre', 'like', "%{$term}%")->orWhere('apellido_paterno', 'like', "%{$term}%"))
                    ->orWhereHas('detalles.material', fn ($mq) => $mq->where('nombre', 'like', "%{$term}%"));
                if ($num !== '') {
                    $q->orWhere('id_solicitud', (int) $num);
                }
            });
        }

        return $query;
    }

    public static function baseQueryMantenimientos(array $filtros, bool $esAdmin, int $userId, bool $withRelations = true)
    {
        $query = Mantenimiento::query()->where('estado', '!=', 'Cancelado');

        if ($withRelations) {
            $query->with(['inventario.material', 'inventario.departamento', 'inventario.area.departamento', 'usuarioSolicita']);
        }

        if (! $esAdmin) {
            $query->where('id_usuario_solicita', $userId);
        }

        self::aplicarFiltroFecha($query, 'fecha_solicitud', $filtros['desde'] ?? null, $filtros['hasta'] ?? null);

        $deptoId = filled($filtros['depto_id'] ?? null) ? (int) $filtros['depto_id'] : null;
        if ($deptoId) {
            $query->whereHas('inventario', fn ($inv) => self::aplicarFiltroDeptoInventario($inv, $deptoId));
        }

        if (filled($filtros['estado'] ?? null)) {
            $query->where('estado', \App\Enums\EstadoMantenimiento::normalize((string) $filtros['estado']));
        }

        if (filled($filtros['tipo_servicio'] ?? null)) {
            $query->where('tipo_mantenimiento', (string) $filtros['tipo_servicio']);
        }

        if (filled($filtros['search'] ?? null)) {
            $term = trim((string) $filtros['search']);
            $num = preg_replace('/[^0-9]/', '', $term);
            $query->where(function ($q) use ($term, $num): void {
                $q->where('nombre_tecnico', 'like', "%{$term}%")
                    ->orWhere('descripcion_falla', 'like', "%{$term}%")
                    ->orWhere('tipo_mantenimiento', 'like', "%{$term}%")
                    ->orWhereHas('inventario', function ($inv) use ($term): void {
                        $inv->where('codigo', 'like', "%{$term}%")
                            ->orWhere('num_serie', 'like', "%{$term}%")
                            ->orWhereHas('material', fn ($mq) => $mq->where('nombre', 'like', "%{$term}%"));
                    });
                if ($num !== '') {
                    $q->orWhere('id_mantenimiento', (int) $num);
                }
            });
        }

        return $query;
    }

    public static function baseQueryInventariosBaja(array $filtros, bool $esAdmin = true, int $userId = 0)
    {
        $query = Inventario::query()->whereIn('estado', SigemBajaFormatHelper::ESTADOS_BAJA);

        // PDF-10: Servicio Social solo ve sus propios equipos en el listado de formatos
        if (! $esAdmin && $userId > 0) {
            $query->where(function ($q) use ($userId): void {
                $q->where('id_usuario', $userId)
                    ->orWhere('id_usuario_baja', $userId);
            });
        }

        self::aplicarFiltroFecha($query, 'fecha_baja', $filtros['desde'] ?? null, $filtros['hasta'] ?? null);
        self::aplicarFiltroDeptoInventario($query, filled($filtros['depto_id'] ?? null) ? (int) $filtros['depto_id'] : null);

        if (filled($filtros['estado'] ?? null)) {
            $query->where('estado', \App\Enums\EstadoInventario::normalize((string) $filtros['estado']));
        }

        if (filled($filtros['search'] ?? null)) {
            $term = trim((string) $filtros['search']);
            $query->where(function ($q) use ($term): void {
                $q->where('codigo', 'like', "%{$term}%")
                    ->orWhere('num_serie', 'like', "%{$term}%")
                    ->orWhere('motivo_baja', 'like', "%{$term}%")
                    ->orWhereHas('material', fn ($mq) => $mq->where('nombre', 'like', "%{$term}%"));
            });
        }

        return $query;
    }

    public static function baseQueryInventariosCambioArea(array $filtros, bool $esAdmin = true, int $userId = 0)
    {
        $query = Inventario::query()
            ->where(function ($q) {
                $q->whereNotNull('fecha_cambio_area')
                    ->orWhere('estado', 'Cambio de área')
                    ->orWhereNotNull('especificaciones->cambio_origen_depto');
            });

        // PDF-10: Servicio Social solo ve sus propios equipos en el listado de formatos
        if (! $esAdmin && $userId > 0) {
            $query->where('id_usuario', $userId);
        }

        self::aplicarFiltroFecha($query, 'fecha_cambio_area', $filtros['desde'] ?? null, $filtros['hasta'] ?? null);
        self::aplicarFiltroDeptoInventario($query, filled($filtros['depto_id'] ?? null) ? (int) $filtros['depto_id'] : null);

        if (filled($filtros['search'] ?? null)) {
            $term = trim((string) $filtros['search']);
            $query->where(function ($q) use ($term): void {
                $q->where('codigo', 'like', "%{$term}%")
                    ->orWhere('num_serie', 'like', "%{$term}%")
                    ->orWhereHas('material', fn ($mq) => $mq->where('nombre', 'like', "%{$term}%"))
                    ->orWhereHas('area', fn ($aq) => $aq->where('nombre', 'like', "%{$term}%"));
            });
        }

        return $query;
    }

    public static function getSolicitudes(array $filtros, bool $esAdmin, int $userId): Collection
    {
        return self::baseQuerySolicitudes($filtros, $esAdmin, $userId)
            ->with(['receptor.area.departamento', 'detalles.material'])
            ->orderByDesc('fecha_solicitud')
            ->orderByDesc('id_solicitud')
            ->limit(100)
            ->get();
    }

    public static function getMantenimientosOrden(array $filtros, bool $esAdmin, int $userId): Collection
    {
        return self::baseQueryMantenimientos($filtros, $esAdmin, $userId)
            ->orderByDesc('fecha_solicitud')
            ->orderByDesc('id_mantenimiento')
            ->limit(100)
            ->get();
    }

    public static function getMantenimientosVerificacion(array $filtros, bool $esAdmin, int $userId): Collection
    {
        return self::baseQueryMantenimientos($filtros, $esAdmin, $userId)
            ->orderByRaw("CASE WHEN estado = 'Completado' THEN 0 ELSE 1 END")
            ->orderByDesc('fecha_fin')
            ->orderByDesc('fecha_solicitud')
            ->orderByDesc('id_mantenimiento')
            ->limit(100)
            ->get();
    }

    public static function getInventariosBaja(array $filtros, bool $esAdmin = true, int $userId = 0): Collection
    {
        return self::baseQueryInventariosBaja($filtros, $esAdmin, $userId)
            ->with(['material.marca', 'departamento', 'area.departamento', 'usuarioBaja'])
            ->orderByDesc('fecha_baja')
            ->orderByDesc('id_inventario')
            ->limit(SigemBajaFormatHelper::MAX_LOTE_BAJAS)
            ->get();
    }

    public static function getInventariosCambioArea(array $filtros, bool $esAdmin = true, int $userId = 0): Collection
    {
        return self::baseQueryInventariosCambioArea($filtros, $esAdmin, $userId)
            ->with(['material.marca', 'departamento', 'area.departamento', 'salon'])
            ->orderByDesc('fecha_cambio_area')
            ->orderByDesc('id_inventario')
            ->limit(100)
            ->get();
    }

    /**
     * @return array{entrega: int, orden_trabajo: int, lista_verificacion: int, baja: int, cambio_area: int}
     */
    public static function getConteos(array $filtros, bool $esAdmin, int $userId): array
    {
        $ver = SigemReportExporter::cacheVersion();
        $scope = $esAdmin ? 'admin' : ('u' . $userId);
        $hash = md5(json_encode([
            $scope,
            (string) ($filtros['desde'] ?? ''),
            (string) ($filtros['hasta'] ?? ''),
            (string) ($filtros['depto_id'] ?? ''),
            (string) ($filtros['search'] ?? ''),
            (string) ($filtros['estado'] ?? ''),
        ]));

        return Cache::remember("sigem_fmt_cnt_v{$ver}_{$hash}", SigemReportExporter::CACHE_TTL_SECONDS, function () use ($filtros, $esAdmin, $userId) {
            $cntEntrega = min(100, (int) self::baseQuerySolicitudes($filtros, $esAdmin, $userId)->count());
            $cntMant = min(100, (int) self::baseQueryMantenimientos($filtros, $esAdmin, $userId, false)->count());
            $cntBaja = min(SigemBajaFormatHelper::MAX_LOTE_BAJAS, (int) self::baseQueryInventariosBaja($filtros, $esAdmin, $userId)->count());
            $cntCambio = min(100, (int) self::baseQueryInventariosCambioArea($filtros, $esAdmin, $userId)->count());

            return [
                'entrega' => $cntEntrega,
                'orden_trabajo' => $cntMant,
                'lista_verificacion' => $cntMant,
                'baja' => $cntBaja,
                'cambio_area' => $cntCambio,
            ];
        });
    }

    public static function getFilasFiltradas(string $tipo, array $filtros, bool $esAdmin, int $userId): Collection
    {
        return match ($tipo) {
            'entrega' => self::getSolicitudes($filtros, $esAdmin, $userId)->map(fn ($s) => [
                'tipo_nombre' => 'Entrega',
                'tipo_clave' => 'entrega',
                'id' => $s->id_solicitud,
                'codigo' => 'FOLIO-' . str_pad((string) $s->id_solicitud, 5, '0', STR_PAD_LEFT),
                'depto' => $s->receptor?->area?->departamento?->nombre ?? ($s->receptor?->area?->nombre ?? '—'),
                'fecha' => $s->fecha_solicitud ? $s->fecha_solicitud->format('d/m/Y') : '—',
            ]),
            'orden_trabajo' => self::getMantenimientosOrden($filtros, $esAdmin, $userId)->map(fn ($m) => [
                'tipo_nombre' => 'Orden de Trabajo',
                'tipo_clave' => 'orden_trabajo',
                'id' => $m->id_mantenimiento,
                'codigo' => 'MANT-' . str_pad((string) $m->id_mantenimiento, 4, '0', STR_PAD_LEFT),
                'depto' => $m->inventario?->departamento?->nombre ?? ($m->inventario?->area?->departamento?->nombre ?? '—'),
                'fecha' => $m->fecha_solicitud ? $m->fecha_solicitud->format('d/m/Y') : '—',
            ]),
            'lista_verificacion' => self::getMantenimientosVerificacion($filtros, $esAdmin, $userId)->map(fn ($m) => [
                'tipo_nombre' => 'Lista Verificación',
                'tipo_clave' => 'lista_verificacion',
                'id' => $m->id_mantenimiento,
                'codigo' => 'MANT-' . str_pad((string) $m->id_mantenimiento, 4, '0', STR_PAD_LEFT),
                'depto' => $m->inventario?->departamento?->nombre ?? ($m->inventario?->area?->departamento?->nombre ?? '—'),
                'fecha' => $m->fecha_fin ? $m->fecha_fin->format('d/m/Y') : ($m->fecha_solicitud ? $m->fecha_solicitud->format('d/m/Y') : '—'),
            ]),
            'cambio_area' => self::getInventariosCambioArea($filtros, $esAdmin, $userId)->map(fn ($c) => [
                'tipo_nombre' => 'Cambio de Área',
                'tipo_clave' => 'cambio_area',
                'id' => $c->id_inventario,
                'codigo' => $c->codigo ?: ($c->num_serie ?: ('#' . $c->id_inventario)),
                'depto' => $c->departamento?->nombre ?? ($c->area?->departamento?->nombre ?? '—'),
                'fecha' => $c->fecha_cambio_area ? Carbon::parse($c->fecha_cambio_area)->format('d/m/Y') : '—',
            ]),
            default => self::getInventariosBaja($filtros, $esAdmin, $userId)->map(fn ($b) => [
                'tipo_nombre' => 'Baja',
                'tipo_clave' => 'baja',
                'id' => $b->id_inventario,
                'codigo' => $b->codigo ?: ($b->num_serie ?: ('#' . $b->id_inventario)),
                'depto' => $b->departamento?->nombre ?? ($b->area?->departamento?->nombre ?? '—'),
                'fecha' => $b->fecha_baja ? Carbon::parse($b->fecha_baja)->format('d/m/Y') : '—',
            ]),
        };
    }

    /**
     * Criterio unificado (SF-08) para descargar PDFs de Baja / Cambio de Área sobre un equipo.
     */
    public static function puedeDescargarPdfInventario(\App\Models\User $user, Inventario $inventario): bool
    {
        if (! $user->activo) {
            return false;
        }

        if ($user->esAdmin()) {
            return true;
        }

        return $user->can('view', $inventario) && (
            (int) $inventario->id_usuario === (int) $user->id
            || (int) $inventario->id_usuario_baja === (int) $user->id
            || (int) ($inventario->especificaciones['receptor_usuario'] ?? 0) === (int) $user->id
        );
    }
}
