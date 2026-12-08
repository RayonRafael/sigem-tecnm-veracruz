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
            $esTablaVacia = $totalFilas === 0;
            $tieneFiltrosPrinc = $livewire->tieneFiltrosReportesActivos();
            $totalBasePrinc = $tieneFiltrosPrinc ? $livewire->getTotalSinFiltrosReportePrincipal($repId) : $totalFilas;
            $deptosPrinc = $livewire->departamentosParaFiltros;
            $conteoFiltrosPrinc = collect([
                $livewire->filtroSearch ?? '',
                $livewire->filtroDepartamentoId ?? '',
                $livewire->filtroAreaId ?? '',
                $livewire->filtroEstado ?? '',
                $livewire->filtroTipo ?? '',
                $livewire->filtroFechaDesde ?? '',
                $livewire->filtroFechaHasta ?? '',
            ])->filter(fn ($v) => filled($v))->count();
        @endphp

        {{-- Barra de filtros contextuales para Reportes Principales --}}
        <div class="sigem-filters-shell" x-data="{ filtersOpen: false }">
            <button type="button"
                    class="sigem-filters-mobile-toggle"
                    @click="filtersOpen = !filtersOpen"
                    :aria-expanded="filtersOpen ? 'true' : 'false'">
                <span>🔍 Filtros</span>
                @if ($conteoFiltrosPrinc > 0)
                    <span class="sigem-filters-active-count">{{ $conteoFiltrosPrinc }}</span>
                @endif
                <span class="sigem-filters-chevron" x-text="filtersOpen ? '▲' : '▼'">▼</span>
            </button>

            <div class="sigem-filter-toolbar sigem-filters-collapsible" :class="{ 'is-open': filtersOpen }">
                <div class="sigem-filter-group sigem-filter-search-group">
                    <input id="sigem-princ-search"
                           type="text"
                           wire:model.live.debounce.300ms="filtroSearch"
                           placeholder="🔍 Buscar en {{ mb_strtolower($tituloUi, 'UTF-8') }}..."
                           aria-label="Buscar en reporte principal"
                           class="sigem-filter-input sigem-filter-search-input">
                </div>

                @if ($repId !== 'movimientos_recientes')
                    <div class="sigem-filter-group">
                        <label for="sigem-princ-depto" class="sigem-filter-label">🏢 Depto:</label>
                        <select id="sigem-princ-depto"
                                wire:model.live="filtroDepartamentoId"
                                aria-label="Filtrar reporte principal por departamento"
                                class="sigem-filter-input {{ filled($livewire->filtroDepartamentoId) ? 'is-active' : '' }}"
                                style="min-width: 165px;">
                            <option value="">Todos los departamentos</option>
                            @foreach ($deptosPrinc as $idDepto => $nombreDepto)
                                <option value="{{ $idDepto }}">{{ $nombreDepto }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                @if (in_array($repId, ['inventario_categoria', 'equipos_area'], true))
                    <div class="sigem-filter-group">
                        <label for="sigem-princ-estado" class="sigem-filter-label">📌 Estado:</label>
                        <select id="sigem-princ-estado"
                                wire:model.live="filtroEstado"
                                aria-label="Filtrar por estado de inventario"
                                class="sigem-filter-input {{ filled($livewire->filtroEstado) ? 'is-active' : '' }}"
                                style="min-width: 150px;">
                            <option value="">Todos los estados</option>
                            @foreach (\App\Enums\EstadoInventario::options() as $ev => $el)
                                <option value="{{ $ev }}">{{ $el }}</option>
                            @endforeach
                        </select>
                    </div>
                @elseif ($repId === 'equipos_mantenimiento')
                    <div class="sigem-filter-group">
                        <label for="sigem-princ-estado-mant" class="sigem-filter-label">📌 Estado:</label>
                        <select id="sigem-princ-estado-mant"
                                wire:model.live="filtroEstado"
                                aria-label="Filtrar por estado de mantenimiento"
                                class="sigem-filter-input {{ filled($livewire->filtroEstado) ? 'is-active' : '' }}"
                                style="min-width: 145px;">
                            <option value="">Todos los estados</option>
                            @foreach (\App\Enums\EstadoMantenimiento::options() as $ev => $el)
                                <option value="{{ $ev }}">{{ $el }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sigem-filter-group">
                        <label for="sigem-princ-tipo-mant" class="sigem-filter-label">🔧 Tipo:</label>
                        <select id="sigem-princ-tipo-mant"
                                wire:model.live="filtroTipo"
                                aria-label="Filtrar por tipo de mantenimiento"
                                class="sigem-filter-input {{ filled($livewire->filtroTipo) ? 'is-active' : '' }}"
                                style="min-width: 135px;">
                            <option value="">Todos los tipos</option>
                            <option value="Preventivo">Preventivo</option>
                            <option value="Correctivo">Correctivo</option>
                            <option value="Mejora">Mejora</option>
                        </select>
                    </div>
                @elseif ($repId === 'equipos_baja_danados')
                    <div class="sigem-filter-group">
                        <label for="sigem-princ-estado-baja" class="sigem-filter-label">📌 Estado:</label>
                        <select id="sigem-princ-estado-baja"
                                wire:model.live="filtroEstado"
                                aria-label="Filtrar por estado de baja o daño"
                                class="sigem-filter-input {{ filled($livewire->filtroEstado) ? 'is-active' : '' }}"
                                style="min-width: 150px;">
                            <option value="">Todos</option>
                            <option value="Solicitud de baja">Solicitud de baja</option>
                            <option value="Dado de baja">Dado de baja</option>
                            <option value="Dañado">Dañado</option>
                        </select>
                    </div>
                @elseif ($repId === 'solicitudes_tipo_estado')
                    <div class="sigem-filter-group">
                        <label for="sigem-princ-estado-sol" class="sigem-filter-label">📌 Estado:</label>
                        <select id="sigem-princ-estado-sol"
                                wire:model.live="filtroEstado"
                                aria-label="Filtrar por estado de solicitud"
                                class="sigem-filter-input {{ filled($livewire->filtroEstado) ? 'is-active' : '' }}"
                                style="min-width: 140px;">
                            <option value="">Todos los estados</option>
                            @foreach (\App\Enums\EstadoSolicitud::options() as $ev => $el)
                                <option value="{{ $ev }}">{{ $el }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sigem-filter-group">
                        <label for="sigem-princ-tipo-sol" class="sigem-filter-label">📋 Movimiento:</label>
                        <select id="sigem-princ-tipo-sol"
                                wire:model.live="filtroTipo"
                                aria-label="Filtrar por tipo de movimiento"
                                class="sigem-filter-input {{ filled($livewire->filtroTipo) ? 'is-active' : '' }}"
                                style="min-width: 165px;">
                            <option value="">Todos los tipos</option>
                            <option value="Asignacion Permanente">Asignación Permanente</option>
                            <option value="Asignacion Temporal">Asignación Temporal</option>
                            <option value="Renta Externa">Renta Externa</option>
                        </select>
                    </div>
                @elseif ($repId === 'movimientos_recientes')
                    <div class="sigem-filter-group">
                        <label for="sigem-princ-accion" class="sigem-filter-label">⚡ Acción:</label>
                        <select id="sigem-princ-accion"
                                wire:model.live="filtroEstado"
                                aria-label="Filtrar por tipo de acción"
                                class="sigem-filter-input {{ filled($livewire->filtroEstado) ? 'is-active' : '' }}"
                                style="min-width: 145px;">
                            <option value="">Todas las acciones</option>
                            <option value="created">Creación</option>
                            <option value="updated">Actualización</option>
                            <option value="deleted">Eliminación</option>
                        </select>
                    </div>
                @endif

                @if (in_array($repId, ['equipos_mantenimiento', 'equipos_baja_danados', 'solicitudes_tipo_estado', 'movimientos_recientes'], true))
                    <div class="sigem-filter-group sigem-filter-fecha">
                        <label for="sigem-princ-desde" class="sigem-filter-label">📅 Desde:</label>
                        <input id="sigem-princ-desde" type="date" wire:model.live="filtroFechaDesde" aria-label="Fecha desde" class="sigem-filter-input">
                    </div>
                    <div class="sigem-filter-group sigem-filter-fecha">
                        <label for="sigem-princ-hasta" class="sigem-filter-label">📅 Hasta:</label>
                        <input id="sigem-princ-hasta" type="date" wire:model.live="filtroFechaHasta" aria-label="Fecha hasta" class="sigem-filter-input">
                    </div>
                @endif

                @if ($tieneFiltrosPrinc)
                    <span class="sigem-config-counter-badge">Mostrando {{ $totalFilas }} de {{ $totalBasePrinc }} resultados</span>
                    <button type="button"
                            wire:click="limpiarFiltrosNuevosReportes"
                            class="sigem-btn-export-csv"
                            style="color: #dc2626; border-color: #fca5a5; background: #fef2f2;">
                        ✕ Limpiar filtros
                    </button>
                @endif
            </div>
        </div>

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
                                wire:loading.attr="disabled"
                                class="sigem-btn-primary"
                                title="Descargar como archivo XLSX de Excel">
                            ↓ Excel
                        </button>
                        <button type="button"
                                wire:click="exportarReporte('{{ $repId }}', 'csv')"
                                wire:loading.attr="disabled"
                                class="sigem-rep-btn-sec"
                                title="Descargar como archivo CSV">
                            ↓ CSV
                        </button>
                    </div>
                </div>
            </div>

            {{-- LÍNEA 4: Tabla completa a todo el ancho, paginada de 10 en 10, o estado vacío amigable --}}
            @if (! $esTablaVacia)
                <div class="sigem-rep-table-wrap sigem-rep-principal-table-wrap">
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
                                <tr>
                                    <td class="sigem-col-id"><span class="sigem-td-folio">#{{ $numFila }}</span></td>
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
                    @if ($tieneFiltrosPrinc)
                        Mostrando {{ $totalFilas }} de {{ $totalBasePrinc }} resultados
                    @elseif ($totalFilas === 0)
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
