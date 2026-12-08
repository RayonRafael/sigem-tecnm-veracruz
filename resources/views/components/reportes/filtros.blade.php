@props([
    'livewire',
    'deptosFiltros' => [],
    'mostrarControlesFecha' => true,
    'usaFechasInicial' => true,
    'seccion' => 'inventario',
    'totalFiltrado' => null,
    'totalBase' => null,
])

@php
    $tieneActivos = $livewire->tieneFiltrosReportesActivos();
    $conteoActivos = collect([
        $livewire->filtroSearch ?? '',
        $livewire->filtroDepartamentoId ?? '',
        $livewire->filtroAreaId ?? '',
        $livewire->filtroEstado ?? '',
        $livewire->filtroTipo ?? '',
        $mostrarControlesFecha ? ($livewire->filtroFechaDesde ?? '') : '',
        $mostrarControlesFecha ? ($livewire->filtroFechaHasta ?? '') : '',
    ])->filter(fn ($v) => filled($v))->count();

    $placeholderSearch = match ($seccion) {
        'mantenimiento' => '🔍 Buscar código, equipo, técnico o falla...',
        'rentas' => '🔍 Buscar código, equipo, proveedor o receptor...',
        'historico' => '🔍 Buscar código, motivo, área o usuario...',
        default => '🔍 Buscar por código, serie, equipo o área...',
    };

    $opcionesEstado = match ($seccion) {
        'mantenimiento' => \App\Enums\EstadoMantenimiento::options(),
        'rentas' => [
            'Vigente' => '🟢 Vigente',
            'Por vencer' => '🟡 Por vencer',
            'Vencida' => '🔴 Vencida',
        ],
        'inventario', 'estadisticas', 'historico' => \App\Enums\EstadoInventario::options(),
        default => [],
    };

    $mostrarTipoEquipo = in_array($seccion, ['inventario', 'estadisticas'], true);
    $mostrarTipoMant = $seccion === 'mantenimiento';
    $mostrarFechasSiempre = in_array($seccion, ['mantenimiento', 'rentas', 'historico'], true);
@endphp

