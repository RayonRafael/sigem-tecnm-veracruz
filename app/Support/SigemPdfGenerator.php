<?php

namespace App\Support;

use App\Models\Departamento;
use App\Models\DetalleSolicitud;
use App\Models\Inventario;
use App\Models\Mantenimiento;
use App\Models\Solicitud;
use App\Support\Pdf\PdfActaGenerator;
use App\Support\Pdf\PdfBajaGenerator;
use App\Support\Pdf\PdfCambioAreaGenerator;
use App\Support\Pdf\PdfFormatoGenerator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Núcleo institucional y fachada de generación PDF para SIGEM (COD-02).
 */
class SigemPdfGenerator
{
    /** @var array<string, ?string> */
    private static array $logoCache = [];

    public static function crearPdf(string $vista, array $datos): \Barryvdh\DomPDF\PDF
    {
        $config = $datos['config'] ?? self::datosInstitucionales();

        $pdf = Pdf::loadView($vista, $datos);
        $pdf->setPaper(
            $config['pdf']['tamaño'] ?? 'letter',
            $config['pdf']['orientacion'] ?? 'portrait'
        );
        $pdf->setOption('isRemoteEnabled', false);
        $pdf->setOption('enable_font_subsetting', true);

        return $pdf;
    }

    public static function generar(string $vista, array $datos = [], ?string $nombreArchivo = null): \Barryvdh\DomPDF\PDF
    {
        $config = self::datosInstitucionales();

        return self::crearPdf($vista, array_merge($datos, [
            'config' => $config,
        ]));
    }

