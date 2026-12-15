<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Departamento;
use App\Models\Inventario;
use App\Models\Mantenimiento;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Proveedor;
use App\Models\Receptor;
use App\Models\Salon;
use App\Models\Solicitud;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Support\SigemReportExporter;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

class ConfigBitacoraService
{
    /**
     * Etiquetas amigables para clases de modelos auditables en Bitácora.
     *
     * @var array<string, string>
     */
    private const MODELO_LABELS = [
        Inventario::class => 'Equipos / Inventario',
        Mantenimiento::class => 'Mantenimiento',
        Solicitud::class => 'Solicitudes',
        Material::class => 'Materiales',
        User::class => 'Usuarios',
        Departamento::class => 'Departamentos',
        Area::class => 'Áreas',
        Proveedor::class => 'Proveedores',
        Receptor::class => 'Receptores',
        \App\Models\TipoReceptor::class => 'Tipos de receptor',
        MarcaMaterial::class => 'Marcas',
        TipoMaterial::class => 'Tipos de material',
        UnidadMedida::class => 'Unidades de medida',
        Salon::class => 'Salones',
    ];

    /**
     * Traducciones base de eventos de Spatie Activitylog.
     *
     * @var array<string, string>
     */
    private const EVENTO_LABELS = [
        'created' => 'Creación',
        'updated' => 'Actualización',
        'deleted' => 'Eliminación',
        'restored' => 'Restaurado',
    ];

    /**
     * Módulos que realmente tienen eventos registrados en `activity_log` (dinámico).
     *
     * @return array<string, string>
     */
    public static function getBitacoraModelos(): array
    {
        $ver = SigemReportExporter::cacheVersion();

        return Cache::remember("sigem_bitacora_modelos_v{$ver}", SigemReportExporter::CACHE_TTL_SECONDS, function (): array {
            $tiposPresentes = Activity::query()
                ->whereNotNull('subject_type')
                ->where('subject_type', '!=', '')
                ->distinct()
                ->pluck('subject_type');

            $modelos = [];
            foreach ($tiposPresentes as $clase) {
                $cls = (string) $clase;
                $modelos[$cls] = self::MODELO_LABELS[$cls] ?? class_basename($cls);
            }

            asort($modelos, SORT_NATURAL | SORT_FLAG_CASE);

            return $modelos;
        });
    }

    /**
     * Roles dinámicos desde Spatie + opción 'Sistema' para eventos sin usuario.
     *
     * @return array<string, string>
     */
    public static function getBitacoraRoles(): array
    {
        $roles = Role::query()->orderBy('name')->pluck('name', 'name')->toArray();
        $roles['__sistema__'] = 'Sistema';

        return $roles;
    }

    /**
     * Acciones auditadas dinámicas: base (incl. restored) + eventos reales presentes en BD.
     *
     * @return array<string, string>
     */
    public static function getBitacoraAcciones(): array
    {
        $ver = SigemReportExporter::cacheVersion();

        return Cache::remember("sigem_bitacora_acciones_v{$ver}", SigemReportExporter::CACHE_TTL_SECONDS, function (): array {
            $acciones = self::EVENTO_LABELS;

            $eventosDb = Activity::query()
                ->whereNotNull('event')
                ->where('event', '!=', '')
                ->distinct()
                ->orderBy('event')
                ->pluck('event');

            foreach ($eventosDb as $ev) {
                $key = (string) $ev;
                if (! array_key_exists($key, $acciones)) {
                    $acciones[$key] = ucfirst(str_replace('_', ' ', $key));
                }
            }

            return $acciones;
        });
    }

