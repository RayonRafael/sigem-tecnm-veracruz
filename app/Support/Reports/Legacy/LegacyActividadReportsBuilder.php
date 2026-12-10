<?php

namespace App\Support\Reports\Legacy;

use App\Enums\EstadoSolicitud;
use App\Models\Solicitud;
use App\Models\User;
use App\Support\SigemLegacyReportBuilder;
use Carbon\Carbon;
use Spatie\Activitylog\Models\Activity;

/**
 * Reportes principales legacy de Solicitudes de material y Movimientos recientes (COD-02).
 */
class LegacyActividadReportsBuilder
{
    public static function solicitudes(string $fecha, string $formato, array $filtros = []): array
    {
        $aplicarFiltrosSol = static function ($q) use ($filtros): void {
            $user = auth()->user();
            if ($user && ! $user->esAdmin()) {
                $q->where('solicitud.id_usuario', (int) $user->id);
            }

            if (! empty($filtros['estado'])) {
                $estadoNorm = EstadoSolicitud::normalize((string) $filtros['estado']);
                if ($estadoNorm !== null && EstadoSolicitud::tryFrom($estadoNorm) !== null) {
                    $q->where('estado', $estadoNorm);
                }
            }
            if (! empty($filtros['tipo']) && in_array((string) $filtros['tipo'], ['Asignacion Temporal', 'Asignacion Permanente', 'Renta Externa'], true)) {
                $q->where('tipo_movimiento', (string) $filtros['tipo']);
            }
            if (! empty($filtros['fecha_desde'])) {
                $q->where('fecha_solicitud', '>=', Carbon::parse($filtros['fecha_desde'])->startOfDay());
            }
            if (! empty($filtros['fecha_hasta'])) {
                $q->where('fecha_solicitud', '<=', Carbon::parse($filtros['fecha_hasta'])->endOfDay());
            }
            if (! empty($filtros['departamento_id'])) {
                $deptoId = (int) $filtros['departamento_id'];
                $q->whereHas('receptor.area', fn ($aq) => $aq->where('id_departamento', $deptoId));
            }
            if (! empty($filtros['search'])) {
                $term = trim((string) $filtros['search']);
                $q->where(function ($sub) use ($term): void {
                    $sub->where('tipo_movimiento', 'like', "%{$term}%")
                        ->orWhere('estado', 'like', "%{$term}%")
                        ->orWhere('observaciones', 'like', "%{$term}%")
                        ->orWhereHas('receptor', fn ($rq) => $rq->where('nombre', 'like', "%{$term}%")->orWhere('apellido_paterno', 'like', "%{$term}%"));
                });
            }
        };

        if ($formato === 'csv') {
            $solQ = Solicitud::with(['usuario', 'receptor.area.departamento'])->latest('fecha_solicitud');
            $aplicarFiltrosSol($solQ);
            $solicitudes = $solQ->get();
            $rows = [];
            foreach ($solicitudes as $s) {
                $rows[] = [
                    'folio' => 'FOLIO-' . str_pad((string) $s->id_solicitud, 5, '0', STR_PAD_LEFT),
                    'tipo' => (string) $s->tipo_movimiento,
                    'solicitante' => $s->usuario?->name ?? 'N/A',
                    'receptor' => $s->receptor?->nombre_completo ?? $s->receptor?->nombre ?? '—',
                    'area' => $s->receptor?->area?->nombre ?? 'Sin área',
                    'departamento' => $s->receptor?->area?->departamento?->nombre ?? 'Sin depto',
                    'fecha' => $s->fecha_solicitud ? $s->fecha_solicitud->format('d/m/Y') : '—',
                    'hora' => $s->created_at ? $s->created_at->format('H:i') : '—',
                    'estado' => (string) $s->estado,
                ];
            }

            return [
                'id' => 'solicitudes_tipo_estado',
                'emoji' => '📋',
                'titulo' => 'Solicitudes de material',
                'fecha' => $fecha,
                'headers' => ['Folio', 'Tipo Movimiento', 'Solicitante', 'Receptor', 'Área', 'Departamento', 'Fecha', 'Hora', 'Estado'],
                'rows' => $rows,
            ];
        }

        $statsQ = Solicitud::query();
        $aplicarFiltrosSol($statsQ);
        $stats = $statsQ
            ->selectRaw("
                tipo_movimiento,
                COUNT(*) as total,
                SUM(CASE WHEN estado = 'Pendiente' THEN 1 ELSE 0 END) as pendiente,
                SUM(CASE WHEN estado = 'Autorizado' THEN 1 ELSE 0 END) as autorizado,
                SUM(CASE WHEN estado = 'Completado' THEN 1 ELSE 0 END) as entregado,
                SUM(CASE WHEN estado IN ('Rechazado', 'Cancelado') THEN 1 ELSE 0 END) as rechazado
            ")
            ->groupBy('tipo_movimiento')
            ->get()
            ->keyBy('tipo_movimiento');

        // PK-16: Etiquetas alineadas al enum TipoSolicitud (sin Salida/Entrada/Traslado)
        $tiposMov = [
            'Asignación Permanente' => ['Asignacion Permanente'],
            'Asignación Temporal' => ['Asignacion Temporal'],
            'Renta Externa' => ['Renta Externa'],
        ];

        $rows = [];
        $clavesMapeadas = [];
        $agregarFilaSolicitud = static function (string $tipoVisual, int $pend, int $aut, int $ent, int $rech, int $tot) use (&$rows, $formato): void {
            if ($formato === 'xlsx') {
                $rows[] = [
                    'tipo' => $tipoVisual,
                    'pendiente' => $pend,
                    'autorizado' => $aut,
                    'entregado' => $ent,
                    'rechazado' => $rech,
                    'total' => $tot,
                ];

                return;
            }

            $rows[] = [
                'tipo' => '<strong>' . e($tipoVisual) . '</strong>',
                'pendiente' => SigemLegacyReportBuilder::renderBadgeConteo($pend, 'warn'),
                'autorizado' => SigemLegacyReportBuilder::renderBadgeConteo($aut, 'ok'),
                'entregado' => SigemLegacyReportBuilder::renderBadgeConteo($ent, 'info'),
                'rechazado' => SigemLegacyReportBuilder::renderBadgeConteo($rech, 'danger'),
                'total' => '<span class="sigem-td-folio">' . $tot . '</span>',
            ];
        };

        foreach ($tiposMov as $tipoVisual => $matchingKeys) {
            $pend = $aut = $ent = $rech = $tot = 0;

            foreach ($matchingKeys as $key) {
                $clavesMapeadas[] = $key;
                if ($st = $stats->get($key)) {
                    $pend += (int) $st->pendiente;
                    $aut += (int) $st->autorizado;
                    $ent += (int) $st->entregado;
                    $rech += (int) $st->rechazado;
                    $tot += (int) $st->total;
                }
            }

            if ($tot > 0) {
                $agregarFilaSolicitud($tipoVisual, $pend, $aut, $ent, $rech, $tot);
            }
        }

        foreach ($stats as $key => $st) {
            if (in_array($key, $clavesMapeadas, true) || (int) $st->total === 0) {
                continue;
            }
            $tipoVisual = trim((string) $key) !== '' ? (string) $key : 'Otro';
            $agregarFilaSolicitud($tipoVisual, (int) $st->pendiente, (int) $st->autorizado, (int) $st->entregado, (int) $st->rechazado, (int) $st->total);
        }

        return [
            'id' => 'solicitudes_tipo_estado',
            'emoji' => '📋',
            'titulo' => 'Solicitudes de material',
            'fecha' => $fecha,
            'headers' => ['Tipo', 'Pendiente', 'Autorizado', 'Entregado', 'Rechazado', 'Total'],
            'rows' => $rows,
        ];
    }

    public static function movimientos(string $fecha, string $formato, array $filtros = []): array
    {
        $actQ = Activity::with('causer')->latest();
        $user = auth()->user();
        if ($user && ! $user->esAdmin()) {
            $actQ->where('causer_id', (int) $user->id);
        }
        if (! empty($filtros['fecha_desde'])) {
            $actQ->where('created_at', '>=', Carbon::parse($filtros['fecha_desde'])->startOfDay());
        }
        if (! empty($filtros['fecha_hasta'])) {
            $actQ->where('created_at', '<=', Carbon::parse($filtros['fecha_hasta'])->endOfDay());
        }
        if (! empty($filtros['estado'])) {
            $actQ->where('event', trim((string) $filtros['estado']));
        }
        if (! empty($filtros['usuario_id']) && is_numeric($filtros['usuario_id'])) {
            $actQ->where('causer_id', (int) $filtros['usuario_id']);
        }
        if (! empty($filtros['search'])) {
            $term = trim((string) $filtros['search']);
            $actQ->where(function ($q) use ($term): void {
                $q->where('description', 'like', "%{$term}%")
                    ->orWhere('event', 'like', "%{$term}%")
                    ->orWhere('subject_type', 'like', "%{$term}%")
                    ->orWhereHasMorph('causer', [User::class], fn ($uq) => $uq->where('name', 'like', "%{$term}%"));
            });
        }
        $activities = $actQ->limit(50)->get();
        $rows = [];

        if ($formato === 'csv') {
            foreach ($activities as $a) {
                $detalleRaw = $a->description ?? 'Sin detalles';
                $rows[] = [
                    'fecha' => $a->created_at ? $a->created_at->format('d/m/Y') : '—',
                    'hora' => $a->created_at ? $a->created_at->format('H:i') : '—',
                    'usuario' => $a->causer?->name ?? 'Sistema',
                    'accion' => SigemLegacyReportBuilder::traducirEvento($a->event ?? $a->description ?? 'evento'),
                    'modulo' => class_basename($a->subject_type ?? 'Sistema'),
                    'descripcion' => self::traducirDetalleEvento($detalleRaw),
                ];
            }

            return [
                'id' => 'movimientos_recientes',
                'emoji' => '📝',
                'titulo' => 'Movimientos SS',
                'fecha' => $fecha,
                'headers' => ['Fecha', 'Hora', 'Usuario', 'Acción', 'Módulo', 'Descripción'],
                'rows' => $rows,
            ];
        }

        foreach ($activities as $a) {
            $fFecha = $a->created_at ? $a->created_at->format('d/m/Y') : '—';
            $fHora = $a->created_at ? $a->created_at->format('H:i') : '—';
            $usuario = $a->causer?->name ?? 'Sistema';
            $accion = SigemLegacyReportBuilder::traducirEvento($a->event ?? $a->description ?? 'Actividad');
            $detalle = self::traducirDetalleEvento($a->description ?? 'Sin detalle adicional');

            if ($formato === 'xlsx') {
                $rows[] = [
                    'fecha' => $fFecha,
                    'hora' => $fHora,
                    'usuario' => $usuario,
                    'accion' => $accion,
                    'detalle' => $detalle,
                ];
            } else {
                $rows[] = [
                    'fecha' => '<span class="sigem-td-folio">' . e($fFecha) . '</span>',
                    'hora' => '<span class="sigem-td-folio">' . e($fHora) . '</span>',
                    'usuario' => '<strong>' . e($usuario) . '</strong>',
                    'accion' => SigemLegacyReportBuilder::renderBadgeAccion($accion),
                    'detalle' => e($detalle),
                ];
            }
        }

        return [
            'id' => 'movimientos_recientes',
            'emoji' => '📝',
            'titulo' => 'Movimientos SS',
            'fecha' => $fecha,
            'headers' => ['Fecha', 'Hora', 'Usuario', 'Acción', 'Detalle'],
            'rows' => $rows,
        ];
    }

    protected static function traducirDetalleEvento(string $detalle): string
    {
        $clave = mb_strtolower(trim($detalle), 'UTF-8');

        return match ($clave) {
            'created' => 'creado',
            'updated' => 'editado',
            'deleted' => 'eliminado',
            'restored' => 'restaurado',
            'force_deleted', 'forcedeleted' => 'eliminado definitivamente',
            default => $detalle,
        };
    }
}
