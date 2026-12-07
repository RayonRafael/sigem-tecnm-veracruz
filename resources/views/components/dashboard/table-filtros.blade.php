@props([
    'departamentosFiltro' => [],
    'categoriasFiltro' => [],
    'areasFiltro' => [],
    'aulasFiltro' => [],
    'paginaActualIds' => [],
    'selectedRows' => [],
    'sortColumn' => 'created_at',
    'sortDirection' => 'desc',
    'mostrarColumnaRenta' => false,
])

@php
    $renderSort = function (string $col) use ($sortColumn, $sortDirection) {
        if (($sortColumn ?? '') === $col) {
            return '<span style="display: inline-block; margin-left: 3px; font-size: 10px; line-height: 1;" aria-hidden="true">' . (($sortDirection ?? 'asc') === 'asc' ? '▲' : '▼') . '</span>';
        }

        return '';
    };

    $ariaSort = function (string $col) use ($sortColumn, $sortDirection): string {
        if (($sortColumn ?? '') !== $col) {
            return 'none';
        }

        return ($sortDirection ?? 'asc') === 'asc' ? 'ascending' : 'descending';
    };

    $idsPagStr = array_map('strval', $paginaActualIds ?? []);
    $selStr = array_map('strval', $selectedRows ?? []);
    $todosEnPaginaSeleccionados = count($idsPagStr) > 0
        && count(array_intersect($idsPagStr, $selStr)) === count($idsPagStr);
@endphp

{{-- TOOLBAR: [Buscador general] + [Desde] + [Hasta] + [Quitar filtros] + [Pill Selección] --}}
<div class="fi-ta-header-toolbar sigem-dash-toolbar">
    <div class="sigem-table-toolbar-group">
        <div class="fi-ta-search-field sigem-toolbar-search">
            <label for="sigem-dash-busqueda" class="sr-only">Buscar</label>
            <div class="fi-input-wrp sigem-table-search">
                <div class="fi-input-wrp-prefix"><span class="sigem-search-emoji" aria-hidden="true">🔍</span></div>
                <input
                    id="sigem-dash-busqueda"
                    type="search"
                    autocomplete="off"
                    maxlength="1000"
                    wire:model.live.debounce.500ms="tableColumnSearches.busqueda"
                    placeholder="Buscar por equipo, código, IP, MAC, marca..."
                    class="fi-input sigem-dash-search-input"
                />
            </div>
        </div>

        <div class="sigem-toolbar-date">
            <label for="sigem-dash-fecha-desde" class="sigem-toolbar-date-label">Desde</label>
            <input id="sigem-dash-fecha-desde" type="date" wire:model.live="tableColumnSearches.fecha_desde" class="sigem-toolbar-date-input" title="Filtrar desde fecha" aria-label="Filtrar desde fecha" />
        </div>
        <div class="sigem-toolbar-date">
            <label for="sigem-dash-fecha-hasta" class="sigem-toolbar-date-label">Hasta</label>
            <input id="sigem-dash-fecha-hasta" type="date" wire:model.live="tableColumnSearches.fecha_hasta" class="sigem-toolbar-date-input" title="Filtrar hasta fecha" aria-label="Filtrar hasta fecha" />
        </div>

        <button
            type="button"
            x-data
            x-show="Object.values($wire.tableColumnSearches || {}).some(v => Boolean(v))"
            x-cloak
            x-on:click="$wire.resetTableColumnSearches()"
            class="sigem-toolbar-reset-btn"
            title="Quitar todos los filtros"
        >
            ✕ Quitar filtros
        </button>

        @if(count($selectedRows ?? []) > 0)
            <div class="sigem-selection-pill" title="Equipos seleccionados actualmente">
                <span>✓ {{ count($selectedRows) }} seleccionado{{ count($selectedRows) > 1 ? 's' : '' }}</span>
            </div>
            <button
                type="button"
                wire:click="deseleccionarTodos"
                class="sigem-toolbar-reset-btn"
                title="Limpiar la selección"
            >
                ✕ Deseleccionar
            </button>
        @endif
    </div>
