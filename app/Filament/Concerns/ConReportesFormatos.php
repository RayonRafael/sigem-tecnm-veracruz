<?php

namespace App\Filament\Concerns;

use App\Models\Inventario;
use App\Models\Mantenimiento;
use App\Models\Solicitud;
use App\Services\ReportesFormatosQueryService;
use App\Support\SigemBajaFormatHelper;
use App\Support\SigemPdfGenerator;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Computed;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Trait de estado y descarga de Formatos PDF institucionales en ReportesPage (COD-02).
 * Delega queries, filtros y conteos a ReportesFormatosQueryService.
 */
trait ConReportesFormatos
{
    public ?string $formatoSeleccionadoCambioArea = '';
    public ?string $formatoFechaDesde = null;
    public ?string $formatoFechaHasta = null;
    public ?string $formatoDepartamentoId = '';
    public string $formatoSearch = '';
    public string $formatoEstado = '';
    public string $formatoTipoServicio = '';
    public ?string $formatoSeleccionadoEntrega = '';
    public ?string $formatoSeleccionadoOrden = '';
    public ?string $formatoSeleccionadoVerificacion = '';

    /** @var array<int|string> */
    public array $formatosSeleccionadosBaja = [];

    public string $formatoFiltroTipo = 'baja';
    public string $pestanaFormatoActiva = 'entrega';

    /** @return array{desde: ?string, hasta: ?string, depto_id: ?string, search: string, estado: string, tipo_servicio: string} */
    protected function obtenerFiltrosFormatoActuales(): array
    {
        return [
            'desde' => $this->formatoFechaDesde,
            'hasta' => $this->formatoFechaHasta,
            'depto_id' => $this->formatoDepartamentoId,
            'search' => trim($this->formatoSearch),
            'estado' => $this->formatoEstado,
            'tipo_servicio' => $this->formatoTipoServicio,
        ];
    }

    /** @return list<array{id: string, emoji: string, titulo: string, subtitulo: string, descripcion: string}> */
    public function getFormatosInstitucionales(bool $incluirCambioArea = false): array
    {
        return ReportesFormatosQueryService::getFormatosInstitucionales($incluirCambioArea);
    }

    public function cambiarPestanaFormato(string $pestana): void
    {
        if (in_array($pestana, ['entrega', 'orden_trabajo', 'lista_verificacion', 'baja', 'cambio_area', 'filtrar'], true)) {
            $this->pestanaFormatoActiva = $pestana;
        }
    }

    public function updatedFormatoFechaDesde(): void { $this->reiniciarSeleccionesFormatos(); }
    public function updatedFormatoFechaHasta(): void { $this->reiniciarSeleccionesFormatos(); }
    public function updatedFormatoDepartamentoId(): void { $this->reiniciarSeleccionesFormatos(); }
    public function updatedFormatoSearch(): void { $this->reiniciarSeleccionesFormatos(); }
    public function updatedFormatoEstado(): void { $this->reiniciarSeleccionesFormatos(); }
    public function updatedFormatoTipoServicio(): void { $this->reiniciarSeleccionesFormatos(); }

    public function tieneFiltrosFormatosActivos(): bool
    {
        return filled($this->formatoSearch) || filled($this->formatoFechaDesde) || filled($this->formatoFechaHasta)
            || filled($this->formatoDepartamentoId) || filled($this->formatoEstado) || filled($this->formatoTipoServicio);
    }

    protected function reiniciarSeleccionesFormatos(): void
    {
        $this->formatoSeleccionadoEntrega = '';
        $this->formatoSeleccionadoOrden = '';
        $this->formatoSeleccionadoVerificacion = '';
        $this->formatoSeleccionadoCambioArea = '';
        $this->formatosSeleccionadosBaja = [];
    }

    public function limpiarFiltrosFormatos(): void
    {
        $this->formatoFechaDesde = null;
        $this->formatoFechaHasta = null;
        $this->formatoDepartamentoId = '';
        $this->formatoSearch = '';
        $this->formatoEstado = '';
        $this->formatoTipoServicio = '';
        $this->reiniciarSeleccionesFormatos();
    }

