<?php

namespace App\Support\Pdf;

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
        $detalle = $detalle ?? $solicitud->detalles->first();
        $inventario = $detalle?->inventario;
        $material = $inventario?->material ?? $detalle?->material;

        $bienEntrega = SigemPdfGenerator::unirNombre($material?->nombre, $inventario?->codigo) ?: '—';

        $receptor = $solicitud->receptor;
        $unidadOrganica = $receptor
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

        $tipoPropiedad = $inventario?->tipo_propiedad ?? 'Propio';

        $fecha = SigemPdfGenerator::formatearFechaPdf($solicitud->fecha_solicitud ?: $inventario?->fecha_asignacion);
        $hora = $solicitud->created_at
            ? $solicitud->created_at->format('H:i')
            : now()->format('H:i');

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

        return array_merge([
            'config' => $config,
            'bienEntrega' => $bienEntrega,
            'unidadOrganica' => $unidadOrganica,
            'departamento' => $departamento,
            'area' => $area,
            'tipoPropiedad' => $tipoPropiedad,
            'fecha' => $fecha,
            'hora' => $hora,
            'descripcion' => $descripcion,
            'marcaModeloSerie' => $marcaModeloSerie,
            'observaciones' => $observaciones,
            'nombreEntrega' => $nombreEntrega,
            'nombreRecepcion' => $unidadOrganica,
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
