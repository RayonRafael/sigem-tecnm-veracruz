@props([
    'livewire',
    'deptosFiltros' => [],
    'mostrarControlesFecha' => true,
    'usaFechasInicial' => true,
])

<div class="sigem-filter-toolbar">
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

    <div class="sigem-filter-group">
        <label for="sigem-rep-depto" class="sigem-filter-label">🏢 Depto:</label>
        <select id="sigem-rep-depto" wire:model.live="filtroDepartamentoId" aria-label="Filtrar reportes por departamento" class="sigem-filter-input" style="min-width: 170px; appearance: none; -webkit-appearance: none; -moz-appearance: none;">
            <option value="">Todos los departamentos</option>
            @foreach ($deptosFiltros as $idDepto => $nombreDepto)
                <option value="{{ $idDepto }}">{{ $nombreDepto }}</option>
            @endforeach
        </select>
    </div>

    <div class="sigem-filter-group">
        <label for="sigem-rep-area" class="sigem-filter-label">🗂️ Área:</label>
        <select id="sigem-rep-area" wire:model.live="filtroAreaId" aria-label="Filtrar reportes por área" class="sigem-filter-input" style="min-width: 160px; appearance: none; -webkit-appearance: none; -moz-appearance: none;">
            <option value="">Todas las áreas</option>
            @foreach ($livewire->areasParaFiltros as $idArea => $nombreArea)
                <option value="{{ $idArea }}">{{ $nombreArea }}</option>
            @endforeach
        </select>
    </div>

    @if (($mostrarControlesFecha && ($livewire->filtroFechaDesde || $livewire->filtroFechaHasta)) || $livewire->filtroDepartamentoId || $livewire->filtroAreaId)
        <button type="button"
                wire:click="limpiarFiltrosNuevosReportes"
                class="sigem-btn-export-csv"
                style="color: #dc2626; border-color: #fca5a5; background: #fef2f2;">
            ✕ Limpiar filtros
        </button>
    @endif
</div>