<div class="sigem-filters-shell" x-data="{ filtersOpen: false }">
    <button type="button"
            class="sigem-filters-mobile-toggle"
            @click="filtersOpen = !filtersOpen"
            :aria-expanded="filtersOpen ? 'true' : 'false'">
        <span>🔍 Filtros</span>
        @if ($conteoActivos > 0)
            <span class="sigem-filters-active-count">{{ $conteoActivos }}</span>
        @endif
        <span class="sigem-filters-chevron" x-text="filtersOpen ? '▲' : '▼'">▼</span>
    </button>

    <div class="sigem-filter-toolbar sigem-filters-collapsible" :class="{ 'is-open': filtersOpen }">
        {{-- Búsqueda global por texto --}}
        <div class="sigem-filter-group sigem-filter-search-group">
            <input id="sigem-rep-search-{{ $seccion }}"
                   type="text"
                   wire:model.live.debounce.300ms="filtroSearch"
                   placeholder="{{ $placeholderSearch }}"
                   aria-label="Buscar en reporte"
                   class="sigem-filter-input sigem-filter-search-input">
        </div>

        {{-- Fechas (Desde / Hasta) --}}
        @if ($mostrarControlesFecha || $mostrarFechasSiempre)
            <div class="sigem-filter-group sigem-filter-fecha"
                 @if (! $mostrarFechasSiempre)
                     x-show="openId && reportesConFechas.includes(openId)"
                     @if (! $usaFechasInicial) style="display: none;" @endif
                 @endif
                 title="Filtrar desde esta fecha">
                <label for="sigem-rep-fecha-desde" class="sigem-filter-label">📅 Desde:</label>
                <input id="sigem-rep-fecha-desde"
                       type="date"
                       wire:model.live="filtroFechaDesde"
                       aria-label="Filtrar reportes desde fecha"
                       class="sigem-filter-input">
            </div>

            <div class="sigem-filter-group sigem-filter-fecha"
                 @if (! $mostrarFechasSiempre)
                     x-show="openId && reportesConFechas.includes(openId)"
                     @if (! $usaFechasInicial) style="display: none;" @endif
                 @endif
                 title="Filtrar hasta esta fecha">
                <label for="sigem-rep-fecha-hasta" class="sigem-filter-label">📅 Hasta:</label>
                <input id="sigem-rep-fecha-hasta"
                       type="date"
                       wire:model.live="filtroFechaHasta"
                       aria-label="Filtrar reportes hasta fecha"
                       class="sigem-filter-input">
            </div>
        @endif

        {{-- Departamento --}}
        <div class="sigem-filter-group">
            <label for="sigem-rep-depto" class="sigem-filter-label">🏢 Depto:</label>
            <select id="sigem-rep-depto"
                    wire:model.live="filtroDepartamentoId"
                    aria-label="Filtrar reportes por departamento"
                    class="sigem-filter-input {{ filled($livewire->filtroDepartamentoId) ? 'is-active' : '' }}"
                    style="min-width: 165px;">
                <option value="">Todos los departamentos</option>
                @foreach ($deptosFiltros as $idDepto => $nombreDepto)
                    <option value="{{ $idDepto }}">{{ $nombreDepto }}</option>
                @endforeach
            </select>
        </div>

        {{-- Área --}}
        <div class="sigem-filter-group">
            <label for="sigem-rep-area" class="sigem-filter-label">🗂️ Área:</label>
            <select id="sigem-rep-area"
                    wire:model.live="filtroAreaId"
                    aria-label="Filtrar reportes por área"
                    class="sigem-filter-input {{ filled($livewire->filtroAreaId) ? 'is-active' : '' }}"
                    style="min-width: 155px;">
                <option value="">Todas las áreas</option>
                @foreach ($livewire->areasParaFiltros as $idArea => $nombreArea)
                    <option value="{{ $idArea }}">{{ $nombreArea }}</option>
                @endforeach
            </select>
        </div>

        {{-- Estado contextual --}}
        @if (! empty($opcionesEstado))
            <div class="sigem-filter-group">
                <label for="sigem-rep-estado" class="sigem-filter-label">📌 Estado:</label>
                <select id="sigem-rep-estado"
                        wire:model.live="filtroEstado"
                        aria-label="Filtrar reportes por estado"
                        class="sigem-filter-input {{ filled($livewire->filtroEstado) ? 'is-active' : '' }}"
                        style="min-width: 150px;">
                    <option value="">Todos los estados</option>
                    @foreach ($opcionesEstado as $estVal => $estLbl)
                        <option value="{{ $estVal }}">{{ $estLbl }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        {{-- Tipo de equipo (Inventario / Estadísticas) --}}
        @if ($mostrarTipoEquipo)
            <div class="sigem-filter-group">
                <label for="sigem-rep-tipo-eq" class="sigem-filter-label">💻 Tipo:</label>
                <select id="sigem-rep-tipo-eq"
                        wire:model.live="filtroTipo"
                        aria-label="Filtrar reportes por tipo de equipo"
                        class="sigem-filter-input {{ filled($livewire->filtroTipo) ? 'is-active' : '' }}"
                        style="min-width: 150px;">
                    <option value="">Todos los tipos</option>
                    @foreach ($livewire->tiposEquipoParaFiltros as $tipoId => $tipoNom)
                        <option value="{{ $tipoId }}">{{ $tipoNom }}</option>
                    @endforeach
                </select>
            </div>
        @elseif ($mostrarTipoMant)
            <div class="sigem-filter-group">
                <label for="sigem-rep-tipo-mant" class="sigem-filter-label">🔧 Tipo:</label>
                <select id="sigem-rep-tipo-mant"
                        wire:model.live="filtroTipo"
                        aria-label="Filtrar por tipo de mantenimiento"
                        class="sigem-filter-input {{ filled($livewire->filtroTipo) ? 'is-active' : '' }}"
                        style="min-width: 145px;">
                    <option value="">Todos los tipos</option>
                    <option value="Preventivo">Preventivo</option>
                    <option value="Correctivo">Correctivo</option>
                    <option value="Mejora">Mejora</option>
                </select>
            </div>
        @endif

        {{-- Contador y botón limpiar cuando hay filtros activos --}}
        @if ($tieneActivos)
            @if ($totalFiltrado !== null && $totalBase !== null)
                <span class="sigem-config-counter-badge">Mostrando {{ $totalFiltrado }} de {{ $totalBase }} resultados</span>
            @endif
            <button type="button"
                    wire:click="limpiarFiltrosNuevosReportes"
                    class="sigem-btn-export-csv"
                    style="color: #dc2626; border-color: #fca5a5; background: #fef2f2;">
                ✕ Limpiar filtros
            </button>
        @endif
    </div>
</div>
