<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExportReporteRequest;
use App\Models\Inventario;
use App\Models\Mantenimiento;
use App\Models\Solicitud;
use App\Support\SigemBajaFormatHelper;
use App\Support\SigemPdfGenerator;
use App\Support\SigemReportExporter;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ReportesController
{
    /**
     * Exporta cualquiera de los reportes del sistema en formato Excel (.xlsx) o CSV.
     */
    public function export(ExportReporteRequest $request, string $tipo): Response
    {
        try {
            return SigemReportExporter::export(
                $request->tipoCanonico(),
                $request->filtros(),
                $request->formatoNormalizado()
            );
        } catch (HttpExceptionInterface|ModelNotFoundException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            return $this->responderErrorDocumento($request, 422, 'No se pudo exportar el reporte', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error("Error exportando reporte {$tipo}: " . $e->getMessage());

            return $this->responderErrorDocumento(
                $request,
                500,
                'Error al exportar el reporte',
                'Ocurrió un error al generar el archivo. Intenta de nuevo o contacta al administrador.'
            );
        }
    }

    /**
     * Permite abrir (?preview=1) o descargar (?download=1) cualquiera de los formatos oficiales en PDF.
     */
    public function pdf(Request $request, string $tipo, int $id): Response
    {
        $user = auth()->user();
        abort_unless($user && $user->activo, 403);

        $preview = $request->boolean('preview') || (int) $request->input('preview', 0) === 1;
        $disposition = $preview ? 'inline' : 'attachment';

        $filename = 'formato.pdf';
        $pdf = null;

        $esAdmin = $user->esAdmin();

        try {
            switch ($tipo) {
                case 'entrega':
                    $solicitud = Solicitud::findOrFail($id);
                    if (! $esAdmin && (int) $solicitud->id_usuario !== (int) $user->id) {
                        abort(403, 'No tienes permiso para ver este formato.');
                    }
                    $pdf = SigemPdfGenerator::generarActaEntrega($solicitud);
                    $filename = 'acta-entrega-' . $solicitud->id_solicitud . '.pdf';
                    break;

                case 'orden_trabajo':
                    $mantenimiento = Mantenimiento::findOrFail($id);
                    if (! $esAdmin && (int) $mantenimiento->id_usuario_solicita !== (int) $user->id) {
                        abort(403, 'No tienes permiso para ver este formato.');
                    }
                    $pdf = SigemPdfGenerator::generarOrdenTrabajo($mantenimiento);
                    $filename = 'orden-trabajo-' . $mantenimiento->id_mantenimiento . '.pdf';
                    break;

                case 'lista_verificacion':
                    $mantenimiento = Mantenimiento::findOrFail($id);
                    if (! $esAdmin && (int) $mantenimiento->id_usuario_solicita !== (int) $user->id) {
                        abort(403, 'No tienes permiso para ver este formato.');
                    }
                    $pdf = SigemPdfGenerator::generarListaVerificacion($mantenimiento);
                    $filename = 'lista-verificacion-' . $mantenimiento->id_mantenimiento . '.pdf';
                    break;

                case 'baja':
                    $inventario = Inventario::findOrFail($id);
                    abort_unless(\App\Services\ReportesFormatosQueryService::puedeDescargarPdfInventario($user, $inventario), 403, 'No tienes permisos para descargar este documento.');
                    abort_unless(SigemBajaFormatHelper::esEstadoBaja($inventario->estado), 404);
                    $pdf = SigemPdfGenerator::generarFormatoBaja($inventario);
                    $codigo = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($inventario->codigo ?: $inventario->id_inventario));
                    $filename = 'tramite-baja-' . $codigo . '.pdf';
                    break;

                case 'cambio_area':
                    $inventario = Inventario::findOrFail($id);
                    abort_unless(\App\Services\ReportesFormatosQueryService::puedeDescargarPdfInventario($user, $inventario), 403, 'No tienes permisos para descargar este documento.');
                    $pdf = SigemPdfGenerator::generarCambioArea($inventario);
                    $codigo = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($inventario->codigo ?: $inventario->id_inventario));
                    $filename = 'formato-cambio-area-' . $codigo . '.pdf';
                    break;

                default:
                    abort(404, 'Tipo de formato no válido');
            }

            $contenido = $pdf->output();

            return response($contenido, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
            ]);
        } catch (HttpExceptionInterface|ModelNotFoundException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            return $this->responderErrorDocumento($request, 422, 'No se pudo generar el documento', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error("Error generando PDF {$tipo} #{$id}: " . $e->getMessage());

            return $this->responderErrorDocumento(
                $request,
                500,
                'Error al generar el documento',
                'Error al generar el documento. Contacte al administrador.'
            );
        }
    }

    protected function responderErrorDocumento(Request $request, int $status, string $titulo, string $mensaje): Response
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $mensaje,
            ], $status);
        }

        return response()->view('errors.pdf-error', [
            'codigo' => $status,
            'titulo' => $titulo,
            'mensaje' => $mensaje,
        ], $status);
    }
}
