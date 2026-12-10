<?php

namespace App\Support\Pdf;

use App\Enums\EstadoInventario;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\Inventario;
use App\Support\SigemPdfGenerator;
use Barryvdh\DomPDF\PDF;
use Carbon\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Genera el Formato 5: Cambio de Área de Equipo de Inventario.
 */
class PdfCambioAreaGenerator
{
    public static function datosCambioArea(
        Inventario $inventario,
        ?string $motivo = null,
        ?string $destinatarioNombre = null,
        ?string $destinatarioCargo = null,
        ?array $camposSeleccionados = null
    ): array {
        $inventario->loadMissing([
            'departamento',
            'area.departamento',
            'material.marca',
            'material.tipo',
            'salon',
        ]);

        $config = SigemPdfGenerator::datosInstitucionales();
        $specs = is_array($inventario->especificaciones) ? $inventario->especificaciones : [];

        $folio = 'CA-' . str_pad((string) $inventario->id_inventario, 5, '0', STR_PAD_LEFT);

        $equipos = collect();
        if (filled($inventario->estacion)) {
            // FN-17: Excluir equipos dados de baja o devueltos a proveedor de la estación
            $equipos = Inventario::where('estacion', $inventario->estacion)
                ->whereNotIn('estado', [
                    EstadoInventario::DadoDeBaja->value,
                    EstadoInventario::DevueltoAProveedor->value,
                ])
                ->with(['material.marca', 'material.tipo'])
                ->get();
        }
        if ($equipos->isEmpty()) {
            $equipos = collect([$inventario]);
        }

        $solicitudUbicacion = is_array($inventario->ubicacion_solicitada) ? $inventario->ubicacion_solicitada : [];
        if (! empty($solicitudUbicacion['departamento_id']) || ! empty($solicitudUbicacion['area_id'])) {
            $origenDeptoObj = $inventario->departamento ?? $inventario->area?->departamento;
            $origenAreaObj = $inventario->area;

            $destinoDeptoObj = ! empty($solicitudUbicacion['departamento_id'])
                ? Departamento::find($solicitudUbicacion['departamento_id'])
                : null;
            $destinoAreaObj = ! empty($solicitudUbicacion['area_id'])
                ? Area::with('departamento')->find($solicitudUbicacion['area_id'])
                : null;
            if (! $destinoDeptoObj && $destinoAreaObj) {
                $destinoDeptoObj = $destinoAreaObj->departamento;
            }
        } else {
            $destinoDeptoObj = $inventario->departamento ?? $inventario->area?->departamento;
            $destinoAreaObj = $inventario->area;
            $origenDeptoObj = null;
            $origenAreaObj = null;
        }

        $origenDepto = $specs['cambio_origen_depto']
            ?? $origenDeptoObj?->nombre
            ?? ($config['centro_computo']['nombre'] ?? 'Centro de Cómputo');
        $origenArea = $specs['cambio_origen_area']
            ?? $origenAreaObj?->nombre
            ?? 'Centro de Cómputo';
        $jefeOrigen = $specs['cambio_jefe_origen']
            ?? $origenDeptoObj?->encargado
            ?? ($config['centro_computo']['jefe'] ?: 'Jefe de Centro de Cómputo');

        $deptoNombre = $destinoDeptoObj?->nombre ?? 'Centro de Cómputo';
        $destinoArea = $destinoAreaObj?->nombre ?? $deptoNombre;

        $destNombre = $destinatarioNombre
            ?: ($specs['jefe_destino'] ?? null)
            ?: ($destinoDeptoObj?->encargado
                ?? $destinoAreaObj?->responsable
                ?? 'ENCARGADO DEL DEPARTAMENTO');

        $destCargo = $destinatarioCargo
            ?: ('JEFE DEL DEPARTAMENTO DE ' . mb_strtoupper($deptoNombre, 'UTF-8'));

        $nuevaAula = $specs['cambio_nueva_aula']
            ?? $inventario->aula
            ?? $inventario->salon?->nombre
            ?? ($specs['aula'] ?? null)
            ?? '—';

        $motivoFinal = $motivo
            ?: ($solicitudUbicacion['motivo'] ?? null)
            ?: ($specs['cambio_motivo'] ?? null);

        // PDF-07: Firmante persistente (NO auth()->user(), que cambia al reimprimir)
        $nombreEntrega = $specs['cambio_ejecutado_por']
            ?? $specs['cambio_jefe_origen']
            ?? $origenDeptoObj?->encargado
            ?? ($config['centro_computo']['jefe'] ?: 'JEFE DE DEPARTAMENTO');

        $cargoEntrega = $specs['cambio_ejecutado_cargo'] ?? 'JEFE DE DEPARTAMENTO';

        // PDF-07: Evitar duplicación "DEPARTAMENTO DE DEPARTAMENTO DE ..."
        $deptoEntregaBase = mb_strtoupper((string) ($config['centro_computo']['nombre'] ?? 'CENTRO DE CÓMPUTO'), 'UTF-8');
        $deptoEntregaDisplay = str_starts_with($deptoEntregaBase, 'DEPARTAMENTO')
            ? $deptoEntregaBase
            : 'DEPARTAMENTO DE ' . $deptoEntregaBase;

        // PDF-06 + PDF-15: Fecha determinista desde BD (NO now()) y formato unificado dd/mm/yyyy
        $fechaFuente = $inventario->fecha_cambio_area
            ?? ($specs['fecha_cambio'] ?? null)
            ?? $inventario->updated_at
            ?? $inventario->created_at
            ?? now();
        $carbonFecha = Carbon::parse($fechaFuente);
        $fechaCorta = $carbonFecha->format('d/m/Y');

        if (! empty($specs['fecha_cambio']) && str_contains((string) $specs['fecha_cambio'], ':')) {
            $horaTexto = Carbon::parse($specs['fecha_cambio'])->format('H:i');
        } elseif ($inventario->updated_at) {
            $horaTexto = $inventario->updated_at->format('H:i');
        } else {
            $horaTexto = $carbonFecha->format('H:i');
        }

        // PDF-12: Incluir 'motivo' por defecto en campos activos
        $camposActivos = $camposSeleccionados ?? [
            'num_serie',
            'origen',
            'destino',
            'jefe_destino',
            'fecha_cambio',
            'motivo',
        ];

        // PDF-12: Redacción coherente con tipo_propiedad (no decir "reutilización" para equipo Propio)
        $tipoPropiedad = $inventario->tipo_propiedad ?? 'Propio';
        $notaPropiedad = $tipoPropiedad === 'Propio'
            ? 'El equipo es un bien propio del Centro de Cómputo en buenas condiciones, siendo el siguiente el que se entrega:'
            : 'El equipo es un bien en arrendamiento/reutilización en buenas condiciones, siendo el siguiente el que se entrega:';

        return array_merge([
            'config' => $config,
            'folio' => $folio,
            'inventario' => $inventario,
            'equipos' => $equipos,
            'fecha' => $fechaCorta,
            'fechaCorta' => $fechaCorta,
            'hora' => $horaTexto,
            'receptor' => $inventario->receptor_nombre ?: '—',
            'tipoPropiedad' => $tipoPropiedad,
            'notaPropiedad' => $notaPropiedad,
            'origenDepto' => $origenDepto,
            'origenArea' => $origenArea,
            'jefeOrigen' => $jefeOrigen,
            'destinoDepto' => $deptoNombre,
            'destinoArea' => $destinoArea,
            'jefeDestino' => $destNombre,
            'nuevaAula' => $nuevaAula,
            'destinatarioNombre' => mb_strtoupper($destNombre, 'UTF-8'),
            'destinatarioCargo' => mb_strtoupper($destCargo, 'UTF-8'),
            'destinatarioDepto' => mb_strtoupper($deptoNombre, 'UTF-8'),
            'nombreEntrega' => mb_strtoupper((string) $nombreEntrega, 'UTF-8'),
            'cargoEntrega' => mb_strtoupper((string) $cargoEntrega, 'UTF-8'),
            'deptoEntrega' => $deptoEntregaDisplay,
            'deptoEntregaDisplay' => $deptoEntregaDisplay,
            'motivo' => $motivoFinal,
            'camposSeleccionados' => $camposActivos,
        ], SigemPdfGenerator::logosInstitucionales($config));
    }

    public static function generarCambioArea(
        Inventario $inventario,
        ?string $motivo = null,
        ?string $destinatarioNombre = null,
        ?string $destinatarioCargo = null,
        ?array $camposSeleccionados = null
    ): PDF {
        return SigemPdfGenerator::crearPdf(
            'pdf.formato-cambio-area',
            self::datosCambioArea($inventario, $motivo, $destinatarioNombre, $destinatarioCargo, $camposSeleccionados)
        );
    }

    public static function descargarCambioArea(
        Inventario $inventario,
        ?string $motivo = null,
        ?string $destinatarioNombre = null,
        ?string $destinatarioCargo = null,
        ?array $camposSeleccionados = null
    ): StreamedResponse {
        $pdf = self::generarCambioArea($inventario, $motivo, $destinatarioNombre, $destinatarioCargo, $camposSeleccionados);
        $codigo = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($inventario->codigo ?: $inventario->num_serie ?: $inventario->id_inventario));

        return SigemPdfGenerator::descargarPdf($pdf, 'formato-cambio-area-' . trim((string) $codigo, '-') . '.pdf');
    }
}
