<?php

namespace App\Support\Pdf;

use App\Models\Inventario;
use App\Support\SigemBajaFormatHelper;
use App\Support\SigemPdfGenerator;
use Barryvdh\DomPDF\PDF;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Genera el Formato 4: Trámite de Baja de Equipo (individual o lote multipágina).
 */
class PdfBajaGenerator
{
    /**
     * @param  iterable<Inventario>  $inventarios
     */
    public static function datosFormatosBaja($inventarios): array
    {
        $registros = $inventarios instanceof Collection
            ? $inventarios
            : collect($inventarios);

        // PDF-05: Validar que cada equipo esté en estado de baja o solicitud de baja
        foreach ($registros as $item) {
            if ($item instanceof Inventario && ! SigemBajaFormatHelper::esEstadoBaja($item->estado)) {
                $identificador = $item->codigo ?: ('#' . $item->id_inventario);

                throw new \RuntimeException(
                    "El equipo \"{$identificador}\" no está en estado de baja (actual: {$item->estado})."
                );
            }
        }

        $relaciones = ['departamento', 'area.departamento', 'material.marca', 'usuarioBaja'];
        if ($registros instanceof EloquentCollection) {
            $registros->loadMissing($relaciones);
        } else {
            $soloModelos = $registros
                ->filter(fn ($item): bool => $item instanceof Inventario)
                ->values()
                ->all();

            if (! empty($soloModelos)) {
                EloquentCollection::make($soloModelos)->loadMissing($relaciones);
            }
        }

        $config = SigemPdfGenerator::datosInstitucionales();

        return array_merge([
            'config' => $config,
            'registros' => $registros,
        ], SigemPdfGenerator::logosInstitucionales($config));
    }

    public static function generarFormatoBaja(Inventario $inventario): PDF
    {
        return self::generarFormatosBaja(collect([$inventario]));
    }

    /**
     * @param  iterable<Inventario>  $inventarios
     */
    public static function generarFormatosBaja($inventarios): PDF
    {
        return SigemPdfGenerator::crearPdf('pdf.formato-baja', self::datosFormatosBaja($inventarios));
    }

    public static function descargarFormatoBaja(Inventario $inventario): StreamedResponse
    {
        $pdf = self::generarFormatoBaja($inventario);
        $codigo = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($inventario->codigo ?: $inventario->num_serie ?: $inventario->id_inventario));

        return SigemPdfGenerator::descargarPdf($pdf, 'tramite-baja-' . trim((string) $codigo, '-') . '.pdf');
    }

    /**
     * @param  iterable<Inventario>  $inventarios
     */
    public static function descargarFormatosBajaLote($inventarios): StreamedResponse
    {
        $pdf = self::generarFormatosBaja($inventarios);

        return SigemPdfGenerator::descargarPdf($pdf, 'tramites-baja-lote.pdf');
    }
}
