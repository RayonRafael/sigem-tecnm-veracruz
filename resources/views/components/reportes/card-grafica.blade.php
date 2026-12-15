@props([
    'rep',
    'livewire',
    'esAdmin' => true,
    'esInicialmenteAbierto' => true,
])

@php
    $repId = $rep['id'];
    $porPagina = \App\Filament\Pages\ReportesPage::NUEVOS_REPORTES_POR_PAGINA;
    $esVisible = $livewire->visibilidadServicioSocial[$repId] ?? true;

    $headers = $rep['headers'] ?? [];
    $todasFilas = $rep['rows'] ?? [];
    $totalFilas = count($todasFilas);
    $totalPaginas = max(1, (int) ceil($totalFilas / $porPagina));
    $paginaActual = min($totalPaginas, max(1, $livewire->getPaginaNuevoReporte($repId)));
    $offset = ($paginaActual - 1) * $porPagina;
    $filasPagina = array_slice($todasFilas, $offset, $porPagina);
    $desde = $totalFilas > 0 ? $offset + 1 : 0;
    $hasta = min($totalFilas, $offset + count($filasPagina));

    $chartType = $rep['chart']['type'] ?? 'bar';
    $isPieOrDonut = in_array($chartType, ['pie', 'doughnut'], true);
    $isHorizontalBar = ($rep['chart']['options']['indexAxis'] ?? 'x') === 'y';
    $dataLoaded = (bool) ($rep['data_loaded'] ?? true);

    $rawChartData = $rep['chart']['datasets'][0]['data'] ?? [];
    $esVacio = ! $dataLoaded || $totalFilas === 0 || (count($rawChartData) === 1 && ($rawChartData[0] === 0 || ($rep['chart']['labels'][0] ?? '') === 'Sin registros'));
    $datosGrafica = $esVacio ? [] : $rawChartData;
    $numPuntos = count($datosGrafica);
    $chartHash = md5(json_encode($rep['chart'] ?? []));

    if ($isPieOrDonut) {
        $canvasHeight = 400;
    } elseif ($isHorizontalBar) {
        // Altura dinámica sin scroll interno: max(350, cantidad_items × 40 + 120)
        $canvasHeight = max(350, $numPuntos * 40 + 120);
    } else {
        $canvasHeight = 360;
    }

    $tituloUi = $rep['titulo_ui'] ?? $rep['titulo'];
    $tituloLegacy = $rep['titulo'] ?? $tituloUi;
    $resumenInline = $rep['resumen_inline'] ?? ("· {$totalFilas} registros");
    $descCorta = $rep['descripcion_corta'] ?? ($rep['descripcion'] ?? '');
    $notaGrafica = $rep['nota_grafica'] ?? null;
    $emptyState = $rep['empty_state'] ?? \App\Support\SigemReportExporter::getEmptyState($repId);

    $esColNum = fn (string $h): bool => (bool) preg_match('/^(cantidad|total|propios|rentados|solicitudes|completadas|pendientes|porcentaje|%|días|dias|mín|min|máx|max|equipos|deptos|áreas|areas|usuarios|acciones|costo|año|frecuencia)/u', mb_strtolower(trim($h), 'UTF-8'))
        || str_contains(mb_strtolower($h, 'UTF-8'), 'cantidad')
        || str_contains(mb_strtolower($h, 'UTF-8'), 'porcentaje')
        || str_contains(mb_strtolower($h, 'UTF-8'), 'días');
@endphp

