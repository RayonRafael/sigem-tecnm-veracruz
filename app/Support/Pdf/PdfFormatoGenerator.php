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
        // PDF-03: Bloquear Orden de Trabajo de mantenimientos cancelados
        if ($mantenimiento->estado === EstadoMantenimiento::Cancelado->value) {
            throw new \RuntimeException(
                'No se puede generar la Orden de Trabajo de un mantenimiento cancelado.'
            );
        }

        $mantenimiento->loadMissing([
            'inventario.departamento',
            'inventario.area.departamento',
            'inventario.material.marca',
            'usuarioSolicita',
        ]);

        $config = SigemPdfGenerator::datosInstitucionales();
        $inventario = $mantenimiento->inventario;

        $folio = 'MANT-' . str_pad((string) $mantenimiento->id_mantenimiento, 4, '0', STR_PAD_LEFT);

        $equipo = [
            'codigo' => $inventario?->codigo ?: '—',
            'nombre' => $inventario?->material?->nombre ?: ($inventario?->subtipo ?: '—'),
            'marca' => $inventario?->material?->marca?->nombre
                ?? (is_array($inventario?->especificaciones) ? ($inventario->especificaciones['marca'] ?? null) : null)
                ?? '—',
            'modelo' => $inventario?->modelo ?: ($inventario?->material?->modelo ?: '—'),
            'num_serie' => $inventario?->num_serie ?: 'S/N',
        ];

        $departamento = $inventario?->departamento?->nombre
            ?? $inventario?->area?->departamento?->nombre
            ?? $inventario?->area?->nombre
            ?? '—';

        $solicitante = '';
        if ($mantenimiento->usuarioSolicita) {
            $solicitante = SigemPdfGenerator::unirNombre(
                $mantenimiento->usuarioSolicita->name,
                $mantenimiento->usuarioSolicita->apellido_paterno,
                $mantenimiento->usuarioSolicita->apellido_materno
            );
        }
        if ($solicitante === '' && $inventario?->departamento?->encargado) {
            $solicitante = $inventario->departamento->encargado;
        }

        $fechaInicio = $mantenimiento->fecha_inicio
            ? SigemPdfGenerator::formatearFechaPdf($mantenimiento->fecha_inicio)
            : '—';
        $fechaFin = $mantenimiento->fecha_fin
            ? SigemPdfGenerator::formatearFechaPdf($mantenimiento->fecha_fin)
            : '—';

        $jefeCentroComputo = filled($config['centro_computo']['jefe'] ?? null)
            ? (string) $config['centro_computo']['jefe']
            : 'Jefe de Centro de Cómputo';

        return array_merge([
            'config' => $config,
            'folio' => $folio,
            'equipo' => $equipo,
            'tipoMantenimiento' => $mantenimiento->tipo_mantenimiento ?: '—',
            'tipoServicio' => $mantenimiento->tipo_servicio ?: '—',
            'nombreTecnico' => filled($mantenimiento->nombre_tecnico) ? $mantenimiento->nombre_tecnico : '—',
            'numControlTecnico' => filled($mantenimiento->num_control_tecnico) ? (string) $mantenimiento->num_control_tecnico : null,
            'estado' => $mantenimiento->estado ?: '—',
            'fechaInicio' => $fechaInicio,
            'fechaFin' => $fechaFin,
            'jefeCentroComputo' => $jefeCentroComputo,
            'departamento' => $departamento,
            'area' => $inventario?->area?->nombre ?? '—',
            'receptor' => $inventario?->receptor_nombre ?: '—',
            'solicitante' => $solicitante ?: '—',
            'fecha' => SigemPdfGenerator::formatearFechaPdf($mantenimiento->fecha_solicitud),
            'hora' => $mantenimiento->created_at ? $mantenimiento->created_at->format('H:i') : now()->format('H:i'),
            'tipoPropiedad' => $inventario?->tipo_propiedad ?? 'Propio',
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

        $mantenimiento->loadMissing([
            'inventario.area.departamento',
            'inventario.departamento',
            'inventario.material.marca',
        ]);

        $config = SigemPdfGenerator::datosInstitucionales();
        $inventario = $mantenimiento->inventario;

        $folio = 'MANT-' . str_pad((string) $mantenimiento->id_mantenimiento, 4, '0', STR_PAD_LEFT);

        $equipo = [
            'codigo' => $inventario?->codigo ?: '—',
            'nombre' => $inventario?->material?->nombre ?: ($inventario?->subtipo ?: '—'),
            'marca' => $inventario?->material?->marca?->nombre
                ?? (is_array($inventario?->especificaciones) ? ($inventario->especificaciones['marca'] ?? null) : null)
                ?? '—',
            'modelo' => $inventario?->modelo ?: ($inventario?->material?->modelo ?: '—'),
            'num_serie' => $inventario?->num_serie ?: 'S/N',
        ];

        $jefeCentroComputo = filled($config['centro_computo']['jefe'] ?? null)
            ? (string) $config['centro_computo']['jefe']
            : 'Jefe de Centro de Cómputo';

        // PDF-04: Subdirección unificada con los demás formatos oficiales
        $subdireccion = filled($config['subdireccion']['nombre'] ?? null)
            ? (string) $config['subdireccion']['nombre']
            : 'Subdirección de Servicios Administrativos';

        $jefeSubdireccion = filled($config['subdireccion']['responsable'] ?? null)
            ? (string) $config['subdireccion']['responsable']
            : (filled($config['centro_computo']['jefe'] ?? null)
                ? (string) $config['centro_computo']['jefe']
                : 'Subdirección de Servicios Administrativos');

        $fecha = SigemPdfGenerator::formatearFechaPdf($mantenimiento->fecha_fin ?: $mantenimiento->fecha_solicitud);
        $hora = $mantenimiento->created_at ? $mantenimiento->created_at->format('H:i') : now()->format('H:i');

        $espacioRevisado = filled($inventario?->area?->nombre)
            ? $inventario->area->nombre
            : 'Mantenimiento y Equipo';

        $departamento = $inventario?->departamento?->nombre
            ?? $inventario?->area?->departamento?->nombre
            ?? '—';

        $receptor = $inventario?->receptor_nombre ?: '—';
        $tipoPropiedad = $inventario?->tipo_propiedad ?? 'Propio';

        $hallazgo = collect([
            $mantenimiento->descripcion_trabajo,
            $mantenimiento->observaciones,
            $mantenimiento->descripcion_falla,
        ])->first(fn ($valor) => filled($valor)) ?? '—';

        $atendidoSi = $mantenimiento->estado === EstadoMantenimiento::Completado->value;

        $nombreTecnico = filled($mantenimiento->nombre_tecnico)
            ? $mantenimiento->nombre_tecnico
            : '—';

        return array_merge([
            'config' => $config,
            'folio' => $folio,
            'equipo' => $equipo,
            'tipoMantenimiento' => $mantenimiento->tipo_mantenimiento ?: '—',
            'numControlTecnico' => filled($mantenimiento->num_control_tecnico) ? (string) $mantenimiento->num_control_tecnico : null,
            'jefeCentroComputo' => $jefeCentroComputo,
            'subdireccion' => $subdireccion,
            'jefeSubdireccion' => $jefeSubdireccion,
            'responsable' => $jefeSubdireccion,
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
