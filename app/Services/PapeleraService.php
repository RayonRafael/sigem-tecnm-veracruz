<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Departamento;
use App\Models\Inventario;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Proveedor;
use App\Models\Receptor;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use App\Support\SigemReportExporter;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/**
 * Servicio centralizado de la Papelera (registros SoftDeletes de los 9 modelos gestionados).
 * Permite listar unificadamente, contar por tipo, filtrar, restaurar y purgar con auditoría.
 */
class PapeleraService
{
    /**
     * Mapa de modelos con SoftDeletes expuestos en la Papelera centralizada.
     *
     * @var array<string, array{model: class-string<Model>, table: string, label: string, plural: string, nombre: string, icon: string}>
     */
    public const MODELOS = [
        'inventario' => [
            'model' => Inventario::class,
            'table' => 'inventario',
            'label' => 'Equipo',
            'plural' => 'Equipos',
            'nombre' => 'codigo',
            'icon' => '💻',
        ],
        'area' => [
            'model' => Area::class,
            'table' => 'area',
            'label' => 'Área',
            'plural' => 'Áreas',
            'nombre' => 'nombre',
            'icon' => '📁',
        ],
        'departamento' => [
            'model' => Departamento::class,
            'table' => 'departamento',
            'label' => 'Departamento',
            'plural' => 'Departamentos',
            'nombre' => 'nombre',
            'icon' => '🏢',
        ],
        'material' => [
            'model' => Material::class,
            'table' => 'material',
            'label' => 'Material',
            'plural' => 'Materiales',
            'nombre' => 'nombre',
            'icon' => '📦',
        ],
        'tipo_material' => [
            'model' => TipoMaterial::class,
            'table' => 'tipo_material',
            'label' => 'Tipo de material',
            'plural' => 'Tipos de material',
            'nombre' => 'nombre',
            'icon' => '📋',
        ],
        'marca_material' => [
            'model' => MarcaMaterial::class,
            'table' => 'marca_material',
            'label' => 'Marca',
            'plural' => 'Marcas',
            'nombre' => 'nombre',
            'icon' => '🏷️',
        ],
        'unidad_medida' => [
            'model' => UnidadMedida::class,
            'table' => 'unidad_medida',
            'label' => 'Unidad de medida',
            'plural' => 'Unidades de medida',
            'nombre' => 'nombre',
            'icon' => '📏',
        ],
        'proveedor' => [
            'model' => Proveedor::class,
            'table' => 'proveedores',
            'label' => 'Proveedor',
            'plural' => 'Proveedores',
            'nombre' => 'nombre_empresa',
            'icon' => '🚚',
        ],
        'receptor' => [
            'model' => Receptor::class,
            'table' => 'receptor',
            'label' => 'Receptor',
            'plural' => 'Receptores',
            'nombre' => 'nombre',
            'icon' => '👤',
        ],
    ];

    /**
     * @return array<string, array{model: class-string<Model>, table: string, label: string, plural: string, nombre: string, icon: string}>
     */
    public static function modelos(): array
    {
        return self::MODELOS;
    }

    /**
     * @return array{model: class-string<Model>, table: string, label: string, plural: string, nombre: string, icon: string}|null
     */
    public static function resolverModelo(string $tipo): ?array
    {
        return self::MODELOS[$tipo] ?? null;
    }

    /**
     * Opciones para filtros de tipo (clave => etiqueta plural).
     *
     * @return array<string, string>
     */
    public static function obtenerTipos(): array
    {
        $tipos = [];
        foreach (self::MODELOS as $clave => $meta) {
            $tipos[$clave] = $meta['plural'];
        }

        return $tipos;
    }