    /**
     * Busca IDs de inventario coincidentes por código o serie con límite defensivo (PK-15).
     *
     * @return list<int>
     */
    public static function buscarInventarioIds(string $termino, int $limit = 500): array
    {
        return Inventario::withTrashed()
            ->where(function ($iq) use ($termino) {
                $iq->where('codigo', 'like', "%{$termino}%")
                    ->orWhere('num_serie', 'like', "%{$termino}%");
            })
            ->limit(max(1, $limit))
            ->pluck('id_inventario')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    protected static function construirQueryBitacora(array $filtros = [])
    {
        $query = Activity::with(['causer.roles'])->latest('created_at');

        if (! empty($filtros['search'])) {
            $s = trim((string) $filtros['search']);
            $invMatchIds = self::buscarInventarioIds($s);

            $query->where(function ($q) use ($s, $invMatchIds) {
                $q->where('description', 'like', "%{$s}%")
                    ->orWhere('event', 'like', "%{$s}%")
                    ->orWhere('subject_type', 'like', "%{$s}%")
                    ->orWhere('properties', 'like', "%{$s}%")
                    ->orWhereHasMorph('causer', [User::class], function ($uq) use ($s) {
                        $uq->where('name', 'like', "%{$s}%")
                            ->orWhere('email', 'like', "%{$s}%");
                    });

                if (! empty($invMatchIds)) {
                    $q->orWhere(function ($sq) use ($invMatchIds) {
                        $sq->where('subject_type', Inventario::class)
                            ->whereIn('subject_id', $invMatchIds);
                    });
                }
            });
        }

        if (! empty($filtros['usuario'])) {
            $query->where('causer_id', $filtros['usuario']);
        }

        if (! empty($filtros['rol'])) {
            $rol = (string) $filtros['rol'];
            if ($rol === '__sistema__') {
                $query->whereNull('causer_id');
            } else {
                $query->whereHasMorph('causer', [User::class], function ($q) use ($rol) {
                    $q->whereHas('roles', function ($rq) use ($rol) {
                        $rq->where('name', $rol);
                    });
                });
            }
        }

        if (! empty($filtros['accion'])) {
            $query->where('event', $filtros['accion']);
        }

        if (! empty($filtros['modelo'])) {
            $query->where('subject_type', (string) $filtros['modelo']);
        }

        if (! empty($filtros['fecha_desde'])) {
            $query->where('created_at', '>=', Carbon::parse((string) $filtros['fecha_desde'])->startOfDay());
        }

        if (! empty($filtros['fecha_hasta'])) {
            $query->where('created_at', '<=', Carbon::parse((string) $filtros['fecha_hasta'])->endOfDay());
        }

        return $query;
    }

    public static function getBitacoraTotal(array $filtros = []): int
    {
        return (int) self::construirQueryBitacora($filtros)->count();
    }

    /**
     * Devuelve filas paginadas y totales en una sola construcción de query.
     *
     * @return array{rows: array<int, array<string, mixed>>, total: int, total_base: int, page: int, per_page: int, last_page: int}
     */
    public static function getBitacoraResumen(array $filtros = []): array
    {
        $query = self::construirQueryBitacora($filtros);
        $total = (int) (clone $query)->count();
        $perPage = isset($filtros['per_page']) ? max(1, (int) $filtros['per_page']) : 20;
        $requestedPage = isset($filtros['page']) ? max(1, (int) $filtros['page']) : 1;
        $lastPage = max(1, (int) ceil($total / $perPage));
        $currentPage = min($requestedPage, $lastPage);

        $activities = isset($filtros['per_page'])
            ? $query->forPage($currentPage, $perPage)->get()
            : $query->limit(60)->get();

        $tieneFiltros = ! empty($filtros['search'])
            || ! empty($filtros['usuario'])
            || ! empty($filtros['rol'])
            || ! empty($filtros['accion'])
            || ! empty($filtros['modelo'])
            || ! empty($filtros['fecha_desde'])
            || ! empty($filtros['fecha_hasta']);

        $totalBase = $tieneFiltros ? (int) Activity::count() : $total;

        return [
            'rows' => self::formatearActivities($activities),
            'total' => $total,
            'total_base' => $totalBase,
            'page' => $currentPage,
            'per_page' => $perPage,
            'last_page' => $lastPage,
        ];
    }

    public static function getBitacoraData(array $filtros = []): array
    {
        $activities = self::construirQueryBitacora($filtros)->limit(60)->get();

        return self::formatearActivities($activities);
    }

    protected static function formatearActivities($activities): array
    {

        // Precarga en lote de Inventario (incluyendo soft-deleted) y Mantenimiento sin N+1
        $invIds = $activities
            ->where('subject_type', Inventario::class)
            ->pluck('subject_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $mantIds = $activities
            ->where('subject_type', Mantenimiento::class)
            ->pluck('subject_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $mantsById = ! empty($mantIds)
            ? Mantenimiento::whereIn('id_mantenimiento', $mantIds)
                ->get(['id_mantenimiento', 'id_inventario'])
                ->keyBy('id_mantenimiento')
            : collect();

        $invIdsFromMant = $mantsById->pluck('id_inventario')->filter()->unique()->all();
        $allInvIds = array_values(array_unique(array_merge($invIds, $invIdsFromMant)));

        $inventariosById = ! empty($allInvIds)
            ? Inventario::withTrashed()
                ->whereIn('id_inventario', $allInvIds)
                ->get(['id_inventario', 'codigo', 'num_serie'])
                ->keyBy('id_inventario')
            : collect();

        $rows = [];

        foreach ($activities as $a) {
            $user = $a->causer;
            $rolName = $user?->roles?->first()?->name;

            $rolPill = match ($rolName) {
                'Administrador' => '<span class="sigem-badge sigem-badge-pill sigem-badge-pill--red sigem-badge-rol--admin">Administrador</span>',
                'Servicio Social' => '<span class="sigem-badge sigem-badge-pill sigem-badge-pill--blue sigem-badge-rol--ss">Servicio Social</span>',
                default => '<span class="sigem-badge sigem-badge-pill sigem-badge-pill--gray sigem-badge-rol--inactivo">' . e($rolName ?? 'Sistema') . '</span>',
            };

            $accionBadgeCls = match (strtolower($a->event ?? '')) {
                'created', 'creado', 'alta' => 'sigem-badge-pill--green sigem-badge-accion--crear',
                'updated', 'actualizado', 'modificado' => 'sigem-badge-pill--blue sigem-badge-accion--editar',
                'deleted', 'eliminado', 'baja' => 'sigem-badge-pill--red sigem-badge-accion--eliminar',
                'restored', 'restaurado' => 'sigem-badge-pill--purple sigem-badge-accion--restaurar',
                default => 'sigem-badge-pill--gray sigem-badge-sol--cancelado',
            };

            $accionLabel = match (strtolower($a->event ?? '')) {
                'created' => 'Crear',
                'updated' => 'Editar',
                'deleted' => 'Eliminar',
                'restored' => 'Restaurar',
                default => ucfirst($a->event ?? 'Registro'),
            };

            $equipoLabel = self::resolverEquipoActivity($a, $inventariosById, $mantsById);

            $rows[] = [
                'id' => $a->id,
                'fecha' => $a->created_at ? $a->created_at->format('d/m/Y H:i') : 'N/A',
                'usuario' => '<strong>' . e($user?->name ?? 'Sistema') . '</strong>',
                'rol' => $rolPill,
                'accion' => '<span class="sigem-badge sigem-badge-pill ' . $accionBadgeCls . '">' . e($accionLabel) . '</span>',
                'equipo' => $equipoLabel,
                'detalle' => e($a->description ?? class_basename($a->subject_type ?? 'Sistema')),
            ];
        }

        return $rows;
    }

    /**
     * Resuelve el identificador legible del equipo (código o S/N) para un registro de activity_log.
     * Retorna '—' si el evento no corresponde a un equipo de inventario.
     */
    protected static function resolverEquipoActivity(Activity $activity, $inventariosById, $mantsById): string
    {
        $props = $activity->properties ? $activity->properties->toArray() : [];

        if ($activity->subject_type === Inventario::class) {
            $inv = $activity->subject_id ? $inventariosById->get($activity->subject_id) : null;
            $candidatos = [
                $inv?->codigo,
                $props['equipo_codigo'] ?? null,
                $props['attributes']['codigo'] ?? null,
                $props['old']['codigo'] ?? null,
                $inv?->num_serie,
                $props['equipo_num_serie'] ?? null,
                $props['attributes']['num_serie'] ?? null,
                $props['old']['num_serie'] ?? null,
            ];

            foreach ($candidatos as $cand) {
                $clean = trim((string) $cand);
                if ($clean !== '') {
                    return $clean;
                }
            }

            return $activity->subject_id ? ('#' . $activity->subject_id) : '—';
        }

        if ($activity->subject_type === Mantenimiento::class && $activity->subject_id) {
            $mant = $mantsById->get($activity->subject_id);
            $inv = $mant?->id_inventario ? $inventariosById->get($mant->id_inventario) : null;
            if ($inv) {
                $cod = trim((string) ($inv->codigo ?? ''));
                if ($cod !== '') {
                    return $cod;
                }
                $sn = trim((string) ($inv->num_serie ?? ''));
                if ($sn !== '') {
                    return $sn;
                }

                return '#' . $inv->id_inventario;
            }
        }

        return '—';
    }

    public static function getBitacoraUsuarios(): array
    {
        return User::orderBy('name')->pluck('name', 'id')->toArray();
    }
}