<div class="sigem-rep-card sigem-principal-panel sigem-chart-card"
     role="tabpanel"
     wire:key="sigem-new-chart-{{ $repId }}">
    {{-- LÍNEA 1 y 2: Título + resumen inline + descripción siempre visible --}}
    <div class="sigem-principal-panel-head">
        <div class="sigem-principal-title-row">
            <span class="sigem-rep-ico sigem-principal-ico">{{ $rep['emoji'] }}</span>
            <h2 class="sigem-principal-title">{{ $tituloUi }}</h2>
            @if ($tituloLegacy !== $tituloUi)
                <span class="sr-only">{{ $tituloLegacy }}</span>
            @endif
            @if (! empty($resumenInline))
                <span class="sigem-rep-acc-summary">{{ $resumenInline }}</span>
            @endif
        </div>
        @if (! empty($descCorta))
            <p class="sigem-principal-desc">{{ $descCorta }}</p>
        @endif
    </div>

    {{-- CONTENEDOR CANVAS DE ANCHO COMPLETO SIN SCROLL INTERNO (crece según los datos) --}}
    <div class="sigem-hybrid-chart-body"
         wire:ignore
         wire:key="sigem-chart-box-{{ $repId }}-{{ $chartHash }}"
         x-data="sigemChartComponent(@js($rep['chart'] ?? null))"
         x-init="initChart(); $nextTick(() => ensureRendered());">
        @if (! $dataLoaded)
            <div class="sin-grafica" role="status" aria-live="polite" style="padding: 28px; text-align: center; color: #64748b; background: #f8fafc; border-radius: 8px; border: 1px dashed #cbd5e1; font-size: 13.5px; display:flex; align-items:center; justify-content:center; gap:8px;">
                <svg class="sigem-btn-spinner" viewBox="0 0 24 24" fill="none" style="width:16px;height:16px;" aria-hidden="true">
                    <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" opacity="0.25"></circle>
                    <path d="M4 12a8 8 0 018-8" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path>
                </svg>
                <span>Cargando datos de la gráfica...</span>
            </div>
        @elseif ($numPuntos > 0)
            <div class="sigem-chart-canvas-wrap {{ $isPieOrDonut ? 'sigem-chart-radial-wrap' : 'sigem-chart-wide-wrap' }}"
                 style="min-height: {{ $canvasHeight }}px; height: {{ $canvasHeight }}px; position: relative; overflow: visible;">
                <canvas x-ref="canvas" role="img" aria-label="Gráfica: {{ $tituloUi }}"></canvas>
            </div>
        @else
            <div class="sin-grafica" style="padding: 24px; text-align: center; color: #64748b; background: #f8fafc; border-radius: 8px; border: 1px dashed #cbd5e1; font-size: 13.5px;">
                📊 Datos insuficientes para gráfica
            </div>
        @endif

        @if (! empty($notaGrafica))
            <div class="sigem-chart-note">
                <span>📌</span>
                <span><strong>Nota:</strong> {{ $notaGrafica }}</span>
            </div>
        @endif
    </div>

    {{-- LÍNEA 3: Controles arriba de la tabla: Toggle SS + Excel + CSV --}}
    <div class="sigem-hybrid-chart-controls">
        @if ($esAdmin)
            @if ($livewire->esReporteSoloAdmin($repId))
                <span class="sigem-pill" style="font-size: 12.5px; background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1;" title="Este reporte es exclusivo de Administrador y no se muestra a Servicio Social">🔒 Solo Administrador</span>
            @else
                <label class="sigem-sw" title="Activar o desactivar visibilidad para Servicio Social">
                    <input type="checkbox"
                           wire:click="toggleVisibilidad('{{ $repId }}')"
                           @checked($esVisible)>
                    <span class="sigem-sw-ui"></span>
                    <span class="sigem-sw-l">Visible para Servicio Social</span>
                </label>
            @endif
        @else
            <span class="sigem-pill ok" style="font-size: 12.5px;">✓ Autorizado</span>
        @endif

        <div style="display: inline-flex; align-items: center; gap: 8px;">
            <button type="button"
                    wire:click="exportarNuevoReporte('{{ $repId }}', 'xlsx')"
                    wire:loading.attr="disabled"
                    wire:target="exportarNuevoReporte('{{ $repId }}', 'xlsx')"
                    class="sigem-btn-primary"
                    title="Descargar como archivo XLSX de Excel">
                <span wire:loading.remove wire:target="exportarNuevoReporte('{{ $repId }}', 'xlsx')">↓ Excel</span>
                <span wire:loading wire:target="exportarNuevoReporte('{{ $repId }}', 'xlsx')" class="sigem-btn-loading-content">Generando...</span>
            </button>
            <button type="button"
                    wire:click="exportarNuevoReporte('{{ $repId }}', 'csv')"
                    wire:loading.attr="disabled"
                    wire:target="exportarNuevoReporte('{{ $repId }}', 'csv')"
                    class="sigem-rep-btn-sec"
                    title="Descargar como archivo CSV">
                <span wire:loading.remove wire:target="exportarNuevoReporte('{{ $repId }}', 'csv')">↓ CSV</span>
                <span wire:loading wire:target="exportarNuevoReporte('{{ $repId }}', 'csv')" class="sigem-btn-loading-content">Generando...</span>
            </button>
        </div>
    </div>

    {{-- LÍNEA 4: TABLA COMPLETA CON IDs SECUENCIALES (#1, #2, ...) O ESTADO VACÍO AMIGABLE --}}
    @if ($totalFilas > 0)
        <div class="sigem-rep-table-wrap sigem-hybrid-chart-table-wrap">
            <table class="sigem-rep-table sigem-rep-principal-table">
                <thead>
                    <tr>
                        <th class="sigem-col-id">#</th>
                        @foreach ($headers as $header)
                            <th class="{{ $esColNum($header) ? 'sigem-col-num' : '' }}">{{ $header }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($filasPagina as $rowIdx => $row)
                        @php $numFila = $offset + $rowIdx + 1; @endphp
                        <tr wire:key="rep-chart-row-{{ $repId }}-{{ $paginaActual }}-{{ $rowIdx }}-{{ md5(json_encode($row)) }}">
                            <td class="sigem-col-id"><span class="sigem-td-folio">#{{ $numFila }}</span></td>
                            @foreach (array_values((array) $row) as $cIdx => $celda)
                                <x-reportes.tabla-celda :header="$headers[$cIdx] ?? ''" :valor="$celda" :rowNumber="$numFila" />
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="sigem-empty-state">
            <div class="sigem-empty-icon">{{ $emptyState['icono'] }}</div>
            <div class="sigem-empty-title">{{ $emptyState['titulo'] }}</div>
            <div class="sigem-empty-desc">{{ $emptyState['descripcion'] }}</div>
        </div>
    @endif

    {{-- Pie con conteo y paginación (10 por página) --}}
    <div class="sigem-rep-principal-footer">
        <div class="sigem-rep-meta" aria-live="polite">
            @if ($totalFilas === 0)
                Mostrando 0 de 0 registros
            @elseif ($totalFilas <= $porPagina)
                Mostrando {{ $totalFilas }} de {{ $totalFilas }} {{ $totalFilas === 1 ? 'registro' : 'registros' }}
            @else
                Mostrando {{ $desde }}–{{ $hasta }} de {{ $totalFilas }} registros
            @endif
        </div>

        @if ($totalPaginas > 1)
            <div class="sigem-rep-principal-pagination">
                <button type="button"
                        wire:click="cambiarPaginaNuevoReporte('{{ $repId }}', {{ $paginaActual - 1 }})"
                        @disabled($paginaActual <= 1)
                        class="sigem-rep-page-btn">
                    ← Anterior
                </button>
                <span class="sigem-rep-page-indicator">
                    Página {{ $paginaActual }} de {{ $totalPaginas }}
                </span>
                <button type="button"
                        wire:click="cambiarPaginaNuevoReporte('{{ $repId }}', {{ $paginaActual + 1 }})"
                        @disabled($paginaActual >= $totalPaginas)
                        class="sigem-rep-page-btn">
                    Siguiente →
                </button>
            </div>
        @endif
    </div>
</div>
