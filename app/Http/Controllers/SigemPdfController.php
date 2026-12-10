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
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error("Error generando PDF baja #{$inventario->id_inventario}: " . $e->getMessage());

            return response()->json(['message' => 'Error al generar el documento. Contacte al administrador.'], 500);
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
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error("Error generando PDF cambio_area #{$inventario->id_inventario}: " . $e->getMessage());

            return response()->json(['message' => 'Error al generar el documento. Contacte al administrador.'], 500);
        }
    }
}
