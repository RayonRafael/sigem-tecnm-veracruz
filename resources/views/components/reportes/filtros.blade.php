@props([
    'livewire',
    'deptosFiltros' => [],
    'mostrarControlesFecha' => true,
    'usaFechasInicial' => true,
    'seccion' => 'inventario',
    'esGrafica' => false,
    'totalFiltrado' => null,
    'totalBase' => null,
])

@php
    $tieneActivos = $livewire->tieneFiltrosReportesActivos();
    $conteoColActivos = collect([
        $livewire->filtroDepartamentoId ?? '',
        $livewire->filtroAreaId ?? '',
        $livewire->filtroEstado ?? '',
        $livewire->filtroTipo ?? '',
        $livewire->filtroMarcaId ?? '',
        $livewire->filtroProveedorId ?? '',
        $livewire->filtroPropiedad ?? '',
        $livewire->filtroUsuarioId ?? '',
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
@endphp

<div class="sigem-filters-shell" x-data="{ mobileColsOpen: false }">
    {{-- Barra superior siempre visible: búsqueda global + rango de fechas + contador + quitar filtros --}}
    <div class="sigem-filter-toolbar">
        <div class="sigem-filter-group sigem-filter-search-group">
            <input id="sigem-rep-search-{{ $seccion }}"
                   type="text"
                   wire:model.live.debounce.300ms="filtroSearch"
                   placeholder="{{ $placeholderSearch }}"
                   aria-label="Buscar en reporte"
                   class="sigem-filter-input sigem-filter-search-input">
        </div>

        @if ($mostrarControlesFecha)
            <div class="sigem-filter-group sigem-filter-fecha"
                 x-show="openId && reportesConFechas.includes(openId)"
                 @if (! $usaFechasInicial) style="display: none;" @endif
                 title="Los filtros de fecha aplican solo a reportes históricos y cronológicos">
                <label for="sigem-rep-fecha-desde" class="sigem-filter-label">📅 Desde:</label>
                <input id="sigem-rep-fecha-desde"
                       type="date"
                       wire:model.live="filtroFechaDesde"
                       aria-label="Filtrar reportes desde fecha"
                       class="sigem-filter-input">
            </div>

            <div class="sigem-filter-group sigem-filter-fecha"
                 x-show="openId && reportesConFechas.includes(openId)"
                 @if (! $usaFechasInicial) style="display: none;" @endif
                 title="Los filtros de fecha aplican solo a reportes históricos y cronológicos">
                <label for="sigem-rep-fecha-hasta" class="sigem-filter-label">📅 Hasta:</label>
                <input id="sigem-rep-fecha-hasta"
                       type="date"
                       wire:model.live="filtroFechaHasta"
                       aria-label="Filtrar reportes hasta fecha"
                       class="sigem-filter-input">
            </div>
        @endif

        {{-- En vistas de Gráficas (sin tabla con encabezados) se mantienen Depto y Área en barra superior --}}
        @if ($esGrafica)
            <div class="sigem-filter-group">
                <label for="sigem-rep-depto" class="sigem-filter-label">🏢 Depto:</label>
                <select id="sigem-rep-depto"
                        wire:model.live="filtroDepartamentoId"
                        aria-label="Filtrar gráficas por departamento"
                        class="sigem-filter-input {{ filled($livewire->filtroDepartamentoId) ? 'is-active' : '' }}"
                        style="min-width: 165px;">
                    <option value="">Todos los departamentos</option>
                    @foreach ($deptosFiltros as $idDepto => $nombreDepto)
                        <option value="{{ $idDepto }}">{{ $nombreDepto }}</option>
                    @endforeach
                </select>
            </div>

            <div class="sigem-filter-group">
                <label for="sigem-rep-area" class="sigem-filter-label">🗂️ Área:</label>
                <select id="sigem-rep-area"
                        wire:model.live="filtroAreaId"
                        aria-label="Filtrar gráficas por área"
                        class="sigem-filter-input {{ filled($livewire->filtroAreaId) ? 'is-active' : '' }}"
                        style="min-width: 155px;">
                    <option value="">Todas las áreas</option>
                    @foreach ($livewire->areasParaFiltros as $idArea => $nombreArea)
                        <option value="{{ $idArea }}">{{ $nombreArea }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        @if ($tieneActivos)
            @if ($totalFiltrado !== null && $totalBase !== null)
                <span class="sigem-config-counter-badge">Mostrando {{ $totalFiltrado }} de {{ $totalBase }} resultados</span>
            @endif
            <button type="button"
                    wire:click="limpiarFiltrosNuevosReportes"
                    class="sigem-btn-export-csv"
                    style="color: #dc2626; border-color: #fca5a5; background: #fef2f2;">
                ✕ Quitar filtros
            </button>
        @endif
    </div>

    {{-- En móvil (<= 767px), acordeón para filtros por columna en vistas de tabla --}}
    @if (! $esGrafica)
        <div class="sigem-mobile-col-filters">
            <button type="button"
                    class="sigem-filters-mobile-toggle"
                    @click="mobileColsOpen = !mobileColsOpen"
                    :aria-expanded="mobileColsOpen ? 'true' : 'false'">
                <span>🎛 Filtros por columna</span>
                @if ($conteoColActivos > 0)
                    <span class="sigem-filters-active-count">{{ $conteoColActivos }}</span>
                @endif
                <span class="sigem-filters-chevron" x-text="mobileColsOpen ? '▲' : '▼'">▼</span>
            </button>

            <div class="sigem-mobile-col-drawer" :class="{ 'is-open': mobileColsOpen }">
                <select wire:model.live="filtroDepartamentoId" aria-label="Departamento (móvil)" class="sigem-filter-input {{ filled($livewire->filtroDepartamentoId) ? 'is-active' : '' }}">
                    <option value="">Todos los departamentos</option>
                    @foreach ($deptosFiltros as $idDepto => $nombreDepto)
                        <option value="{{ $idDepto }}">{{ $nombreDepto }}</option>
                    @endforeach
                </select>
                <select wire:model.live="filtroAreaId" aria-label="Área (móvil)" class="sigem-filter-input {{ filled($livewire->filtroAreaId) ? 'is-active' : '' }}">
                    <option value="">Todas las áreas</option>
                    @foreach ($livewire->areasParaFiltros as $idArea => $nombreArea)
                        <option value="{{ $idArea }}">{{ $nombreArea }}</option>
                    @endforeach
                </select>
                @if (! empty($opcionesEstado))
                    <select wire:model.live="filtroEstado" aria-label="Estado (móvil)" class="sigem-filter-input {{ filled($livewire->filtroEstado) ? 'is-active' : '' }}">
                        <option value="">Todos los estados</option>
                        @foreach ($opcionesEstado as $estVal => $estLbl)
                            <option value="{{ $estVal }}">{{ $estLbl }}</option>
                        @endforeach
                    </select>
                @endif
                @if ($mostrarTipoEquipo)
                    <select wire:model.live="filtroTipo" aria-label="Tipo de equipo (móvil)" class="sigem-filter-input {{ filled($livewire->filtroTipo) ? 'is-active' : '' }}">
                        <option value="">Todos los tipos</option>
                        @foreach ($livewire->tiposEquipoParaFiltros as $tipoId => $tipoNom)
                            <option value="{{ $tipoId }}">{{ $tipoNom }}</option>
                        @endforeach
                    </select>
                @elseif ($mostrarTipoMant)
                    <select wire:model.live="filtroTipo" aria-label="Tipo mantenimiento (móvil)" class="sigem-filter-input {{ filled($livewire->filtroTipo) ? 'is-active' : '' }}">
                        <option value="">Todos los tipos</option>
                        @foreach (\App\Enums\TipoMantenimiento::options() as $tmVal => $tmLbl)
                            <option value="{{ $tmVal }}">{{ $tmLbl }}</option>
                        @endforeach
                    </select>
                @endif
                @if ($seccion === 'inventario')
                    <select wire:model.live="filtroMarcaId" aria-label="Marca (móvil)" class="sigem-filter-input {{ filled($livewire->filtroMarcaId) ? 'is-active' : '' }}">
                        <option value="">Todas las marcas</option>
                        @foreach ($livewire->marcasParaFiltros as $marcaId => $marcaNom)
                            <option value="{{ $marcaId }}">{{ $marcaNom }}</option>
                        @endforeach
                    </select>
                @elseif ($seccion === 'rentas')
                    <select wire:model.live="filtroProveedorId" aria-label="Proveedor (móvil)" class="sigem-filter-input {{ filled($livewire->filtroProveedorId) ? 'is-active' : '' }}">
                        <option value="">Todos los proveedores</option>
                        @foreach ($livewire->proveedoresParaFiltros as $provId => $provNom)
                            <option value="{{ $provId }}">{{ $provNom }}</option>
                        @endforeach
                    </select>
                @endif
                @if (in_array($seccion, ['estadisticas', 'mantenimiento', 'historico'], true))
                    <select wire:model.live="filtroPropiedad" aria-label="Tipo Propiedad (móvil)" class="sigem-filter-input {{ filled($livewire->filtroPropiedad) ? 'is-active' : '' }}">
                        <option value="">Propiedad: Todos</option>
                        <option value="Propio">Propio</option>
                        <option value="Rentado">Rentado</option>
                    </select>
                @endif
                @if ($seccion === 'historico')
                    <select wire:model.live="filtroUsuarioId" aria-label="Usuario (móvil)" class="sigem-filter-input {{ filled($livewire->filtroUsuarioId) ? 'is-active' : '' }}">
                        <option value="">Todos los usuarios</option>
                        @foreach ($livewire->usuariosParaFiltros as $uid => $uname)
                            <option value="{{ $uid }}">{{ $uname }}</option>
                        @endforeach
                    </select>
                @endif
            </div>
        </div>
    @endif
</div>
