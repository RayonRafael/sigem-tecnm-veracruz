<?php

namespace App\Http\Controllers;

use App\Enums\RoleEnum;
use App\Models\Inventario;
use App\Models\Mantenimiento;
use App\Models\Solicitud;
use App\Support\SigemBajaFormatHelper;
use App\Support\SigemPdfGenerator;
use App\Support\SigemReportExporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class ReportesController
{
    /** Reportes administrativos restringidos exclusivamente a Administrador. */
    private const REPORTES_SOLO_ADMIN = [
        'historico_actividad_usuario',
        'rentas_gasto_mensual',
    ];

    /**
     * Exporta cualquiera de los reportes del sistema en formato Excel (.xlsx) o CSV.
     */
    public function export(Request $request, string $tipo): Response
    {
        $user = auth()->user();
        abort_unless($user && $user->activo, 403);

        abort_unless(SigemReportExporter::findReporte($tipo) !== null, 403);

        $canonical = SigemReportExporter::$aliasMap[$tipo] ?? $tipo;

        $esAdmin = $user->hasRole(RoleEnum::ADMIN->value)
            || $user->hasRole('Admin')
            || $user->hasRole('admin')
            || $user->can(RoleEnum::PERM_ACCESS_ADMIN);

        if (! $esAdmin) {
            abort_unless($user->can('reportes.inventario'), 403);
            abort_if(in_array($canonical, self::REPORTES_SOLO_ADMIN, true), 403);

            $visibilidad = Cache::get('sigem_reportes_visibilidad_ss', []);
            if (is_array($visibilidad)) {
                $visibleCanonical = $visibilidad[$canonical] ?? true;
                $visibleAlias = $visibilidad[$tipo] ?? true;
                abort_unless($visibleCanonical && $visibleAlias, 403);
            }
        }

        $formato = strtolower((string) $request->input('formato', 'xlsx'));
        if (! in_array($formato, ['xlsx', 'csv'], true)) {
            $formato = 'xlsx';
        }

        $filtros = [
            'fecha_desde' => $request->input('fecha_desde'),
            'fecha_hasta' => $request->input('fecha_hasta'),
            'departamento_id' => $request->input('departamento_id'),
            'area_id' => $request->input('area_id'),
            'aula' => $request->input('aula'),
        ];

        return SigemReportExporter::export($canonical, $filtros, $formato);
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

        $esAdmin = $user->hasRole(RoleEnum::ADMIN->value)
            || $user->hasRole('Admin')
            || $user->hasRole('admin')
            || $user->can(RoleEnum::PERM_ACCESS_ADMIN);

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
                abort_unless($esAdmin || $user->can('view', $inventario), 403);
                abort_unless(SigemBajaFormatHelper::esEstadoBaja($inventario->estado), 404);
                $pdf = SigemPdfGenerator::generarFormatoBaja($inventario);
                $codigo = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($inventario->codigo ?: $inventario->id_inventario));
                $filename = 'tramite-baja-' . $codigo . '.pdf';
                break;

            case 'cambio_area':
                $inventario = Inventario::findOrFail($id);
                abort_unless($esAdmin || $user->can('view', $inventario), 403);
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
    }
}