    public static function descargarPdf(\Barryvdh\DomPDF\PDF $pdf, string $nombreArchivo): StreamedResponse
    {
        $contenido = $pdf->output();

        return response()->streamDownload(function () use ($contenido): void {
            echo $contenido;
        }, $nombreArchivo, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public static function descargar(string $vista, array $datos, string $nombreArchivo): StreamedResponse
    {
        return self::descargarPdf(self::generar($vista, $datos, $nombreArchivo), $nombreArchivo . '.pdf');
    }

    public static function generarMultipagina(string $vista, array $registros, string $nombreArchivo): StreamedResponse
    {
        $pdf = self::crearPdf($vista, [
            'registros' => $registros,
            'config' => self::datosInstitucionales(),
        ]);

        return self::descargarPdf($pdf, $nombreArchivo . '.pdf');
    }

    public static function datosInstitucionales(): array
    {
        $config = config('sigem');

        try {
            $departamento = Departamento::where('nombre', 'Centro de Cómputo')->first()
                ?? Departamento::where('nombre', 'Centro de Computo')->first();
            if ($departamento && $departamento->encargado) {
                $config['centro_computo']['jefe'] = $departamento->encargado;
            }
        } catch (\Throwable $e) {
            Log::warning('SigemPdfGenerator::datosInstitucionales error al consultar departamento: ' . $e->getMessage());
        }

        return $config;
    }

    public static function logoDataUri(string $rutaRelativa): ?string
    {
        if (array_key_exists($rutaRelativa, self::$logoCache)) {
            return self::$logoCache[$rutaRelativa];
        }

        $ruta = public_path($rutaRelativa);
        if (! File::exists($ruta)) {
            return self::$logoCache[$rutaRelativa] = null;
        }

        $extension = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
        $mime = match ($extension) {
            'svg' => 'image/svg+xml',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'image/png',
        };

        return self::$logoCache[$rutaRelativa] = 'data:' . $mime . ';base64,' . base64_encode(File::get($ruta));
    }

    public static function logosInstitucionales(array $config): array
    {
        return [
            'logoSep' => self::logoDataUri($config['logos']['sep'] ?? 'images/sep-logo.png'),
            'logoTecnm' => self::logoDataUri($config['logos']['tecnm'] ?? 'images/tecnm-logo.png'),
            'logoItv' => self::logoDataUri($config['logos']['itv'] ?? 'images/itv-logo.png'),
            'logoIso9001' => self::logoDataUri($config['logos']['iso_9001'] ?? 'images/iso-9001.png'),
            'logoIso14001' => self::logoDataUri($config['logos']['iso_14001'] ?? 'images/iso-14001.png'),
            'logoEducacion' => self::logoDataUri($config['logos']['educacion'] ?? 'images/logo-educacion-sep.png'),
            'logoBandera' => self::logoDataUri($config['logos']['bandera'] ?? 'images/bandera-mexico.png'),
            'logoMargaritaMaza' => self::logoDataUri($config['logos']['margarita_maza'] ?? 'images/margarita-maza-2026.png'),
            'logoCertificaciones' => self::logoDataUri($config['logos']['certificaciones'] ?? 'images/logos-certificaciones.png'),
        ];
    }

    public static function unirNombre(?string ...$partes): string
    {
        return trim(collect($partes)->filter(fn ($v) => filled($v))->implode(' '));
    }

    public static function formatearFechaPdf(mixed $fecha): string
    {
        return filled($fecha)
            ? \Carbon\Carbon::parse($fecha)->format('d/m/Y')
            : now()->format('d/m/Y');
    }

    // ---- Fachada hacia generadores dedicados por formato ----

    public static function datosOrdenTrabajo(Mantenimiento $mantenimiento): array
    {
        return PdfFormatoGenerator::datosOrdenTrabajo($mantenimiento);
    }

    public static function generarOrdenTrabajo(Mantenimiento $mantenimiento): \Barryvdh\DomPDF\PDF
    {
        return PdfFormatoGenerator::generarOrdenTrabajo($mantenimiento);
    }

    public static function descargarOrdenTrabajo(Mantenimiento $mantenimiento): StreamedResponse
    {
        return PdfFormatoGenerator::descargarOrdenTrabajo($mantenimiento);
    }

    public static function datosListaVerificacion(Mantenimiento $mantenimiento): array
    {
        return PdfFormatoGenerator::datosListaVerificacion($mantenimiento);
    }

    public static function generarListaVerificacion(Mantenimiento $mantenimiento): \Barryvdh\DomPDF\PDF
    {
        return PdfFormatoGenerator::generarListaVerificacion($mantenimiento);
    }

    public static function descargarListaVerificacion(Mantenimiento $mantenimiento): StreamedResponse
    {
        return PdfFormatoGenerator::descargarListaVerificacion($mantenimiento);
    }

    public static function datosActaEntrega(Solicitud $solicitud, ?DetalleSolicitud $detalle = null): array
    {
        return PdfActaGenerator::datosActaEntrega($solicitud, $detalle);
    }

    public static function generarActaEntrega(Solicitud $solicitud, ?DetalleSolicitud $detalle = null): \Barryvdh\DomPDF\PDF
    {
        return PdfActaGenerator::generarActaEntrega($solicitud, $detalle);
    }

    public static function descargarActaEntrega(Solicitud $solicitud, ?DetalleSolicitud $detalle = null): StreamedResponse
    {
        return PdfActaGenerator::descargarActaEntrega($solicitud, $detalle);
    }

    public static function datosFormatosBaja($inventarios): array
    {
        return PdfBajaGenerator::datosFormatosBaja($inventarios);
    }

    public static function generarFormatoBaja(Inventario $inventario): \Barryvdh\DomPDF\PDF
    {
        return PdfBajaGenerator::generarFormatoBaja($inventario);
    }

    public static function generarFormatosBaja($inventarios): \Barryvdh\DomPDF\PDF
    {
        return PdfBajaGenerator::generarFormatosBaja($inventarios);
    }

    public static function descargarFormatoBaja(Inventario $inventario): StreamedResponse
    {
        return PdfBajaGenerator::descargarFormatoBaja($inventario);
    }

    public static function descargarFormatosBajaLote($inventarios): StreamedResponse
    {
        return PdfBajaGenerator::descargarFormatosBajaLote($inventarios);
    }

    public static function datosCambioArea(
        Inventario $inventario,
        ?string $motivo = null,
        ?string $destinatarioNombre = null,
        ?string $destinatarioCargo = null,
        ?array $camposSeleccionados = null
    ): array {
        return PdfCambioAreaGenerator::datosCambioArea($inventario, $motivo, $destinatarioNombre, $destinatarioCargo, $camposSeleccionados);
    }

    public static function generarCambioArea(
        Inventario $inventario,
        ?string $motivo = null,
        ?string $destinatarioNombre = null,
        ?string $destinatarioCargo = null,
        ?array $camposSeleccionados = null
    ): \Barryvdh\DomPDF\PDF {
        return PdfCambioAreaGenerator::generarCambioArea($inventario, $motivo, $destinatarioNombre, $destinatarioCargo, $camposSeleccionados);
    }

    public static function descargarCambioArea(
        Inventario $inventario,
        ?string $motivo = null,
        ?string $destinatarioNombre = null,
        ?string $destinatarioCargo = null,
        ?array $camposSeleccionados = null
    ): StreamedResponse {
        return PdfCambioAreaGenerator::descargarCambioArea($inventario, $motivo, $destinatarioNombre, $destinatarioCargo, $camposSeleccionados);
    }
}
