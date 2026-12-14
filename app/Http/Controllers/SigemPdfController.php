<?php

namespace App\Http\Controllers;

use App\Http\Requests\CambioAreaPdfRequest;
use App\Models\Inventario;
use App\Support\SigemBajaFormatHelper;
use App\Support\SigemPdfGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class SigemPdfController
{
    /**
     * Descarga el Formato 4 (Trámite de Baja) individual para un bien en proceso o estado de baja.
     */
    public function formatoBaja(Request $request, Inventario $inventario): Response
    {
        $user = $request->user();
        abort_unless($user && \App\Services\ReportesFormatosQueryService::puedeDescargarPdfInventario($user, $inventario), 403, 'No tienes permisos para descargar este documento.');
        abort_unless(SigemBajaFormatHelper::esEstadoBaja($inventario->estado), 404);

        try {
            return SigemPdfGenerator::descargarFormatoBaja($inventario);
        } catch (HttpExceptionInterface $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            return $this->responderErrorPdf($request, 422, 'No se pudo generar el documento', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error("Error generando PDF baja #{$inventario->id_inventario}: " . $e->getMessage());

            return $this->responderErrorPdf($request, 500, 'Error al generar el documento', 'Error al generar el documento. Contacte al administrador.');
        }
    }

    /**
     * Descarga el Formato de Cambio de Área para un equipo de inventario.
     */
    public function cambioArea(CambioAreaPdfRequest $request, Inventario $inventario): Response
    {
        try {
            return SigemPdfGenerator::descargarCambioArea(
                $inventario,
                $request->input('motivo'),
                $request->input('jefe_destino'),
                null,
                $request->camposSeleccionados()
            );
        } catch (HttpExceptionInterface $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            return $this->responderErrorPdf($request, 422, 'No se pudo generar el documento', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error("Error generando PDF cambio_area #{$inventario->id_inventario}: " . $e->getMessage());

            return $this->responderErrorPdf($request, 500, 'Error al generar el documento', 'Error al generar el documento. Contacte al administrador.');
        }
    }

    protected function responderErrorPdf(Request $request, int $status, string $titulo, string $mensaje): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $mensaje], $status);
        }

        return response()->view('errors.pdf-error', [
            'codigo' => $status,
            'titulo' => $titulo,
            'mensaje' => $mensaje,
        ], $status);
    }
}
