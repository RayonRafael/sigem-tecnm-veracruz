<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id_producto
 * @property string $nombre
 * @property string|null $descripcion
 * @property string|null $modelo
 * @property int|null $id_unidad
 * @property int|null $id_marca
 * @property int|null $id_tipodematerial
 * @property bool $requiere_control_individual
 * @property int|null $stock_minimo
 */
class Material extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['nombre', 'stock_minimo', 'id_marca', 'id_tipodematerial', 'id_unidad', 'requiere_control_individual'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(function (string $eventName) {
                $acciones = [
                    'created' => 'creado',
                    'updated' => 'actualizado',
                    'deleted' => 'eliminado',
                ];

                return $acciones[$eventName] ?? $eventName;
            });
    }

    protected $table = 'material';

    protected $primaryKey = 'id_producto';

    protected $fillable = [
        'nombre', 'descripcion', 'modelo',
        'id_unidad', 'id_marca', 'id_tipodematerial',
        'requiere_control_individual', 'stock_minimo',
    ];

    protected $casts = [
        'requiere_control_individual' => 'boolean',
        'stock_minimo' => 'integer',
    ];

    // RELACIONES: Pertenece a una unidad, marca y tipo (con withTrashed para preservar historial BD-04)
    public function unidad()
    {
        return $this->belongsTo(UnidadMedida::class, 'id_unidad', 'id_unidad')->withTrashed();
    }

    public function marca()
    {
        return $this->belongsTo(MarcaMaterial::class, 'id_marca', 'id_marca')->withTrashed();
    }

    public function tipo()
    {
        return $this->belongsTo(TipoMaterial::class, 'id_tipodematerial', 'id_tipodematerial')->withTrashed();
    }

    // RELACIONES: Un material tiene muchos inventarios y detalles de solicitud
    public function inventarios()
    {
        return $this->hasMany(Inventario::class, 'id_producto', 'id_producto');
    }

    public function detallesSolicitud()
    {
        return $this->hasMany(DetalleSolicitud::class, 'id_producto', 'id_producto');
    }

    /**
     * SQL (correlacionado con la tabla `material`) que calcula el stock derivado SIN recortar a 0.
     *
     *   stock = piezas de inventario del material que estan 'Disponible', con estado_registro
     *           'Aprobado' y no eliminadas (soft delete)
     *         - unidades comprometidas en solicitudes vigentes (FN-02 / FN-15):
     *             * 'Asignacion Permanente' en estado 'Autorizado' o 'Completado' (salió definitivamente)
     *             * 'Asignacion Temporal' SOLO en estado 'Autorizado' ('Completado' = devuelto, no descuenta)
     *             * 'Renta Externa' no descuenta stock del almacén
     *           que aun no salen fisicamente del conteo anterior:
     *             * detalles SIN id_inventario (se comprometen por cantidad), y
     *             * detalles CON id_inventario cuya pieza sigue 'Disponible' y aprobada
     *               (si la pieza ya cambio de estado, deja de contar en el primer termino,
     *               por lo que NO se resta otra vez: evita doble descuento).
     *
     * Al ser derivado, cancelar/rechazar/borrar una solicitud o editar cantidades se refleja solo.
     */
    public static function stockDerivadoSql(): string
    {
        return "(
            (SELECT COUNT(*) FROM inventario i
                WHERE i.id_producto = material.id_producto
                  AND i.estado = 'Disponible'
                  AND i.estado_registro = 'Aprobado'
                  AND i.deleted_at IS NULL)
            -
            (SELECT COALESCE(SUM(d.cantidad), 0) FROM detalle_solicitud d
                INNER JOIN solicitud s ON s.id_solicitud = d.id_solicitud
                LEFT JOIN inventario di ON di.id_inventario = d.id_inventario
                WHERE d.id_producto = material.id_producto
                  AND (
                        (s.tipo_movimiento = 'Asignacion Permanente' AND s.estado IN ('Autorizado', 'Completado'))
                        OR
                        (s.tipo_movimiento = 'Asignacion Temporal' AND s.estado = 'Autorizado')
                  )
                  AND (d.id_inventario IS NULL
                       OR (di.estado = 'Disponible'
                           AND di.estado_registro = 'Aprobado'
                           AND di.deleted_at IS NULL)))
        )";
    }

    /**
     * Calcula el stock derivado directamente en BD (sin usar valor precargado en memoria).
     * Ideal dentro de transacciones con lockForUpdate().
     */
    public function calcularStockActual(): int
    {
        $id = $this->getKey();
        if (! $id) {
            return 0;
        }

        $row = DB::selectOne(
            'SELECT '.self::stockDerivadoSql().' AS stock FROM material WHERE material.id_producto = ?',
            [$id]
        );

        return max(0, (int) ($row->stock ?? 0));
    }

    /**
     * Stock derivado (la columna material.stock_actual queda obsoleta y se ignora).
     * Nunca devuelve negativo. Nota: calcula una consulta por instancia.
     */
    protected function stockActual(): Attribute
    {
        return Attribute::make(
            get: function ($value, array $attributes) {
                if (array_key_exists('stock_derivado', $attributes)) {
                    return max(0, (int) $attributes['stock_derivado']);
                }

                $id = $attributes[$this->primaryKey] ?? null;
                if (! $id) {
                    return 0;
                }

                $row = DB::selectOne(
                    'SELECT '.self::stockDerivadoSql().' AS stock FROM material WHERE material.id_producto = ?',
                    [$id]
                );

                return max(0, (int) ($row->stock ?? 0));
            },
        );
    }

    // Scopes
    public function nombreFormateado(): string
    {
        $marca = trim((string) ($this->marca?->nombre ?? ''));
        $stock = $this->stock_actual;
        $marcaStr = $marca !== '' ? " · {$marca}" : '';

        return "{$this->nombre}{$marcaStr} · Disponible: {$stock}";
    }

    public function scopeWithStockDerivado($query)
    {
        return $query->selectRaw('material.*, '.self::stockDerivadoSql().' AS stock_derivado');
    }

    public function scopeStockBajo($query)
    {
        // LEFT JOIN agregado por id_producto (elimina subqueries correlacionadas O(N) por fila).
        $invSub = DB::table('inventario')
            ->selectRaw('id_producto AS inv_producto_id, COUNT(*) AS inv_disponible')
            ->where('estado', 'Disponible')
            ->where('estado_registro', 'Aprobado')
            ->whereNull('deleted_at')
            ->groupBy('id_producto');

        $solSub = DB::table('detalle_solicitud as d')
            ->join('solicitud as s', 's.id_solicitud', '=', 'd.id_solicitud')
            ->leftJoin('inventario as di', 'di.id_inventario', '=', 'd.id_inventario')
            ->selectRaw('d.id_producto AS sol_producto_id, COALESCE(SUM(d.cantidad), 0) AS sol_comprometido')
            ->where(function ($q) {
                $q->where(function ($qPerm) {
                    $qPerm->where('s.tipo_movimiento', 'Asignacion Permanente')
                        ->whereIn('s.estado', ['Autorizado', 'Completado']);
                })->orWhere(function ($qTemp) {
                    $qTemp->where('s.tipo_movimiento', 'Asignacion Temporal')
                        ->where('s.estado', 'Autorizado');
                });
            })
            ->where(function ($q) {
                $q->whereNull('d.id_inventario')
                    ->orWhere(function ($q2) {
                        $q2->where('di.estado', 'Disponible')
                            ->where('di.estado_registro', 'Aprobado')
                            ->whereNull('di.deleted_at');
                    });
            })
            ->groupBy('d.id_producto');

        $fnMax = DB::connection()->getDriverName() === 'sqlite' ? 'MAX' : 'GREATEST';

        return $query
            ->leftJoinSub($invSub, 'sigem_inv_stock', 'sigem_inv_stock.inv_producto_id', '=', 'material.id_producto')
            ->leftJoinSub($solSub, 'sigem_sol_stock', 'sigem_sol_stock.sol_producto_id', '=', 'material.id_producto')
            ->whereRaw("{$fnMax}(0, COALESCE(sigem_inv_stock.inv_disponible, 0) - COALESCE(sigem_sol_stock.sol_comprometido, 0)) < material.stock_minimo");
    }
}
