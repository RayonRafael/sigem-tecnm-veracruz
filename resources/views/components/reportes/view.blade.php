@props([
    'panel' => 'admin',
    'livewire',
])

@php
    $esAdmin = $panel === 'admin';
    $pestanaActual = $livewire->pestanaPrincipal ?? 'principales';
    $esPestanaPrincipales = in_array($pestanaActual, ['principales', 'reportes'], true);
    $esPestanaFormatos = $pestanaActual === 'formatos';
    $esSeccionReporte = in_array($pestanaActual, \App\Filament\Pages\ReportesPage::SECCIONES_REPORTES, true)
        || in_array($pestanaActual, ['nuevos', 'nuevos_reportes'], true);
    $seccionActiva = in_array($pestanaActual, \App\Filament\Pages\ReportesPage::SECCIONES_REPORTES, true)
        ? $pestanaActual
        : ($livewire->subpestanaReportes ?? 'inventario');
    $pestanasNivel1 = $livewire->getPestanasPrincipalesUi();
@endphp

@once
    <link rel="stylesheet" href="{{ asset('css/sigem-reportes.css') }}?v={{ file_exists(public_path('css/sigem-reportes.css')) ? filemtime(public_path('css/sigem-reportes.css')) : 1 }}">
@endonce

<div class="sigem-professional">
    {{-- Encabezado institucional SIGEM --}}
    <div class="sigem-rep-header">
        @if ($esAdmin)
            <h1>📊 Reportes</h1>
            <p>Genera reportes del inventario y decide cuáles puede consultar Servicio Social.</p>
        @else
            <div style="display: flex; align-items: center; gap: 10px;">
                <h1>📊 Reportes</h1>
                <span class="sigem-pill ok">✓ Autorizado</span>
            </div>
            <p>Consulta métricas, estadísticas y reportes autorizados del Centro de Cómputo.</p>
        @endif
    </div>

    {{-- ======================================================== --}}
    {{-- NIVEL 1: 8 PESTAÑAS PRINCIPALES (SIN "NUEVOS REPORTES")  --}}
    {{-- ======================================================== --}}
    <div class="sigem-subtabs-bar sigem-level1-tabs" role="tablist" aria-label="Secciones de Reportes">
        @foreach ($pestanasNivel1 as $clave => $tabInfo)
            @php
                $esActiva = ($esPestanaPrincipales && $clave === 'principales')
                    || ($esPestanaFormatos && $clave === 'formatos')
                    || ($esSeccionReporte && $clave === $seccionActiva);
            @endphp
            <button type="button"
                    role="tab"
                    aria-selected="{{ $esActiva ? 'true' : 'false' }}"
                    wire:key="sigem-main-tab-{{ $clave }}"
                    wire:click="cambiarPestanaPrincipal('{{ $clave }}')"
                    title="{{ $tabInfo['label'] }} ({{ $tabInfo['count'] }})"
                    class="sigem-subtab-btn sigem-level1-btn {{ $clave === 'graficas' ? 'is-graficas' : '' }} {{ $esActiva ? 'is-active' : '' }}">
                <span class="sigem-subtab-emoji">{{ $tabInfo['emoji'] }}</span>
                <span class="sigem-level1-label">{{ $tabInfo['label_short'] }}</span>
                @if ($clave === 'formatos')
                    <span class="sr-only">Formatos Institucionales (PDF) — Entrega de Equipo, Orden de Trabajo, Lista Verificación, Trámite de Baja, Descargar seleccionados</span>
                @endif
            </button>
        @endforeach
    </div>

    {{-- ======================================================== --}}
    {{-- SECCIÓN 1: REPORTES PRINCIPALES (6 pestañas nivel 2)     --}}
    {{-- ======================================================== --}}
    @if ($esPestanaPrincipales)
        @php
            $reportes = $livewire->getReportes();
            if ($esAdmin) {
                $listaReportes = $reportes;
                $totalVisibles = collect($reportes)->filter(fn ($r) => $livewire->visibilidadServicioSocial[$r['id']] ?? false)->count();
                $notaVisibilidad = "{$totalVisibles} de " . count($reportes) . ' reportes visibles para Servicio Social';
            } else {
                $listaReportes = collect($reportes)->filter(fn ($r) => $livewire->visibilidadServicioSocial[$r['id']] ?? false)->values();
                $notaVisibilidad = $listaReportes->count() . ' de ' . count($reportes) . ' reportes autorizados para Servicio Social';
            }
            $datosReportes = [];
            foreach ($listaReportes as $repItem) {
                $datosReportes[$repItem['id']] = $livewire->getDatosReporte($repItem['id']);
            }
        @endphp

        <x-reportes.tab-principales
            :livewire="$livewire"
            :esAdmin="$esAdmin"
            :listaReportes="$listaReportes"
            :notaVisibilidad="$notaVisibilidad"
            :datosReportes="$datosReportes"
        />
    @endif

    {{-- ======================================================== --}}
    {{-- SECCIÓN 2: FORMATOS INSTITUCIONALES (PDF)                --}}
    {{-- ======================================================== --}}
    @if ($esPestanaFormatos)
        <x-reportes.tab-formatos
            :livewire="$livewire"
            :pestanaFormatoActiva="$livewire->pestanaFormatoActiva ?? 'entrega'"
        />
    @endif

    {{-- ======================================================== --}}
    {{-- SECCIONES 3–8: INVENTARIO, ESTADÍSTICAS, MANTTO, RENTAS, --}}
    {{-- HISTÓRICO Y GRÁFICAS — PESTAÑAS NIVEL 2 (SIN ACORDEÓN)   --}}
    {{-- ======================================================== --}}
    @if ($esSeccionReporte)
        @php
            $esSeccionGraficas = $seccionActiva === 'graficas';
            $deptosFiltros = $livewire->departamentosParaFiltros;
            $reportesSeccion = collect($livewire->getReportesSubpestanaActual());

            if (! $esAdmin) {
                $reportesSeccion = $reportesSeccion
                    ->filter(fn ($r) => $livewire->visibilidadServicioSocial[$r['id']] ?? true)
                    ->values();
            }

            $primerReporteId = $reportesSeccion->first()['id'] ?? null;
            $activoId = ($livewire->nuevoReporteActivo && $reportesSeccion->contains('id', $livewire->nuevoReporteActivo))
                ? $livewire->nuevoReporteActivo
                : $primerReporteId;
            $repActivo = $reportesSeccion->firstWhere('id', $activoId);

            // PK-06: En Gráficas, hidratar únicamente la gráfica activa (las otras 11 quedan lazy)
            if ($esSeccionGraficas && $repActivo && empty($repActivo['data_loaded'])) {
                $repActivo = $livewire->obtenerDatosGraficaActiva($repActivo['id']) ?? $repActivo;
            }

            $reportesConFechas = $livewire->getReportesIdsConFechas($reportesSeccion);
            $mostrarControlesFecha = count($reportesConFechas) > 0;
            $usaFechasInicial = $activoId !== null && in_array($activoId, $reportesConFechas, true);
            $infoSeccion = $pestanasNivel1[$seccionActiva] ?? [
                'emoji' => '📊',
                'label_short' => ucfirst($seccionActiva),
            ];
            $coloresSeccion = $livewire->getColoresSeccion($seccionActiva);
        @endphp

        <div wire:key="sigem-seccion-panel-{{ $seccionActiva }}"
             x-data="{ openId: @js($activoId), reportesConFechas: @js($reportesConFechas) }">
            @if ($reportesSeccion->isNotEmpty() && $repActivo)
                @php
                    $esGridGraficas = $seccionActiva === 'graficas';
                @endphp
                {{-- NIVEL 2 ANTES DE FILTROS: Breadcrumb + sub-pestañas horizontales (3x4 en Gráficas) con color pastel de la sección --}}
                <div class="sigem-level2-bar {{ $esGridGraficas ? 'sigem-level2-bar-grid' : '' }} sigem-section-{{ $seccionActiva }}"
                     style="--sigem-section-bg: {{ $coloresSeccion['bg'] }}; --sigem-section-color: {{ $coloresSeccion['color'] }}; --sigem-section-text: {{ $coloresSeccion['text'] }};"
                     wire:key="sigem-level2-bar-{{ $seccionActiva }}">
                    <div class="sigem-level2-breadcrumb" aria-label="Sección activa: {{ $infoSeccion['label_short'] }}">
                        <span>{{ $infoSeccion['emoji'] }}</span>
                        <span>{{ $infoSeccion['label_short'] }}</span>
                    </div>

                    <div class="sigem-subtabs-bar sigem-level2-tabs {{ $esGridGraficas ? 'sigem-level2-grid-4' : '' }}"
                         role="tablist"
                         aria-label="Reportes de {{ $infoSeccion['label_short'] }}"
                         wire:key="sigem-level2-tabs-{{ $seccionActiva }}">
                        @foreach ($reportesSeccion as $repTab)
                            @php
                                $tabId = $repTab['id'];
                                $esTabActivo = $tabId === $activoId;
                                $tabTituloUi = $repTab['titulo_ui'] ?? $repTab['titulo'];
                                $tabTituloLegacy = $repTab['titulo'] ?? $tabTituloUi;
                                $tabCargado = $esTabActivo ? true : (bool) ($repTab['data_loaded'] ?? true);
                                $tabConteo = $esTabActivo
                                    ? count($repActivo['rows'] ?? [])
                                    : count($repTab['rows'] ?? []);
                            @endphp
                            <button type="button"
                                    role="tab"
                                    aria-selected="{{ $esTabActivo ? 'true' : 'false' }}"
                                    wire:key="sigem-level2-tab-{{ $tabId }}"
                                    wire:click="cambiarReporteActivo('{{ $tabId }}')"
                                    @click="openId = '{{ $tabId }}'"
                                    title="{{ $tabCargado ? "{$tabTituloUi} ({$tabConteo})" : $tabTituloUi }}"
                                    class="sigem-subtab-btn sigem-level2-btn {{ $esTabActivo ? 'is-active' : '' }}">
                                <span class="sigem-level2-btn-label">{{ $repTab['emoji'] }} {{ $tabTituloUi }}</span>
                                @if ($tabTituloLegacy !== $tabTituloUi)
                                    <span class="sr-only">{{ $tabTituloLegacy }}</span>
                                @endif
                                @if ($tabCargado)
                                    <span class="sigem-subtab-count">({{ $tabConteo }})</span>
                                @endif
                            </button>
                        @endforeach
                    </div>
                </div>

                {{-- Barra de Filtros contextuales DESPUÉS del sub-menú Nivel 2 --}}
                @php
                    $totalFiltAct = count($repActivo['rows'] ?? []);
                    $totalBaseAct = $livewire->tieneFiltrosReportesActivos()
                        ? $livewire->getTotalSinFiltrosNuevoReporte($repActivo['id'])
                        : $totalFiltAct;
                    $esVistaGrafica = $esSeccionGraficas || ! empty($repActivo['has_chart']);
                @endphp
                <x-reportes.filtros
                    :livewire="$livewire"
                    :deptosFiltros="$deptosFiltros"
                    :mostrarControlesFecha="$mostrarControlesFecha"
                    :usaFechasInicial="$usaFechasInicial"
                    :seccion="$seccionActiva"
                    :esGrafica="$esVistaGrafica"
                    :totalFiltrado="$totalFiltAct"
                    :totalBase="$totalBaseAct"
                />

                {{-- Panel único del reporte activo (sin acordeón vertical) --}}
                <div wire:key="sigem-level2-active-{{ $seccionActiva }}-{{ $repActivo['id'] }}">
                    @if ($esVistaGrafica)
                        <x-reportes.card-grafica
                            :rep="$repActivo"
                            :livewire="$livewire"
                            :esAdmin="$esAdmin"
                        />
                    @else
                        <x-reportes.card-tabla
                            :rep="$repActivo"
                            :livewire="$livewire"
                            :esAdmin="$esAdmin"
                            :seccion="$seccionActiva"
                        />
                    @endif
                </div>
            @else
                {{-- Barra de Filtros contextuales --}}
                <x-reportes.filtros
                    :livewire="$livewire"
                    :deptosFiltros="$deptosFiltros"
                    :mostrarControlesFecha="$mostrarControlesFecha"
                    :usaFechasInicial="$usaFechasInicial"
                    :seccion="$seccionActiva"
                />

                <div style="padding: 24px; text-align: center; background: #ffffff; border-radius: 12px; border: 1px solid #e2e8f0; color: #64748b; margin-bottom: 32px;">
                    No hay reportes disponibles para esta sección.
                </div>
            @endif
        </div>
    @endif
</div>

{{-- Carga diferida local de Chart.js (sin dependencia de CDN externo) y componente Alpine optimizado --}}
@once
    <script src="{{ asset('js/vendor/chart.umd.min.js') }}?v=4.4.7" defer></script>
    <script src="{{ asset('js/sigem-reportes-charts.js') }}?v={{ file_exists(public_path('js/sigem-reportes-charts.js')) ? filemtime(public_path('js/sigem-reportes-charts.js')) : 1 }}" defer></script>
@endonce