</div>

{{-- TABLA COMPLETA CON SCROLL HORIZONTAL SUPERIOR --}}
<div class="sigem-rep-table-wrap sigem-scroll-top sigem-table-scroll">
    <table class="fi-ta-table sigem-table-modern">
        <thead>
            <tr>
                <th style="width: 44px; min-width: 44px; text-align: center; padding: 6px;">
                    <input
                        type="checkbox"
                        wire:click="toggleSeleccionarPagina"
                        @checked($todosEnPaginaSeleccionados)
                        class="sigem-checkbox"
                        title="Seleccionar solo esta página"
                        aria-label="Seleccionar todos los equipos de esta página"
                    />
                </th>
                <th class="sigem-col-id" style="width: 52px; min-width: 50px; text-align: center;">#</th>
                <th style="min-width: 170px; user-select: none;" aria-sort="{{ $ariaSort('departamento') }}">
                    <button type="button" wire:click="sortBy('departamento')" class="sigem-th-sort-btn" title="Ordenar por departamento" style="all: unset; cursor: pointer; display: inline-flex; align-items: center; gap: 4px; font: inherit; color: inherit; width: 100%;">
                        DEPARTAMENTO {!! $renderSort('departamento') !!}
                    </button>
                </th>
                <th style="min-width: 220px; user-select: none;" aria-sort="{{ $ariaSort('equipo') }}">
                    <button type="button" wire:click="sortBy('equipo')" class="sigem-th-sort-btn" title="Ordenar por equipo" style="all: unset; cursor: pointer; display: inline-flex; align-items: center; gap: 4px; font: inherit; color: inherit; width: 100%;">
                        EQUIPO {!! $renderSort('equipo') !!}
                    </button>
                </th>
                <th style="min-width: 120px; user-select: none;" aria-sort="{{ $ariaSort('categoria') }}">
                    <button type="button" wire:click="sortBy('categoria')" class="sigem-th-sort-btn" title="Ordenar por categoría" style="all: unset; cursor: pointer; display: inline-flex; align-items: center; gap: 4px; font: inherit; color: inherit; width: 100%;">
                        CATEGORÍA {!! $renderSort('categoria') !!}
                    </button>
                </th>
                <th style="min-width: 130px; user-select: none;" aria-sort="{{ $ariaSort('estado') }}">
                    <button type="button" wire:click="sortBy('estado')" class="sigem-th-sort-btn" title="Ordenar por estado" style="all: unset; cursor: pointer; display: inline-flex; align-items: center; gap: 4px; font: inherit; color: inherit; width: 100%;">
                        ESTADO {!! $renderSort('estado') !!}
                    </button>
                </th>
                @if($mostrarColumnaRenta)
                    <th style="min-width: 125px; user-select: none;" title="Estado de vigencia de equipos rentados (máximo 3 años)">
                        ESTADO RENTA
                    </th>
                @endif
                <th style="min-width: 160px; user-select: none;" aria-sort="{{ $ariaSort('area') }}">
                    <button type="button" wire:click="sortBy('area')" class="sigem-th-sort-btn" title="Ordenar por área" style="all: unset; cursor: pointer; display: inline-flex; align-items: center; gap: 4px; font: inherit; color: inherit; width: 100%;">
                        ÁREA {!! $renderSort('area') !!}
                    </button>
                </th>
                <th style="min-width: 80px; user-select: none;" aria-sort="{{ $ariaSort('aula') }}">
                    <button type="button" wire:click="sortBy('aula')" class="sigem-th-sort-btn" title="Ordenar por aula" style="all: unset; cursor: pointer; display: inline-flex; align-items: center; gap: 4px; font: inherit; color: inherit; width: 100%;">
                        AULA {!! $renderSort('aula') !!}
                    </button>
                </th>
                <th style="min-width: 140px; user-select: none;" aria-sort="{{ $ariaSort('num_serie') }}">
                    <button type="button" wire:click="sortBy('num_serie')" class="sigem-th-sort-btn" title="Ordenar por número de serie" style="all: unset; cursor: pointer; display: inline-flex; align-items: center; gap: 4px; font: inherit; color: inherit; width: 100%;">
                        NO. DE SERIE {!! $renderSort('num_serie') !!}
                    </button>
                </th>
                <th style="min-width: 120px; user-select: none;" aria-sort="{{ $ariaSort('ip_address') }}">
                    <button type="button" wire:click="sortBy('ip_address')" class="sigem-th-sort-btn" title="Ordenar por IP" style="all: unset; cursor: pointer; display: inline-flex; align-items: center; gap: 4px; font: inherit; color: inherit; width: 100%;">
                        IP {!! $renderSort('ip_address') !!}
                    </button>
                </th>
                <th style="min-width: 140px; user-select: none;" aria-sort="{{ $ariaSort('mac_address') }}">
                    <button type="button" wire:click="sortBy('mac_address')" class="sigem-th-sort-btn" title="Ordenar por MAC" style="all: unset; cursor: pointer; display: inline-flex; align-items: center; gap: 4px; font: inherit; color: inherit; width: 100%;">
                        MAC {!! $renderSort('mac_address') !!}
                    </button>
                </th>
                <th style="min-width: 104px; width: 104px; text-align: center;">ACCIONES</th>
            </tr>
            {{-- FILA DE FILTROS INDIVIDUALES ENCADENADOS --}}
            <tr class="sigem-dash-filter-row sigem-table-filtros">
                <th class="fi-table-individual-search-cell" style="width: 44px; min-width: 44px; text-align: center; padding: 4px;">
                    @if(count($selectedRows ?? []) > 0)
                        <button
                            type="button"
                            wire:click="deseleccionarTodos"
                            class="sigem-dash-filter-clear"
                            title="Limpiar selección"
                            aria-label="Limpiar selección"
                            style="width: 24px; height: 24px; border: 1px solid var(--sig-border); border-radius: 4px; background: white; cursor: pointer; color: var(--sig-muted); display: inline-flex; align-items: center; justify-content: center; font-size: 11px;"
                        >
                            ✕
                        </button>
                    @endif
                </th>
                <th class="fi-table-individual-search-cell sigem-col-id" style="padding: 4px 6px;"></th>
                <th class="fi-table-individual-search-cell" style="padding: 4px 6px;">
                    <select wire:model.live="tableColumnSearches.departamento" class="fi-table-individual-search-select" title="Filtrar por departamento" aria-label="Filtrar por departamento" data-sigem-static-title="1">
                        <option value="">Todos</option>
                        @foreach (($departamentosFiltro ?? []) as $optVal => $optLbl)
                            @if($optVal !== '')
                                <option value="{{ $optVal }}">{{ $optLbl }}</option>
                            @endif
                        @endforeach
                    </select>
                </th>
                <th class="fi-table-individual-search-cell" style="padding: 4px 6px;">
                    <input
                        type="search"
                        wire:model.live.debounce.500ms="tableColumnSearches.equipo"
                        placeholder="Filtrar..."
                        class="sigem-dash-filter-input"
                        title="Filtrar por equipo o código"
                        aria-label="Filtrar por equipo o código"
                    />
                </th>
                <th class="fi-table-individual-search-cell" style="padding: 4px 6px;">
                    <select wire:model.live="tableColumnSearches.categoria" class="fi-table-individual-search-select" title="Filtrar por categoría" aria-label="Filtrar por categoría" data-sigem-static-title="1">
                        <option value="">Todas</option>
                        @foreach (($categoriasFiltro ?? []) as $optVal => $optLbl)
                            @if($optVal !== '')
                                <option value="{{ $optVal }}">{{ $optLbl }}</option>
                            @endif
                        @endforeach
                    </select>
                </th>
                <th class="fi-table-individual-search-cell" style="padding: 4px 6px;">
                    <select wire:model.live="tableColumnSearches.estado" class="fi-table-individual-search-select" title="Filtrar por estado" aria-label="Filtrar por estado" data-sigem-static-title="1">
                        <option value="">Todos</option>
                        <option value="Disponible">Disponible</option>
                        <option value="Asignado">Asignado</option>
                        <option value="Reasignado">Reasignado</option>
                        <option value="En Mantenimiento">En Mantenimiento</option>
                        <option value="Dañado">Dañado</option>
                        <option value="Cambio de área">Cambio de área</option>
                        <option value="Solicitud de baja">Solicitud de baja</option>
                        <option value="Dado de baja">Dado de baja</option>
                        <option value="Baja">Baja</option>
                    </select>
                </th>
                @if($mostrarColumnaRenta)
                    <th class="fi-table-individual-search-cell" style="padding: 4px 6px;"></th>
                @endif
                <th class="fi-table-individual-search-cell" style="padding: 4px 6px;">
                    <select wire:model.live="tableColumnSearches.area" class="fi-table-individual-search-select" title="Filtrar por área" aria-label="Filtrar por área" data-sigem-static-title="1">
                        <option value="">Todas</option>
                        @foreach (($areasFiltro ?? []) as $optVal => $optLbl)
                            @if($optVal !== '')
                                <option value="{{ $optVal }}">{{ $optLbl }}</option>
                            @endif
                        @endforeach
                    </select>
                </th>
                <th class="fi-table-individual-search-cell" style="padding: 4px 6px;">
                    <select wire:model.live="tableColumnSearches.aula" class="fi-table-individual-search-select" title="Filtrar por aula" aria-label="Filtrar por aula" data-sigem-static-title="1">
                        <option value="">Todas</option>
                        @foreach (($aulasFiltro ?? []) as $optVal => $optLbl)
                            @if($optVal !== '')
                                <option value="{{ $optVal }}">{{ $optLbl }}</option>
                            @endif
                        @endforeach
                    </select>
                </th>
                <th class="fi-table-individual-search-cell" style="padding: 4px 6px;">
                    <input
                        type="search"
                        wire:model.live.debounce.500ms="tableColumnSearches.num_serie"
                        placeholder="Filtrar..."
                        class="sigem-dash-filter-input"
                        title="Filtrar por número de serie"
                        aria-label="Filtrar por número de serie"
                    />
                </th>
                <th class="fi-table-individual-search-cell" style="padding: 4px 6px;">
                    <input
                        type="search"
                        wire:model.live.debounce.500ms="tableColumnSearches.ip_address"
                        placeholder="Filtrar..."
                        class="sigem-dash-filter-input"
                        title="Filtrar por dirección IP"
                        aria-label="Filtrar por dirección IP"
                    />
                </th>
                <th class="fi-table-individual-search-cell" style="padding: 4px 6px;">
                    <input
                        type="search"
                        wire:model.live.debounce.500ms="tableColumnSearches.mac_address"
                        placeholder="Filtrar..."
                        class="sigem-dash-filter-input"
                        title="Filtrar por dirección MAC"
                        aria-label="Filtrar por dirección MAC"
                    />
                </th>
                <th class="fi-table-individual-search-cell" style="padding: 4px 6px; text-align: center;">
                    <button
                        type="button"
                        x-data
                        x-show="Object.values($wire.tableColumnSearches || {}).some(v => Boolean(v))"
                        x-cloak
                        x-on:click="$wire.resetTableColumnSearches()"
                        class="sigem-dash-filter-clear"
                        title="Limpiar filtros"
                        aria-label="Limpiar filtros"
                        style="width: 26px; height: 26px; border: 1px solid var(--sig-border); border-radius: 4px; background: white; cursor: pointer; color: var(--sig-muted); display: inline-flex; align-items: center; justify-content: center;"
                    >
                        ✕
                    </button>
                </th>
            </tr>
        </thead>

        {{ $slot }}
    </table>
</div>
