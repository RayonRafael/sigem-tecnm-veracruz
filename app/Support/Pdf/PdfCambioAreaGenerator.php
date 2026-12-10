<?php

namespace App\Support\Pdf;

use App\Enums\EstadoInventario;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\Inventario;
use App\Support\SigemPdfGenerator;
use Barryvdh\DomPDF\PDF;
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
            ?? ($config['centro_computo']['nombre'] ?? 'Departamento de Centro de Cómputo');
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

        $nombreEntrega = '';
        if (auth()->check()) {
            $u = auth()->user();
            $nombreEntrega = SigemPdfGenerator::unirNombre($u->name, $u->apellido_paterno ?? '', $u->apellido_materno ?? '');
        }
        if ($nombreEntrega === '') {
            $nombreEntrega = $config['centro_computo']['jefe'] ?: 'SOPORTE TÉCNICO';
        }

        $meses = [
            1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
            5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
            9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
        ];
        $ahora = now();
        $fechaTexto = $ahora->day . '/' . ($meses[$ahora->month] ?? $ahora->format('m')) . '/' . $ahora->year;

        $camposActivos = $camposSeleccionados ?? [
            'num_serie',
            'origen',
            'destino',
            'jefe_destino',
            'fecha_cambio',
        ];

        return array_merge([
            'config' => $config,
            'inventario' => $inventario,
            'equipos' => $equipos,
            'fecha' => $fechaTexto,
            'fechaCorta' => $ahora->format('d/m/Y'),
            'hora' => $ahora->format('H:i'),
            'receptor' => $inventario->receptor_nombre ?: '—',
            'tipoPropiedad' => $inventario->tipo_propiedad ?? 'Propio',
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
            'nombreEntrega' => mb_strtoupper($nombreEntrega, 'UTF-8'),
            'cargoEntrega' => 'SOPORTE TÉCNICO',
            'deptoEntrega' => mb_strtoupper($config['centro_computo']['nombre'] ?? 'DEPARTAMENTO DE CENTRO DE CÓMPUTO', 'UTF-8'),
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
