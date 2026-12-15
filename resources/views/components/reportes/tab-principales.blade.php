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
            $areasPrinc = $livewire->areasParaFiltros;
            $tiposPrinc = $livewire->tiposEquipoParaFiltros;
            $usaFechasPrinc = in_array($repId, ['equipos_mantenimiento', 'equipos_baja_danados', 'solicitudes_tipo_estado', 'movimientos_recientes'], true);

            // Filtros en encabezados SOLO en columnas categóricas reales de cada tabla
            $resolverFiltroColPrinc = function (string $header) use ($repId, $deptosPrinc, $areasPrinc, $tiposPrinc, $livewire): ?array {
                if ($repId === 'inventario_categoria') {
                    return null; // Tabla agregada de conteos: 0 filtros por columna
                }
                $norm = mb_strtolower(trim($header), 'UTF-8');

                if (in_array($norm, ['departamento', 'depto'], true)) {
                    return [
                        'model' => 'filtroDepartamentoId',
                        'all' => 'Todos',
                        'options' => $deptosPrinc,
                        'active' => filled($livewire->filtroDepartamentoId ?? null),
                        'aria' => 'Filtrar por departamento',
                    ];
                }
                if (($norm === 'área' || $norm === 'area') && in_array($repId, ['equipos_mantenimiento', 'equipos_baja_danados'], true)) {
                    return [
                        'model' => 'filtroAreaId',
                        'all' => 'Todas',
                        'options' => $areasPrinc,
                        'active' => filled($livewire->filtroAreaId ?? null),
                        'aria' => 'Filtrar por área',
                    ];
                }
                if (($norm === 'categoría' || $norm === 'categoria') && in_array($repId, ['equipos_mantenimiento', 'equipos_baja_danados'], true) && ! empty($tiposPrinc)) {
                    return [
                        'model' => 'filtroTipo',
                        'all' => 'Todas',
                        'options' => $tiposPrinc,
                        'active' => filled($livewire->filtroTipo ?? null),
                        'aria' => 'Filtrar por categoría',
                    ];
                }
                if ($norm === 'tipo propiedad' && in_array($repId, ['equipos_mantenimiento', 'equipos_baja_danados'], true)) {
                    return [
                        'model' => 'filtroPropiedad',
                        'all' => 'Todos',
                        'options' => ['Propio' => 'Propio', 'Rentado' => 'Rentado'],
                        'active' => filled($livewire->filtroPropiedad ?? null),
                        'aria' => 'Filtrar por tipo de propiedad',
                    ];
                }
                if ($norm === 'tipo' && $repId === 'solicitudes_tipo_estado') {
                    return [
                        'model' => 'filtroTipo',
                        'all' => 'Todos',
                        'options' => \App\Enums\TipoMovimientoSolicitud::options(),
                        'active' => filled($livewire->filtroTipo ?? null),
                        'aria' => 'Filtrar por tipo de movimiento',
                    ];
                }
                if ($norm === 'acción' && $repId === 'movimientos_recientes') {
                    return [
                        'model' => 'filtroEstado',
                        'all' => 'Todas',
                        'options' => $livewire->accionesActividadParaFiltros,
                        'active' => filled($livewire->filtroEstado ?? null),
                        'aria' => 'Filtrar por acción',
                    ];
                }
                if ($norm === 'usuario' && $repId === 'movimientos_recientes') {
                    return [
                        'model' => 'filtroUsuarioId',
                        'all' => 'Todos',
                        'options' => $livewire->usuariosParaFiltros,
                        'active' => filled($livewire->filtroUsuarioId ?? null),
                        'aria' => 'Filtrar por usuario',
                    ];
                }

                return null;
            };

            $conteoColPrinc = collect([
                $livewire->filtroDepartamentoId ?? '',
                $livewire->filtroAreaId ?? '',
                $livewire->filtroEstado ?? '',
                $livewire->filtroTipo ?? '',
                $livewire->filtroPropiedad ?? '',
                $livewire->filtroUsuarioId ?? '',
            ])->filter(fn ($v) => filled($v))->count();
        @endphp

        {{-- Barra superior limpia: búsqueda global + fechas (cronológicos) + quitar filtros --}}
        <div class="sigem-filters-shell" x-data="{ mobileColsOpen: false }">
            <div class="sigem-filter-toolbar">
                <div class="sigem-filter-group sigem-filter-search-group">
                    <input id="sigem-princ-search"
                           type="text"
                           wire:model.live.debounce.300ms="filtroSearch"
                           placeholder="🔍 Buscar en {{ mb_strtolower($tituloUi, 'UTF-8') }}..."
                           aria-label="Buscar en reporte principal"
                           class="sigem-filter-input sigem-filter-search-input">
                </div>

                @if ($usaFechasPrinc)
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
                            class="sigem-btn sigem-btn--danger-ghost sigem-btn--sm">
                        Quitar filtros
                    </button>
                @endif
            </div>

            {{-- En móvil (<= 767px), acordeón de filtros de columna solo en tablas que los usan --}}
            @if ($repId !== 'inventario_categoria')
                <div class="sigem-mobile-col-filters">
                    <button type="button"
                            class="sigem-filters-mobile-toggle"
                            @click="mobileColsOpen = !mobileColsOpen"
                            :aria-expanded="mobileColsOpen ? 'true' : 'false'">
                        <span>🎛 Filtros por columna</span>
                        @if ($conteoColPrinc > 0)
                            <span class="sigem-filters-active-count">{{ $conteoColPrinc }}</span>
                        @endif
                        <span class="sigem-filters-chevron" x-text="mobileColsOpen ? '▲' : '▼'">▼</span>
                    </button>
                    <div class="sigem-mobile-col-drawer" :class="{ 'is-open': mobileColsOpen }">
                        @if (in_array($repId, ['equipos_area', 'equipos_mantenimiento', 'equipos_baja_danados'], true))
                            <select wire:model.live="filtroDepartamentoId" aria-label="Departamento (móvil)" class="sigem-filter-input {{ filled($livewire->filtroDepartamentoId) ? 'is-active' : '' }}">
                                <option value="">Todos los departamentos</option>
                                @foreach ($deptosPrinc as $idDepto => $nombreDepto)
                                    <option value="{{ $idDepto }}">{{ $nombreDepto }}</option>
                                @endforeach
                            </select>
                        @endif
                        @if (in_array($repId, ['equipos_mantenimiento', 'equipos_baja_danados'], true))
                            <select wire:model.live="filtroTipo" aria-label="Categoría (móvil)" class="sigem-filter-input {{ filled($livewire->filtroTipo) ? 'is-active' : '' }}">
                                <option value="">Todas las categorías</option>
                                @foreach ($tiposPrinc as $tipoId => $tipoNom)
                                    <option value="{{ $tipoId }}">{{ $tipoNom }}</option>
                                @endforeach
                            </select>
                            <select wire:model.live="filtroAreaId" aria-label="Área (móvil)" class="sigem-filter-input {{ filled($livewire->filtroAreaId) ? 'is-active' : '' }}">
                                <option value="">Todas las áreas</option>
                                @foreach ($areasPrinc as $idArea => $nombreArea)
                                    <option value="{{ $idArea }}">{{ $nombreArea }}</option>
                                @endforeach
                            </select>
                            <select wire:model.live="filtroPropiedad" aria-label="Tipo Propiedad (móvil)" class="sigem-filter-input {{ filled($livewire->filtroPropiedad) ? 'is-active' : '' }}">
                                <option value="">Propiedad: Todos</option>
                                <option value="Propio">Propio</option>
                                <option value="Rentado">Rentado</option>
                            </select>
                        @endif
                        @if ($repId === 'solicitudes_tipo_estado')
                            <select wire:model.live="filtroTipo" aria-label="Tipo movimiento (móvil)" class="sigem-filter-input {{ filled($livewire->filtroTipo) ? 'is-active' : '' }}">
                                <option value="">Todos los tipos</option>
                                @foreach (\App\Enums\TipoMovimientoSolicitud::options() as $tmVal => $tmLbl)
                                    <option value="{{ $tmVal }}">{{ $tmLbl }}</option>
                                @endforeach
                            </select>
                        @elseif ($repId === 'movimientos_recientes')
                            <select wire:model.live="filtroUsuarioId" aria-label="Usuario (móvil)" class="sigem-filter-input {{ filled($livewire->filtroUsuarioId) ? 'is-active' : '' }}">
                                <option value="">Todos los usuarios</option>
                                @foreach ($livewire->usuariosParaFiltros as $uid => $uname)
                                    <option value="{{ $uid }}">{{ $uname }}</option>
                                @endforeach
                            </select>
                            <select wire:model.live="filtroEstado" aria-label="Acción (móvil)" class="sigem-filter-input {{ filled($livewire->filtroEstado) ? 'is-active' : '' }}">
                                <option value="">Todas las acciones</option>
                                @foreach ($livewire->accionesActividadParaFiltros as $accVal => $accLbl)
                                    <option value="{{ $accVal }}">{{ $accLbl }}</option>
                                @endforeach
                            </select>
                        @endif
                    </div>
                </div>
            @endif
        </div>

        <div class="sigem-rep-card sigem-principal-panel"
             role="tabpanel"
             wire:key="sigem-principal-panel-{{ $repId }}">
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

            <div class="sigem-rep-acc-toolbar">
                <div class="sigem-rep-foot sigem-rep-principal-controls" style="border-top: none; padding-top: 0;">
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

            @if (! $esTablaVacia || $tieneFiltrosPrinc)
                <div class="sigem-rep-table-wrap sigem-rep-principal-table-wrap">
                    <table class="sigem-rep-table sigem-rep-principal-table sigem-table">
                        <thead>
                            <tr>
                                <th class="sigem-col-id">#</th>
                                @foreach ($headers as $header)
                                    @php $colFilter = $resolverFiltroColPrinc((string) $header); @endphp
                                    <th class="{{ $esColNum($header) ? 'sigem-col-num' : '' }} {{ $colFilter ? 'sigem-th-filterable' : '' }}">
                                        <span class="sigem-th-label">{{ $header }}</span>
                                        @if ($colFilter)
                                            <select class="sigem-col-filter {{ $colFilter['active'] ? 'is-active' : '' }}"
                                                    wire:model.live="{{ $colFilter['model'] }}"
                                                    aria-label="{{ $colFilter['aria'] }}">
                                                <option value="">{{ $colFilter['all'] }}</option>
                                                @foreach ($colFilter['options'] as $optVal => $optLbl)
                                                    <option value="{{ $optVal }}">{{ $optLbl }}</option>
                                                @endforeach
                                            </select>
                                        @endif
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($filasPagina as $rowIdx => $row)
                                @php $numFila = $offset + $rowIdx + 1; @endphp
                                <tr>
                                    <td class="sigem-col-id"><span class="sigem-td-folio">#{{ $numFila }}</span></td>
                                    @foreach (array_values((array) $row) as $cIdx => $celda)
                                        @php $hdr = $headers[$cIdx] ?? ''; @endphp
                                        <td class="{{ $esColNum($hdr) ? 'sigem-col-num' : '' }}">{!! $celda !!}</td>
                                    @endforeach
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ count($headers) + 1 }}" style="text-align: center; padding: 28px 16px; color: var(--sig-muted);">
                                        🔍 Sin coincidencias para los filtros actuales. Pulsa <strong>Quitar filtros</strong> para ver todos los registros.
                                    </td>
                                </tr>
                            @endforelse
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