    public function getSolicitudesParaFormato(): Collection
    {
        return ReportesFormatosQueryService::getSolicitudes($this->obtenerFiltrosFormatoActuales(), $this->esUsuarioAdminReportes(), (int) (auth()->id() ?? 0));
    }

    public function getMantenimientosParaOrdenFormato(): Collection
    {
        return ReportesFormatosQueryService::getMantenimientosOrden($this->obtenerFiltrosFormatoActuales(), $this->esUsuarioAdminReportes(), (int) (auth()->id() ?? 0));
    }

    public function getMantenimientosParaVerificacionFormato(): Collection
    {
        return ReportesFormatosQueryService::getMantenimientosVerificacion($this->obtenerFiltrosFormatoActuales(), $this->esUsuarioAdminReportes(), (int) (auth()->id() ?? 0));
    }

    public function getInventariosBajaParaFormato(): Collection
    {
        return ReportesFormatosQueryService::getInventariosBaja($this->obtenerFiltrosFormatoActuales(), $this->esUsuarioAdminReportes(), (int) (auth()->id() ?? 0));
    }

    public function getInventariosCambioAreaParaFormato(): Collection
    {
        return ReportesFormatosQueryService::getInventariosCambioArea($this->obtenerFiltrosFormatoActuales(), $this->esUsuarioAdminReportes(), (int) (auth()->id() ?? 0));
    }

    /** @return array{entrega: int, orden_trabajo: int, lista_verificacion: int, baja: int, cambio_area: int} */
    #[Computed]
    public function conteosFormatos(): array
    {
        return ReportesFormatosQueryService::getConteos($this->obtenerFiltrosFormatoActuales(), $this->esUsuarioAdminReportes(), (int) (auth()->id() ?? 0));
    }

    public function getFilasFiltradasFormatos(): Collection
    {
        return ReportesFormatosQueryService::getFilasFiltradas($this->formatoFiltroTipo, $this->obtenerFiltrosFormatoActuales(), $this->esUsuarioAdminReportes(), (int) (auth()->id() ?? 0));
    }

    protected function resolverRegistroFormatoAutorizado(Collection $candidatos, ?string $seleccionId, string $clavePk, string $modeloClase, string $campoUsuario, string $mensajeSinRegistros)
    {
        $seleccionadoId = filled($seleccionId) ? (int) $seleccionId : null;

        if ($seleccionadoId !== null && ! $this->esUsuarioAdminReportes()) {
            $registroDestino = $modeloClase::find($seleccionadoId);
            if ($registroDestino && (int) $registroDestino->{$campoUsuario} !== (int) (auth()->id() ?? 0)) {
                abort(403, 'No tienes permiso para descargar formatos de otros usuarios.');
            }
        }

        $registro = $seleccionadoId !== null ? $candidatos->firstWhere($clavePk, $seleccionadoId) : $candidatos->first();
        if (! $registro) {
            $this->notificarSinRegistrosFormato($mensajeSinRegistros);

            return null;
        }

        if (! $this->esUsuarioAdminReportes() && (int) $registro->{$campoUsuario} !== (int) (auth()->id() ?? 0)) {
            abort(403, 'No tienes permiso para descargar formatos de otros usuarios.');
        }

        return $registro;
    }

    public function descargarFormatoInstitucional(string $formatoId, $registroId = null)
    {
        $idStr = filled($registroId) ? (string) $registroId : null;

        try {
            return match ($formatoId) {
                'entrega' => ($s = $this->resolverRegistroFormatoAutorizado($this->getSolicitudesParaFormato(), $idStr ?? $this->formatoSeleccionadoEntrega, 'id_solicitud', Solicitud::class, 'id_usuario', 'No hay solicitudes de entrega que coincidan con los filtros.'))
                    ? SigemPdfGenerator::descargarActaEntrega($s) : null,
                'orden_trabajo' => ($m = $this->resolverRegistroFormatoAutorizado($this->getMantenimientosParaOrdenFormato(), $idStr ?? $this->formatoSeleccionadoOrden, 'id_mantenimiento', Mantenimiento::class, 'id_usuario_solicita', 'No hay mantenimientos que coincidan con los filtros.'))
                    ? SigemPdfGenerator::descargarOrdenTrabajo($m) : null,
                'lista_verificacion' => ($m = $this->resolverRegistroFormatoAutorizado($this->getMantenimientosParaVerificacionFormato(), $idStr ?? $this->formatoSeleccionadoVerificacion, 'id_mantenimiento', Mantenimiento::class, 'id_usuario_solicita', 'No hay mantenimientos disponibles para Lista de Verificación.'))
                    ? SigemPdfGenerator::descargarListaVerificacion($m) : null,
                'baja' => $this->descargarFormatoBajaSeleccion($idStr),
                'cambio_area' => $this->descargarFormatoCambioAreaSeleccion($idStr),
                default => null,
            };
        } catch (HttpExceptionInterface $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            Notification::make()->title('No se puede generar el documento')->body($e->getMessage())->warning()->send();

            return null;
        } catch (\Throwable $e) {
            Log::error("Error generando formato {$formatoId}: " . $e->getMessage());
            Notification::make()->title('Error al generar el documento')->body('Contacte al administrador del sistema.')->danger()->send();

            return null;
        }
    }

