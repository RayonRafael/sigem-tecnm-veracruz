<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Departamento;
use App\Models\Inventario;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Proveedor;
use App\Models\Receptor;
use App\Models\Salon;
use App\Models\TipoMaterial;
use App\Models\TipoReceptor;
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
        'salon' => [
            'model' => Salon::class,
            'table' => 'salones',
            'label' => 'Aula',
            'plural' => 'Aulas',
            'nombre' => 'nombre',
            'icon' => '🏫',
        ],
        'tipo_receptor' => [
            'model' => TipoReceptor::class,
            'table' => 'tipo_receptor',
            'label' => 'Tipo de receptor',
            'plural' => 'Tipos de receptor',
            'nombre' => 'nombre',
            'icon' => '🪪',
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
     * Restaura un registro desde la papelera (deleted_at = null)
     * validando que sus padres sigan activos y sin colisiones unique (FN-10).
     */
    public static function restaurar(string $tipo, int $id): bool
    {
        $meta = self::resolverModelo($tipo);
        if ($meta === null) {
            return false;
        }

        /** @var class-string<Model> $modelClass */
        $modelClass = $meta['model'];

        return DB::transaction(function () use ($modelClass, $tipo, $id, $meta): bool {
            $record = $modelClass::onlyTrashed()->lockForUpdate()->find($id);
            if (! $record instanceof Model) {
                return false;
            }

            // FN-10 (1): Validar que todos los padres directos existan y estén activos
            self::validarPadresActivos($record);

            // FN-10 (2): Validar que no haya colisiones unique contra registros activos
            self::validarColisionUnique($record);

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
        });
    }

    /**
     * Verifica que los modelos padre referenciados por el registro estén activos (no en Papelera).
     */
    private static function validarPadresActivos(Model $registro): void
    {
        $padresPorModelo = [
            Area::class => [
                ['campo' => 'id_departamento', 'modelo' => Departamento::class, 'etiqueta' => 'Departamento'],
            ],
            Material::class => [
                ['campo' => 'id_marca', 'modelo' => MarcaMaterial::class, 'etiqueta' => 'Marca'],
                ['campo' => 'id_tipodematerial', 'modelo' => TipoMaterial::class, 'etiqueta' => 'Tipo de material'],
                ['campo' => 'id_unidad', 'modelo' => UnidadMedida::class, 'etiqueta' => 'Unidad de medida'],
            ],
            Inventario::class => [
                ['campo' => 'id_producto', 'modelo' => Material::class, 'etiqueta' => 'Material'],
                ['campo' => 'departamento_id', 'modelo' => Departamento::class, 'etiqueta' => 'Departamento'],
                ['campo' => 'area_id', 'modelo' => Area::class, 'etiqueta' => 'Área'],
                ['campo' => 'salon_id', 'modelo' => Salon::class, 'etiqueta' => 'Salón'],
            ],
            Receptor::class => [
                ['campo' => 'id_area', 'modelo' => Area::class, 'etiqueta' => 'Área'],
                ['campo' => 'id_tipo_receptor', 'modelo' => TipoReceptor::class, 'etiqueta' => 'Tipo de receptor'],
            ],
            Salon::class => [
                ['campo' => 'area_id', 'modelo' => Area::class, 'etiqueta' => 'Área'],
            ],
        ];

        $padres = $padresPorModelo[get_class($registro)] ?? [];
        foreach ($padres as $def) {
            $valor = $registro->getAttribute($def['campo']);
            if ($valor === null || $valor === '') {
                continue;
            }

            /** @var class-string<Model> $padreClass */
            $padreClass = $def['modelo'];
            $padreActivo = $padreClass::whereKey($valor)->whereNull('deleted_at')->exists();

            if (! $padreActivo) {
                throw ValidationException::withMessages([
                    'restaurar' => [
                        "No se puede restaurar: su {$def['etiqueta']} (#{$valor}) está en la Papelera o fue eliminado. Restáuralo primero.",
                    ],
                ]);
            }
        }
    }

    /**
     * Verifica que restaurar el registro no genere colisiones unique con registros activos (FN-10).
     */
    private static function validarColisionUnique(Model $registro): void
    {
        if ($registro instanceof Inventario) {
            if (filled($registro->ip_address)) {
                $conflicto = Inventario::where('ip_address', $registro->ip_address)
                    ->whereNull('deleted_at')
                    ->where('id_inventario', '!=', $registro->id_inventario)
                    ->exists();
                if ($conflicto) {
                    throw ValidationException::withMessages([
                        'ip_address' => ["Ya existe un equipo activo con la IP {$registro->ip_address}."],
                    ]);
                }
            }

            if (filled($registro->mac_address)) {
                $conflicto = Inventario::where('mac_address', $registro->mac_address)
                    ->whereNull('deleted_at')
                    ->where('id_inventario', '!=', $registro->id_inventario)
                    ->exists();
                if ($conflicto) {
                    throw ValidationException::withMessages([
                        'mac_address' => ["Ya existe un equipo activo con la MAC {$registro->mac_address}."],
                    ]);
                }
            }

            if (filled($registro->num_serie)) {
                $conflicto = Inventario::where('num_serie', $registro->num_serie)
                    ->whereNull('deleted_at')
                    ->where('id_inventario', '!=', $registro->id_inventario)
                    ->exists();
                if ($conflicto) {
                    throw ValidationException::withMessages([
                        'num_serie' => ["Ya existe un equipo activo con el número de serie {$registro->num_serie}."],
                    ]);
                }
            }

            if (filled($registro->codigo)) {
                $conflicto = Inventario::where('codigo', $registro->codigo)
                    ->whereNull('deleted_at')
                    ->where('id_inventario', '!=', $registro->id_inventario)
                    ->exists();
                if ($conflicto) {
                    throw ValidationException::withMessages([
                        'codigo' => ["Ya existe un equipo activo con el código {$registro->codigo}."],
                    ]);
                }
            }

            return;
        }

        if ($registro instanceof Receptor) {
            if (filled($registro->email)) {
                $conflicto = Receptor::where('email', $registro->email)
                    ->whereNull('deleted_at')
                    ->where('id_receptor', '!=', $registro->id_receptor)
                    ->exists();
                if ($conflicto) {
                    throw ValidationException::withMessages([
                        'email' => ["Ya existe un receptor activo con el correo {$registro->email}."],
                    ]);
                }
            }

            if (filled($registro->num_control)) {
                $conflicto = Receptor::where('num_control', $registro->num_control)
                    ->whereNull('deleted_at')
                    ->where('id_receptor', '!=', $registro->id_receptor)
                    ->exists();
                if ($conflicto) {
                    throw ValidationException::withMessages([
                        'num_control' => ["Ya existe un receptor activo con el número de control {$registro->num_control}."],
                    ]);
                }
            }

            return;
        }

        if ($registro instanceof Proveedor && filled($registro->rfc)) {
            $conflicto = Proveedor::where('rfc', $registro->rfc)
                ->whereNull('deleted_at')
                ->where('id_proveedor', '!=', $registro->id_proveedor)
                ->exists();
            if ($conflicto) {
                throw ValidationException::withMessages([
                    'rfc' => ["Ya existe un proveedor activo con el RFC {$registro->rfc}."],
                ]);
            }

            return;
        }

        if ($registro instanceof UnidadMedida && filled($registro->nombre)) {
            $conflicto = UnidadMedida::where('nombre', $registro->nombre)
                ->whereNull('deleted_at')
                ->where('id_unidad', '!=', $registro->id_unidad)
                ->exists();
            if ($conflicto) {
                throw ValidationException::withMessages([
                    'nombre' => ["Ya existe una unidad de medida activa llamada \"{$registro->nombre}\"."],
                ]);
            }

            return;
        }

        if ($registro instanceof TipoReceptor && filled($registro->nombre)) {
            $conflicto = TipoReceptor::where('nombre', $registro->nombre)
                ->whereNull('deleted_at')
                ->where('id_tipo_receptor', '!=', $registro->id_tipo_receptor)
                ->exists();
            if ($conflicto) {
                throw ValidationException::withMessages([
                    'nombre' => ["Ya existe un tipo de receptor activo llamado \"{$registro->nombre}\"."],
                ]);
            }

            return;
        }

        if ($registro instanceof Area && filled($registro->nombre)) {
            $conflicto = Area::where('nombre', $registro->nombre)
                ->where('id_departamento', $registro->id_departamento)
                ->whereNull('deleted_at')
                ->where('id_area', '!=', $registro->id_area)
                ->exists();
            if ($conflicto) {
                throw ValidationException::withMessages([
                    'nombre' => ["Ya existe un área activa llamada \"{$registro->nombre}\" en ese departamento."],
                ]);
            }
        }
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

        if ($record instanceof Salon && $record->area) {
            return 'Área: ' . $record->area->nombre;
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