    /**
     * Obtiene todos los registros en papelera de los modelos gestionados,
     * aplicando filtros de tipo, búsqueda y rango de fechas, con paginación.
     *
     * @return array{
     *     datos: list<array<string, mixed>>,
     *     total: int,
     *     mostrando: int,
     *     page: int,
     *     per_page: int,
     *     last_page: int,
     *     from: int,
     *     to: int
     * }
     */
    public static function obtenerEliminados(
        string $tipo = '',
        string $busqueda = '',
        string $fechaDesde = '',
        string $fechaHasta = '',
        int $page = 1,
        int $perPage = 10
    ): array {
        $tipoLimpio = trim($tipo);
        $modelosAConsultar = ($tipoLimpio !== '' && isset(self::MODELOS[$tipoLimpio]))
            ? [$tipoLimpio => self::MODELOS[$tipoLimpio]]
            : self::MODELOS;

        $desdeCarbon = self::parsearFecha($fechaDesde, true);
        $hastaCarbon = self::parsearFecha($fechaHasta, false);

        $registrosPorClase = [];
        $itemsCrudos = [];

        foreach ($modelosAConsultar as $clave => $meta) {
            /** @var class-string<Model> $modelClass */
            $modelClass = $meta['model'];

            $query = $modelClass::onlyTrashed();

            if ($desdeCarbon !== null) {
                $query->where('deleted_at', '>=', $desdeCarbon);
            }
            if ($hastaCarbon !== null) {
                $query->where('deleted_at', '<=', $hastaCarbon);
            }

            $rows = $query->orderByDesc('deleted_at')->get();

            foreach ($rows as $record) {
                $id = (int) $record->getKey();
                $registrosPorClase[$modelClass][] = $id;
                $itemsCrudos[] = [
                    'tipo' => $clave,
                    'meta' => $meta,
                    'record' => $record,
                    'id' => $id,
                ];
            }
        }

        $mapaEliminadores = self::resolverEliminadoresEnLote($registrosPorClase);

        $busquedaLimpia = trim($busqueda);
        $items = [];

        foreach ($itemsCrudos as $entry) {
            /** @var Model $record */
            $record = $entry['record'];
            $clave = $entry['tipo'];
            $meta = $entry['meta'];
            $id = $entry['id'];

            $nombre = self::obtenerNombreRegistro($record, $clave);
            $detalle = self::obtenerDetalleRegistro($record, $clave);
            $activityKey = $meta['model'] . ':' . $id;
            $eliminadoPor = $mapaEliminadores[$activityKey] ?? 'Sistema';
            $deletedAt = $record->getAttribute('deleted_at');
            $deletedAtCarbon = $deletedAt instanceof Carbon ? $deletedAt : ($deletedAt ? Carbon::parse($deletedAt) : null);

            if ($busquedaLimpia !== '') {
                $haystack = implode(' ', array_filter([
                    $nombre,
                    $detalle,
                    $meta['label'],
                    $meta['plural'],
                    $eliminadoPor,
                ]));

                if (mb_stripos($haystack, $busquedaLimpia, 0, 'UTF-8') === false) {
                    continue;
                }
            }

            $items[] = [
                'id' => $id,
                'tipo' => $clave,
                'tipo_label' => $meta['label'],
                'tipo_icon' => $meta['icon'],
                'nombre' => $nombre,
                'detalle' => $detalle,
                'eliminado_por' => $eliminadoPor,
                'fecha' => $deletedAtCarbon ? $deletedAtCarbon->format('d/m/Y H:i') : '—',
                'deleted_at' => $deletedAtCarbon?->toIso8601String(),
                'deleted_at_ts' => $deletedAtCarbon?->getTimestamp() ?? 0,
            ];
        }

        usort($items, static function (array $a, array $b): int {
            $cmp = ($b['deleted_at_ts'] ?? 0) <=> ($a['deleted_at_ts'] ?? 0);
            if ($cmp !== 0) {
                return $cmp;
            }

            return ($b['id'] ?? 0) <=> ($a['id'] ?? 0);
        });

        $total = count($items);
        $perPage = max(1, $perPage);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $currentPage = min(max(1, $page), $lastPage);
        $offset = ($currentPage - 1) * $perPage;
        $paged = array_values(array_slice($items, $offset, $perPage));

        return [
            'datos' => $paged,
            'total' => $total,
            'mostrando' => count($paged),
            'page' => $currentPage,
            'per_page' => $perPage,
            'last_page' => $lastPage,
            'from' => $total > 0 ? $offset + 1 : 0,
            'to' => $total > 0 ? $offset + count($paged) : 0,
        ];
    }

    /**
     * Conteo de registros eliminados por tipo de modelo en una única consulta SQL consolidada.
     *
     * @return array<string, int>
     */
    public static function contarPorTipo(): array
    {
        $selects = [];
        foreach (self::MODELOS as $clave => $meta) {
            $table = $meta['table'];
            $selects[] = "(SELECT COUNT(*) FROM `{$table}` WHERE deleted_at IS NOT NULL) AS `{$clave}`";
        }

        $row = (array) DB::selectOne('SELECT ' . implode(', ', $selects));

        $conteos = [];
        foreach (array_keys(self::MODELOS) as $clave) {
            $conteos[$clave] = (int) ($row[$clave] ?? 0);
        }

        return $conteos;
    }

    /**
     * Resumen estructurado por tipo para renderizar badges clicables en la UI.
     *
     * @return array{total: int, badges: list<array{tipo: string, label: string, singular: string, icon: string, count: int}>}
     */
    public static function resumenPorTipo(): array
    {
        $conteos = self::contarPorTipo();
        $badges = [];
        $total = 0;

        foreach (self::MODELOS as $clave => $meta) {
            $count = $conteos[$clave] ?? 0;
            $total += $count;
            $badges[] = [
                'tipo' => $clave,
                'label' => $meta['plural'],
                'singular' => $meta['label'],
                'icon' => $meta['icon'],
                'count' => $count,
            ];
        }

        return [
            'total' => $total,
            'badges' => $badges,
        ];
    }

