@props([
    'livewire',
    'esAdmin' => true,
    'listaReportes' => [],
    'notaVisibilidad' => '',
    'datosReportes' => [],
])

@php
    $porPagina = \App\Filament\Pages\ReportesPage::REPORTES_PRINCIPALES_POR_PAGINA;
    $listaColeccion = collect($listaReportes)->values();
    $primerReporteId = $listaColeccion->first()['id'] ?? null;
    $activoSolicitado = $livewire->reportePrincipalActivo ?? $primerReporteId;
    $activoId = $listaColeccion->contains('id', $activoSolicitado) ? $activoSolicitado : $primerReporteId;
    $repActivo = $listaColeccion->firstWhere('id', $activoId);
    $esColNum = fn (string $h): bool => (bool) preg_match('/^(cantidad|total|propio|rentado|disponible|en mantto|asignado|cambio|solicitud|pendiente|autorizado|entregado|rechazado)/u', mb_strtolower(trim($h), 'UTF-8'));
@endphp

<section class="sigem-rep-original-section" style="margin-bottom: 36px;">
    {{-- Pestañas horizontales ultra compactas de los 6 Reportes Principales en 1 línea SIN scroll --}}
    @if ($listaColeccion->isNotEmpty() && $repActivo)
        @php
            $coloresPrincipales = $livewire->getColoresSeccion('principales');
            $pillTexto = preg_match('/^(\d+)\s+de\s+(\d+)/', (string) $notaVisibilidad, $mVis)
                ? "({$mVis[1]} de {$mVis[2]} visibles SS)"
                : '';
            $etiquetasPestana = [
                'inventario_categoria' => 'Inventario por categoría',
                'equipos_area' => 'Distribución por área',
                'equipos_mantenimiento' => 'Equipos en mantenimiento',
                'equipos_baja_danados' => 'Solicitudes de baja',
                'solicitudes_tipo_estado' => 'Solic. de material',
                'movimientos_recientes' => 'Mov. SS',
            ];
        @endphp
        <div class="sigem-level2-bar sigem-level2-bar--single-row sigem-section-principales"
             style="--sigem-section-bg: {{ $coloresPrincipales['bg'] }}; --sigem-section-color: {{ $coloresPrincipales['color'] }}; --sigem-section-text: {{ $coloresPrincipales['text'] }};">
            <div class="sigem-level2-breadcrumb"
                 aria-label="Sección activa: Principales"
                 title="{{ $notaVisibilidad }}">
                <span>📋</span>
                <span>Principales</span>
                @if ($pillTexto !== '')
                    <span class="sigem-level2-breadcrumb-pill">{{ $pillTexto }}</span>
                @endif
            </div>

            <div class="sigem-subtabs-bar sigem-level2-tabs sigem-principales-tabs sigem-level2-tabs--compact" role="tablist" aria-label="Reportes Principales">
                @foreach ($listaColeccion as $rep)
                    @php
                        $repId = $rep['id'];
                        $esActiva = $repId === $activoId;
                        $datosTab = $datosReportes[$repId] ?? ['rows' => []];
                        $conteoTab = count($datosTab['rows'] ?? []);
                        $tituloTab = $datosTab['titulo_ui'] ?? ($rep['titulo_ui'] ?? $rep['titulo']);
                        $labelTab = $etiquetasPestana[$repId] ?? $tituloTab;
                    @endphp
                    <button type="button"
                            role="tab"
                            aria-selected="{{ $esActiva ? 'true' : 'false' }}"
                            wire:key="sigem-principal-tab-{{ $repId }}"
                            wire:click="cambiarReportePrincipal('{{ $repId }}')"
                            title="{{ $tituloTab }} ({{ $conteoTab }})"
                            class="sigem-subtab-btn sigem-level2-btn {{ $esActiva ? 'is-active' : '' }}">
                        <span class="sigem-level2-btn-label">{{ $rep['emoji'] }} {{ $labelTab }}</span>
                        @if ($labelTab !== $tituloTab)
                            <span class="sr-only">{{ $rep['emoji'] }} {{ $tituloTab }}</span>
                        @endif
                        <span class="sigem-subtab-count">({{ $conteoTab }})</span>
                    </button>
                @endforeach
            </div>
        </div>

        {{-- Contenido de la pestaña activa (solo 1 reporte visible a la vez) --}}
        @php
            $repId = $repActivo['id'];
            $esVisible = $livewire->visibilidadServicioSocial[$repId] ?? false;
            $datos = $datosReportes[$repId] ?? ['headers' => [], 'rows' => []];
            $headers = $datos['headers'] ?? [];
            $todasFilas = $datos['rows'] ?? [];
            $totalFilas = count($todasFilas);
            $totalPaginas = max(1, (int) ceil($totalFilas / $porPagina));
            $paginaActual = min($totalPaginas, max(1, $livewire->getPaginaReportePrincipal($repId)));
            $offset = ($paginaActual - 1) * $porPagina;
            $filasPagina = array_slice($todasFilas, $offset, $porPagina);
            $desde = $totalFilas > 0 ? $offset + 1 : 0;
            $hasta = min($totalFilas, $offset + count($filasPagina));

            $tituloUi = $datos['titulo_ui'] ?? ($repActivo['titulo_ui'] ?? $repActivo['titulo']);
            $resumenInline = $datos['resumen_inline'] ?? \App\Support\SigemLegacyReportBuilder::computeResumenInline($repId, $todasFilas);
            $descCorta = $datos['descripcion_corta'] ?? ($repActivo['descripcion_corta'] ?? ($repActivo['descripcion'] ?? ''));
            $emptyState = $datos['empty_state'] ?? \App\Support\SigemLegacyReportBuilder::getEmptyStatePrincipales($repId);
            $esTablaVacia = $totalFilas === 0
                || ($repId === 'solicitudes_tipo_estado' && array_sum(array_map(
                    fn ($r) => (int) preg_replace('/[^0-9]/', '', strip_tags((string) (is_array($r) ? ($r['total'] ?? 0) : 0))),
                    $todasFilas
                )) === 0);
        @endphp

        <div class="sigem-rep-card sigem-principal-panel"
             role="tabpanel"
             wire:key="sigem-principal-panel-{{ $repId }}">
            {{-- LÍNEA 1 y 2: Título + resumen inline + descripción --}}
            <div class="sigem-principal-panel-head">
                <div class="sigem-principal-title-row">
                    <span class="sigem-rep-ico sigem-principal-ico">{{ $repActivo['emoji'] }}</span>
                    <h3 class="sigem-principal-title">{{ $tituloUi }}</h3>
                    @if (! empty($resumenInline))
                        <span class="sigem-rep-acc-summary">{{ $resumenInline }}</span>
                    @endif
                </div>
                @if (! empty($descCorta))
                    <p class="sigem-principal-desc">{{ $descCorta }}</p>
                @endif
            </div>

            {{-- LÍNEA 3: Toggle SS + Excel / CSV --}}
            <div class="sigem-rep-acc-toolbar">
                <div class="sigem-rep-foot sigem-rep-principal-controls" style="border-top: none; padding-top: 0;">
                    @if ($esAdmin)
                        <label class="sigem-sw" title="Activar o desactivar visibilidad para Servicio Social">
                            <input type="checkbox"
                                   wire:click="toggleVisibilidad('{{ $repId }}')"
                                   @checked($esVisible)>
                            <span class="sigem-sw-ui"></span>
                            <span class="sigem-sw-l">Visible para Servicio Social</span>
                        </label>
                    @else
                        <span class="sigem-pill ok" style="font-size: 13px;">✓ Autorizado</span>
                    @endif

                    <div style="display: inline-flex; align-items: center; gap: 8px;">
                        <button type="button"
                                wire:click="exportarReporte('{{ $repId }}', 'xlsx')"
                                class="sigem-btn-primary"
                                title="Descargar como archivo XLSX de Excel">
                            ↓ Excel
                        </button>
                        <button type="button"
                                wire:click="exportarReporte('{{ $repId }}', 'csv')"
                                class="sigem-rep-btn-sec"
                                title="Descargar como archivo CSV">
                            ↓ CSV
                        </button>
                    </div>
                </div>
            </div>

            {{-- LÍNEA 4: Tabla completa a todo el ancho, paginada de 10 en 10, o estado vacío amigable --}}
            @if (! $esTablaVacia)
                @php
                    $mostrarColumnaNum = in_array($repId, ['inventario_categoria', 'movimientos_recientes'], true);
                @endphp
                <div class="sigem-rep-table-wrap sigem-rep-principal-table-wrap">
                    <table class="sigem-rep-table sigem-rep-principal-table">
                        <thead>
                            <tr>
                                @if ($mostrarColumnaNum)
                                    <th class="sigem-col-id">#</th>
                                @endif
                                @foreach ($headers as $header)
                                    <th class="{{ $esColNum($header) ? 'sigem-col-num' : '' }}">{{ $header }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($filasPagina as $rowIdx => $row)
                                @php $numFila = $offset + $rowIdx + 1; @endphp
                                <tr>
                                    @if ($mostrarColumnaNum)
                                        <td class="sigem-col-id"><span class="sigem-td-folio">#{{ $numFila }}</span></td>
                                    @endif
                                    @foreach (array_values((array) $row) as $cIdx => $celda)
                                        @php $hdr = $headers[$cIdx] ?? ''; @endphp
                                        <td class="{{ $esColNum($hdr) ? 'sigem-col-num' : '' }}">{!! $celda !!}</td>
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

            {{-- Pie del reporte: conteo y paginación (10 por tabla) --}}
            <div class="sigem-rep-principal-footer">
                <div class="sigem-rep-meta">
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
                                wire:click="cambiarPaginaReportePrincipal('{{ $repId }}', {{ $paginaActual - 1 }})"
                                @disabled($paginaActual <= 1)
                                class="sigem-rep-page-btn">
                            ← Anterior
                        </button>
                        <span class="sigem-rep-page-indicator">
                            Página {{ $paginaActual }} de {{ $totalPaginas }}
                        </span>
                        <button type="button"
                                wire:click="cambiarPaginaReportePrincipal('{{ $repId }}', {{ $paginaActual + 1 }})"
                                @disabled($paginaActual >= $totalPaginas)
                                class="sigem-rep-page-btn">
                            Siguiente →
                        </button>
                    </div>
                @endif
            </div>
        </div>
    @else
        <div class="sigem-rep-empty" style="padding: 32px; text-align: center; background: white; border-radius: 12px; border: 1px solid var(--sig-border);">
            No hay reportes autorizados actualmente por el Administrador.
        </div>
    @endif
</section>