    protected function descargarFormatoCambioAreaSeleccion(?string $idStr)
    {
        $user = auth()->user();
        abort_unless($user && $user->activo, 403);
        $candidatos = $this->getInventariosCambioAreaParaFormato();
        $selId = filled($idStr ?? $this->formatoSeleccionadoCambioArea) ? (int) ($idStr ?? $this->formatoSeleccionadoCambioArea) : null;
        $inv = $selId !== null ? ($candidatos->firstWhere('id_inventario', $selId) ?? Inventario::find($selId)) : $candidatos->first();
        if (! $inv) {
            $this->notificarSinRegistrosFormato('No hay equipos con cambio de área que coincidan con los filtros.');

            return null;
        }
        abort_unless(ReportesFormatosQueryService::puedeDescargarPdfInventario($user, $inv), 403, 'No tienes permisos para descargar este documento.');

        return SigemPdfGenerator::descargarCambioArea($inv);
    }

    protected function descargarFormatoBajaSeleccion(?string $idStr)
    {
        $user = auth()->user();
        abort_unless($user && $user->activo && $user->can('viewAny', Inventario::class), 403);
        $candidatos = $this->getInventariosBajaParaFormato();
        if ($idStr !== null) {
            $inv = $candidatos->firstWhere('id_inventario', (int) $idStr) ?? Inventario::find((int) $idStr);
            abort_unless($inv !== null, 404);
            abort_unless(ReportesFormatosQueryService::puedeDescargarPdfInventario($user, $inv), 403, 'No tienes permisos para descargar este documento.');
            abort_unless(SigemBajaFormatHelper::esEstadoBaja($inv->estado), 404);

            return SigemPdfGenerator::descargarFormatoBaja($inv);
        }

        $ids = array_values(array_filter(array_map('intval', $this->formatosSeleccionadosBaja)));
        $bajas = (! empty($ids) ? $candidatos->whereIn('id_inventario', $ids) : $candidatos)
            ->filter(static fn (Inventario $inv): bool => ReportesFormatosQueryService::puedeDescargarPdfInventario($user, $inv))
            ->values();
        if ($bajas->isEmpty()) {
            $this->notificarSinRegistrosFormato('No hay equipos dados de baja o en solicitud que coincidan con los filtros.');

            return null;
        }
        if ($bajas->count() > SigemBajaFormatHelper::MAX_LOTE_BAJAS) {
            $bajas = $bajas->take(SigemBajaFormatHelper::MAX_LOTE_BAJAS)->values();
            Notification::make()->title('Lote limitado a ' . SigemBajaFormatHelper::MAX_LOTE_BAJAS . ' equipos')->body('Se generará el PDF con los primeros ' . SigemBajaFormatHelper::MAX_LOTE_BAJAS . ' equipos para optimizar el rendimiento.')->warning()->send();
        }

        return $bajas->count() === 1 ? SigemPdfGenerator::descargarFormatoBaja($bajas->first()) : SigemPdfGenerator::descargarFormatosBajaLote($bajas);
    }

    public function generarFormatosFiltrados()
    {
        return $this->descargarFormatoInstitucional($this->formatoFiltroTipo);
    }

    protected function notificarSinRegistrosFormato(string $mensaje): void
    {
        Notification::make()->title($mensaje)->warning()->send();
    }
}