    /**
     * Restaura un registro desde la papelera (deleted_at = null).
     */
    public static function restaurar(string $tipo, int $id): bool
    {
        $meta = self::resolverModelo($tipo);
        if ($meta === null) {
            return false;
        }

        /** @var class-string<Model> $modelClass */
        $modelClass = $meta['model'];
        $record = $modelClass::onlyTrashed()->find($id);
        if (! $record instanceof Model) {
            return false;
        }

        $nombre = self::obtenerNombreRegistro($record, $tipo);
        $restaurado = (bool) $record->restore();

        if ($restaurado) {
            activity()
                ->causedBy(auth()->user())
                ->performedOn($record)
                ->withProperties([
                    'tipo' => $tipo,
                    'modelo' => $modelClass,
                    'registro_id' => $id,
                    'nombre' => $nombre,
                ])
                ->event('restored')
                ->log("Registro restaurado desde papelera ({$meta['label']}): {$nombre}");

            SigemReportExporter::clearCache();
        }

        return $restaurado;
    }

    /**
     * Purga permanentemente un registro de la BD (forceDelete) validando dependencias
     * y registrando la operación irreversible en activity_log.
     */
    public static function purgar(string $tipo, int $id): bool
    {
        $meta = self::resolverModelo($tipo);
        if ($meta === null) {
            return false;
        }

        /** @var class-string<Model> $modelClass */
        $modelClass = $meta['model'];
        $record = $modelClass::onlyTrashed()->find($id);
        if (! $record instanceof Model) {
            return false;
        }

        $motivo = SafeDeleteService::verificarPurga($tipo, $id);
        if ($motivo !== null) {
            throw ValidationException::withMessages(['purgar' => [$motivo]]);
        }

        $nombre = self::obtenerNombreRegistro($record, $tipo);
        $purgado = (bool) $record->forceDelete();

        if ($purgado) {
            activity()
                ->causedBy(auth()->user())
                ->withProperties([
                    'tipo' => $tipo,
                    'modelo' => $modelClass,
                    'registro_id' => $id,
                    'nombre' => $nombre,
                ])
                ->event('force_deleted')
                ->log("Registro purgado permanentemente de papelera ({$meta['label']}): {$nombre}");

            SigemReportExporter::clearCache();
        }

        return $purgado;
    }

    public static function obtenerNombreRegistro(Model $record, string $tipo): string
    {
        if ($record instanceof Receptor) {
            $completo = trim($record->nombre_completo);
            if ($completo !== '') {
                return $completo;
            }
        }

        $meta = self::MODELOS[$tipo] ?? null;
        $col = $meta['nombre'] ?? 'nombre';
        $valor = trim((string) ($record->getAttribute($col) ?? ''));

        return $valor !== '' ? $valor : ('#' . $record->getKey());
    }

    private static function obtenerDetalleRegistro(Model $record, string $tipo): string
    {
        if ($record instanceof Inventario) {
            $partes = array_filter([
                $record->num_serie ? ('S/N: ' . $record->num_serie) : null,
                $record->estado ?: null,
            ]);

            return implode(' · ', $partes);
        }

        if ($record instanceof Proveedor && filled($record->rfc)) {
            return 'RFC: ' . $record->rfc;
        }

        if ($record instanceof Receptor && filled($record->cargo)) {
            return (string) $record->cargo;
        }

        if ($record instanceof Material && filled($record->descripcion)) {
            return mb_strimwidth((string) $record->descripcion, 0, 60, '…', 'UTF-8');
        }

        return '';
    }

    /**
     * Resuelve en lote quién eliminó cada registro consultando Spatie Activitylog (sin N+1).
     *
     * @param  array<class-string<Model>, list<int>>  $registrosPorClase
     * @return array<string, string>
     */
    private static function resolverEliminadoresEnLote(array $registrosPorClase): array
    {
        if ($registrosPorClase === []) {
            return [];
        }

        $activities = Activity::query()
            ->with('causer')
            ->where('event', 'deleted')
            ->where(function ($query) use ($registrosPorClase): void {
                foreach ($registrosPorClase as $modelClass => $ids) {
                    $idsUnicos = array_values(array_unique($ids));
                    if ($idsUnicos === []) {
                        continue;
                    }
                    $query->orWhere(function ($sub) use ($modelClass, $idsUnicos): void {
                        $sub->where('subject_type', $modelClass)
                            ->whereIn('subject_id', $idsUnicos);
                    });
                }
            })
            ->orderByDesc('id')
            ->get();

        $mapa = [];
        foreach ($activities as $activity) {
            $key = $activity->subject_type . ':' . $activity->subject_id;
            if (isset($mapa[$key])) {
                continue;
            }
            $causerName = trim((string) ($activity->causer?->name ?? ''));
            $mapa[$key] = $causerName !== '' ? $causerName : 'Sistema';
        }

        return $mapa;
    }

    private static function parsearFecha(string $fecha, bool $inicioDia): ?Carbon
    {
        $limpia = trim($fecha);
        if ($limpia === '') {
            return null;
        }

        try {
            $carbon = Carbon::parse($limpia);

            return $inicioDia ? $carbon->startOfDay() : $carbon->endOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
