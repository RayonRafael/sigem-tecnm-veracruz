<?php

namespace App\Support\Pdf;

use App\Enums\TipoSolicitud;
use App\Models\DetalleSolicitud;
use App\Models\Solicitud;
use App\Support\SigemPdfGenerator;
use Barryvdh\DomPDF\PDF;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Genera el Formato 1: Acta de Entrega de Equipo/Bien.
 */
class PdfActaGenerator
{
    public static function datosActaEntrega(Solicitud $solicitud, ?DetalleSolicitud $detalle = null): array
    {
        // FN-17: Solo permitir Acta de Entrega para solicitudes Autorizadas o Completadas
        if (! in_array($solicitud->estado, ['Autorizado', 'Completado'], true)) {
            throw new \RuntimeException(
                'Solo se puede generar el Acta de Entrega para solicitudes Autorizadas o Completadas.'
            );
        }

        $solicitud->loadMissing([
            'receptor.area.departamento',
            'usuario',
            'autorizadoPor',
            'detalles.inventario.material.marca',
            'detalles.inventario.area.departamento',
            'detalles.inventario.departamento',
            'detalles.material.marca',
        ]);

        $config = SigemPdfGenerator::datosInstitucionales();
        $detallesColeccion = $detalle !== null ? collect([$detalle]) : $solicitud->detalles;
        $primerDetalle = $detallesColeccion->first();
        $inventario = $primerDetalle?->inventario;
        $material = $inventario?->material ?? $primerDetalle?->material;

        // PDF-02: Folio oficial del acta y tipo de asignación legible
        $folio = 'ACT-' . str_pad((string) $solicitud->id_solicitud, 5, '0', STR_PAD_LEFT);
        $tipoNormalizado = TipoSolicitud::normalize($solicitud->tipo_movimiento);
        $tipoSolicitud = match ($tipoNormalizado) {
            TipoSolicitud::AsignacionPermanente->value => 'Asignación Permanente',
            TipoSolicitud::AsignacionTemporal->value => 'Asignación Temporal',
            TipoSolicitud::RentaExterna->value => 'Renta Externa',
            default => $solicitud->tipo_movimiento ?: '—',
        };

        $bienEntrega = SigemPdfGenerator::unirNombre($material?->nombre, $inventario?->codigo) ?: '—';

        $receptor = $solicitud->receptor;
        $receptorNombre = $receptor
            ? (SigemPdfGenerator::unirNombre($receptor->nombre, $receptor->apellido_paterno, $receptor->apellido_materno) ?: '—')
            : '—';

        $departamento = $inventario?->departamento?->nombre
            ?? $inventario?->area?->departamento?->nombre
            ?? $receptor?->area?->departamento?->nombre
            ?? $receptor?->departamento
            ?? '—';

        $area = $inventario?->area?->nombre
            ?? $receptor?->area?->nombre
            ?? '—';

        // PDF-13: Unidad Orgánica refleja Departamento / Área (no el nombre de la persona)
        $unidadOrganica = ($departamento !== '—' && $area !== '—' && $departamento !== $area)
            ? "{$departamento} / {$area}"
            : ($departamento !== '—' ? $departamento : $area);

        $tipoPropiedad = $inventario?->tipo_propiedad ?? 'Propio';

        // PDF-02: Fecha de entrega prioriza fecha_autorizacion (determinista al reimprimir)
        $fechaBase = $solicitud->fecha_autorizacion ?: ($solicitud->fecha_solicitud ?: $inventario?->fecha_asignacion);
        $fecha = SigemPdfGenerator::formatearFechaPdf($fechaBase);
        $fechaEntrega = $fecha;
        $hora = $solicitud->created_at
            ? $solicitud->created_at->format('H:i')
            : now()->format('H:i');

        $fechaDevolucionEstimada = null;
        if ($tipoNormalizado === TipoSolicitud::AsignacionTemporal->value && $solicitud->fecha_devolucion_estimada) {
            $fechaDevolucionEstimada = SigemPdfGenerator::formatearFechaPdf($solicitud->fecha_devolucion_estimada);
        }

        // PDF-02: Construir lista completa de ítems con cantidad real
        $items = $detallesColeccion->map(function (DetalleSolicitud $det): array {
            $inv = $det->inventario;
            $mat = $inv?->material ?? $det->material;
            $marcaItem = $mat?->marca?->nombre
                ?? (is_array($inv?->especificaciones) ? ($inv->especificaciones['marca'] ?? null) : null)
                ?? '—';

            return [
                'cantidad' => max(1, (int) ($det->cantidad ?? 1)),
                'nombre' => $mat?->nombre ?: ($inv?->subtipo ?: '—'),
                'marca' => $marcaItem,
                'modelo' => $inv?->modelo ?: ($mat?->modelo ?: '—'),
                'num_serie' => $inv?->num_serie ?: 'S/N',
                'codigo' => $inv?->codigo ?: '—',
            ];
        })->values()->all();

        $cantidadTotal = collect($items)->sum('cantidad');

        $descripcion = collect([
            $inventario?->especificacion_texto,
            $material?->descripcion,
            $inventario?->subtipo,
        ])->first(fn ($valor) => filled($valor)) ?? '—';

        $marca = $material?->marca?->nombre
            ?? (is_array($inventario?->especificaciones) ? ($inventario->especificaciones['marca'] ?? null) : null);
        $modelo = $inventario?->modelo ?: $material?->modelo;
        $numSerie = $inventario?->num_serie ?: 'S/N';
        $marcaModeloSerie = SigemPdfGenerator::unirNombre($marca, $modelo, $numSerie) ?: '—';

        $observaciones = collect([
            $solicitud->observaciones,
            $inventario?->observaciones_generales,
        ])->first(fn ($valor) => filled($valor)) ?? '—';

        // FN-17: Priorizar al usuario que autorizó la entrega sobre el usuario logueado actual
        $usuarioEntrega = $solicitud->autorizadoPor ?? $solicitud->usuario ?? auth()->user();
        $nombreEntrega = $usuarioEntrega
            ? (SigemPdfGenerator::unirNombre($usuarioEntrega->name, $usuarioEntrega->apellido_paterno, $usuarioEntrega->apellido_materno) ?: '—')
            : '—';

        $solicitanteNombre = $solicitud->usuario
            ? (SigemPdfGenerator::unirNombre($solicitud->usuario->name, $solicitud->usuario->apellido_paterno, $solicitud->usuario->apellido_materno) ?: '—')
            : '—';

        $jefeCentroComputo = filled($config['centro_computo']['jefe'] ?? null)
            ? (string) $config['centro_computo']['jefe']
            : 'Jefe del Departamento de Centro de Cómputo';

        return array_merge([
            'config' => $config,
            'folio' => $folio,
            'tipoSolicitud' => $tipoSolicitud,
            'fechaEntrega' => $fechaEntrega,
            'fechaDevolucionEstimada' => $fechaDevolucionEstimada,
            'items' => $items,
            'cantidadTotal' => $cantidadTotal,
            'bienEntrega' => $bienEntrega,
            'unidadOrganica' => $unidadOrganica,
            'areaDestino' => $area,
            'deptoDestino' => $departamento,
            'departamento' => $departamento,
            'area' => $area,
            'receptorNombre' => $receptorNombre,
            'solicitanteNombre' => $solicitanteNombre,
            'tipoPropiedad' => $tipoPropiedad,
            'fecha' => $fecha,
            'hora' => $hora,
            'descripcion' => $descripcion,
            'marcaModeloSerie' => $marcaModeloSerie,
            'observaciones' => $observaciones,
            'nombreEntrega' => $nombreEntrega,
            'nombreRecepcion' => $receptorNombre,
            'jefeCentroComputo' => $jefeCentroComputo,
        ], SigemPdfGenerator::logosInstitucionales($config));
    }

    public static function generarActaEntrega(Solicitud $solicitud, ?DetalleSolicitud $detalle = null): PDF
    {
        return SigemPdfGenerator::crearPdf('pdf.formato-entrega', self::datosActaEntrega($solicitud, $detalle));
    }

    public static function descargarActaEntrega(Solicitud $solicitud, ?DetalleSolicitud $detalle = null): StreamedResponse
    {
        $pdf = self::generarActaEntrega($solicitud, $detalle);

        return SigemPdfGenerator::descargarPdf($pdf, 'acta-entrega-' . $solicitud->id_solicitud . '.pdf');
    }
}
