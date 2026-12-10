<?php

namespace App\Support\Pdf;

use App\Enums\EstadoMantenimiento;
use App\Models\Mantenimiento;
use App\Support\SigemPdfGenerator;
use Barryvdh\DomPDF\PDF;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Genera Formatos 2 (Orden de Trabajo) y 3 (Lista de Verificación) de Mantenimiento.
 */
class PdfFormatoGenerator
{
    public static function datosOrdenTrabajo(Mantenimiento $mantenimiento): array
    {
        $mantenimiento->loadMissing(['inventario.departamento', 'inventario.area.departamento', 'usuarioSolicita']);

        $config = SigemPdfGenerator::datosInstitucionales();

        $departamento = $mantenimiento->inventario?->departamento?->nombre
            ?? $mantenimiento->inventario?->area?->departamento?->nombre
            ?? $mantenimiento->inventario?->area?->nombre
            ?? '—';

        $solicitante = '';
        if ($mantenimiento->usuarioSolicita) {
            $solicitante = SigemPdfGenerator::unirNombre(
                $mantenimiento->usuarioSolicita->name,
                $mantenimiento->usuarioSolicita->apellido_paterno,
                $mantenimiento->usuarioSolicita->apellido_materno
            );
        }
        if ($solicitante === '' && $mantenimiento->inventario?->departamento?->encargado) {
            $solicitante = $mantenimiento->inventario->departamento->encargado;
        }

        return array_merge([
            'config' => $config,
            'departamento' => $departamento,
            'area' => $mantenimiento->inventario?->area?->nombre ?? '—',
            'receptor' => $mantenimiento->inventario?->receptor_nombre ?: '—',
            'solicitante' => $solicitante,
            'fecha' => SigemPdfGenerator::formatearFechaPdf($mantenimiento->fecha_solicitud),
            'hora' => $mantenimiento->created_at ? $mantenimiento->created_at->format('H:i') : now()->format('H:i'),
            'tipoPropiedad' => $mantenimiento->inventario?->tipo_propiedad ?? 'Propio',
            'descripcion_falla' => $mantenimiento->descripcion_falla ?: '—',
        ], SigemPdfGenerator::logosInstitucionales($config));
    }

    public static function generarOrdenTrabajo(Mantenimiento $mantenimiento): PDF
    {
        return SigemPdfGenerator::crearPdf('pdf.formato-orden-trabajo', self::datosOrdenTrabajo($mantenimiento));
    }

    public static function descargarOrdenTrabajo(Mantenimiento $mantenimiento): StreamedResponse
    {
        $pdf = self::generarOrdenTrabajo($mantenimiento);

        return SigemPdfGenerator::descargarPdf($pdf, 'orden-trabajo-' . $mantenimiento->id_mantenimiento . '.pdf');
    }

    public static function datosListaVerificacion(Mantenimiento $mantenimiento): array
    {
        // FN-17: Bloquear Lista de Verificación de mantenimientos cancelados
        if ($mantenimiento->estado === EstadoMantenimiento::Cancelado->value) {
            throw new \RuntimeException(
                'No se puede generar la Lista de Verificación de un mantenimiento cancelado.'
            );
        }

        $mantenimiento->loadMissing(['inventario.area.departamento', 'inventario.departamento']);

        $config = SigemPdfGenerator::datosInstitucionales();

        $jefeCentroComputo = filled($config['centro_computo']['jefe'] ?? null)
            ? $config['centro_computo']['jefe']
            : '—';

        $subdireccion = filled($config['subdireccion']['nombre'] ?? null)
            ? $config['subdireccion']['nombre']
            : '—';

        $jefeSubdireccion = filled($config['subdireccion']['responsable'] ?? null)
            ? $config['subdireccion']['responsable']
            : '—';

        $fecha = SigemPdfGenerator::formatearFechaPdf($mantenimiento->fecha_fin ?: $mantenimiento->fecha_solicitud);
        $hora = $mantenimiento->created_at ? $mantenimiento->created_at->format('H:i') : now()->format('H:i');

        $espacioRevisado = filled($mantenimiento->inventario?->area?->nombre)
            ? $mantenimiento->inventario->area->nombre
            : 'Mantenimiento y Equipo';

        $departamento = $mantenimiento->inventario?->departamento?->nombre
            ?? $mantenimiento->inventario?->area?->departamento?->nombre
            ?? '—';

        $receptor = $mantenimiento->inventario?->receptor_nombre ?: '—';
        $tipoPropiedad = $mantenimiento->inventario?->tipo_propiedad ?? 'Propio';

        $hallazgo = collect([
            $mantenimiento->descripcion_trabajo,
            $mantenimiento->observaciones,
            $mantenimiento->descripcion_falla,
        ])->first(fn ($valor) => filled($valor)) ?? '—';

        $atendidoSi = $mantenimiento->estado === 'Completado';

        $nombreTecnico = filled($mantenimiento->nombre_tecnico)
            ? $mantenimiento->nombre_tecnico
            : '—';

        return array_merge([
            'config' => $config,
            'jefeCentroComputo' => $jefeCentroComputo,
            'subdireccion' => $subdireccion,
            'jefeSubdireccion' => $jefeSubdireccion,
            'fecha' => $fecha,
            'hora' => $hora,
            'espacioRevisado' => $espacioRevisado,
            'departamento' => $departamento,
            'receptor' => $receptor,
            'tipoPropiedad' => $tipoPropiedad,
            'hallazgo' => $hallazgo,
            'atendidoSi' => $atendidoSi,
            'nombreTecnico' => $nombreTecnico,
        ], SigemPdfGenerator::logosInstitucionales($config));
    }

    public static function generarListaVerificacion(Mantenimiento $mantenimiento): PDF
    {
        return SigemPdfGenerator::crearPdf('pdf.formato-lista-verificacion', self::datosListaVerificacion($mantenimiento));
    }

    public static function descargarListaVerificacion(Mantenimiento $mantenimiento): StreamedResponse
    {
        $pdf = self::generarListaVerificacion($mantenimiento);

        return SigemPdfGenerator::descargarPdf($pdf, 'lista-verificacion-' . $mantenimiento->id_mantenimiento . '.pdf');
    }
}
