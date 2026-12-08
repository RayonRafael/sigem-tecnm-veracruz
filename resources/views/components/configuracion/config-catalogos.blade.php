@props([
    'catalogos' => [],
    'catalogoActivo' => 'departamentos',
    'catActivo' => [],
    'placeholder' => 'Buscar en este catálogo...',
    'tieneFiltrosActivos' => false,
    'opcionesFiltros' => [],
    'perPage' => 10,
    'catalogoPage' => 1,
])

@php
    $emptyCatalogos = [
        'departamentos' => ['icono' => '🏢', 'titulo' => 'No hay departamentos registrados', 'desc' => 'Agrega departamentos usando el botón "+ Nuevo departamento"'],
        'areas' => ['icono' => '📁', 'titulo' => 'No hay áreas registradas', 'desc' => 'Agrega áreas usando el botón "+ Nueva área"'],
        'materiales' => ['icono' => '📦', 'titulo' => 'No hay materiales registrados', 'desc' => 'Agrega materiales usando el botón "+ Nuevo material"'],
        'tipos' => ['icono' => '📋', 'titulo' => 'No hay tipos registrados', 'desc' => 'Agrega tipos usando el botón "+ Nuevo tipo"'],
        'marcas' => ['icono' => '🏷️', 'titulo' => 'No hay marcas registradas', 'desc' => 'Agrega marcas usando el botón "+ Nueva marca"'],
        'proveedores' => ['icono' => '🚚', 'titulo' => 'No hay proveedores registrados', 'desc' => 'Agrega proveedores usando el botón "+ Nuevo proveedor"'],
        'unidades' => ['icono' => '📏', 'titulo' => 'No hay unidades registradas', 'desc' => 'Agrega unidades usando el botón "+ Nueva unidad"'],
        'salones' => ['icono' => '🚪', 'titulo' => 'No hay salones registrados', 'desc' => 'Agrega salones usando el botón "+ Nuevo salón"'],
        'receptores' => ['icono' => '👤', 'titulo' => 'No hay receptores registrados', 'desc' => 'Agrega receptores usando el botón "+ Nuevo receptor"'],
        'usuarios' => ['icono' => '👥', 'titulo' => 'No hay usuarios registrados', 'desc' => 'Agrega usuarios usando el botón "+ Nuevo usuario"'],
    ];
    $emptyMeta = $emptyCatalogos[$catActivo['id'] ?? $catalogoActivo] ?? [
        'icono' => '📭',
        'titulo' => 'No hay registros en este catálogo',
        'desc' => 'Agrega un nuevo registro usando el botón superior.',
    ];
    $allRows = array_values($catActivo['rows'] ?? []);
    $serverPaginated = ! empty($catActivo['server_paginated']);
    $mostrando = $serverPaginated ? (int) ($catActivo['filtered_total'] ?? count($allRows)) : count($allRows);
    $totalCatalogo = (int) ($catActivo['total'] ?? $mostrando);
    $totalCatalogosCount = count($catalogos);
    $catSlug = $catActivo['id'] ?? $catalogoActivo;
    $porPagina = max(1, (int) ($perPage ?: 10));
    $lastPage = max(1, (int) ceil($mostrando / $porPagina));
    $currentPage = min(max(1, (int) ($catalogoPage ?: 1)), $lastPage);
    $offset = ($currentPage - 1) * $porPagina;
    $pagedRows = $serverPaginated ? $allRows : array_slice($allRows, $offset, $porPagina);
    $from = $mostrando > 0 ? $offset + 1 : 0;
    $to = $mostrando > 0 ? $offset + count($pagedRows) : 0;
@endphp

<div class="sigem-cat-{{ $catSlug }}">
{{-- Franja informativa --}}
<div class="sigem-note-strip">
    <span style="font-size: 20px; line-height: 1;">💡</span>
    <div>
        Los catálogos alimentan los formularios del sistema (altas de equipos, solicitudes, mantenimientos).
        Cárgalos al inicio del ciclo; después solo necesitarás ediciones puntuales.
    </div>
</div>

{{-- Breadcrumb con pill + pestañas de catálogos estilo Reportes --}}
<div class="sigem-config-header" aria-label="Navegación de configuración">
    <span class="sigem-config-breadcrumb">
        <span>⚙️ Configuración</span>
        <span class="sigem-config-breadcrumb-pill">({{ $totalCatalogosCount }} catálogos)</span>
        <span aria-hidden="true">›</span>
        <span>{{ $catActivo['emoji'] ?? '📁' }} {{ $catActivo['nombre'] ?? 'Catálogo' }}</span>
        <span class="sigem-config-breadcrumb-pill">({{ $totalCatalogo }} registros)</span>
    </span>
</div>

<div class="sigem-config-nav-panel">
    <div class="sigem-cat-tabs" role="tablist" aria-label="Catálogos del sistema">
        @foreach ($catalogos as $cat)
            <button type="button"
                    role="tab"
                    aria-selected="{{ $catalogoActivo === $cat['id'] ? 'true' : 'false' }}"
                    wire:click="setCatalogo('{{ $cat['id'] }}')"
                    class="sigem-cat-tab {{ $catalogoActivo === $cat['id'] ? 'active is-active' : '' }}"
                    title="Ver catálogo de {{ $cat['nombre'] }}">
                {{ $cat['emoji'] }} {{ $cat['nombre'] }}
                <b>{{ $cat['total'] }}</b>
            </button>
        @endforeach
    </div>
</div>

{{-- Tabla del catálogo seleccionado --}}
<div class="sigem-rep-view sigem-table-container">
    <div class="sigem-rep-vh">
        <div>
            <h2>{{ $catActivo['emoji'] }} Catálogo de {{ $catActivo['nombre'] }}</h2>
            <div class="sigem-rep-meta" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-top: 4px;">
                <span class="sigem-config-counter-badge">Mostrando {{ $mostrando }} de {{ $totalCatalogo }} registros</span>
                <span>{{ $totalCatalogo }} registros registrados en la base de datos</span>
            </div>
        </div>
        <div style="display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            <button type="button"
                    wire:click="mountAction('{{ $catActivo['crearAccion'] }}')"
                    class="sigem-rep-btn-primary"
                    title="Crear nuevo registro en este catálogo">
                ＋ Nuevo {{ $catActivo['singular'] }}
            </button>
            <a href="{{ $catActivo['indexUrl'] }}"
               class="sigem-rep-btn-sec"
               title="Abrir la gestión completa con filtros y paginado">
                Gestionar en catálogo completo →
            </a>
        </div>
    </div>

    {{-- Barra de búsqueda y filtros contextuales estilo Dashboard (colapsable en móvil) --}}
    <div class="sigem-filters-shell sigem-filters-shell--embedded" x-data="{ filtersOpen: false }">
        <button type="button"
                class="sigem-filters-mobile-toggle"
                @click="filtersOpen = !filtersOpen"
                :aria-expanded="filtersOpen ? 'true' : 'false'">
            <span>🔍 Filtros</span>
            @if ($tieneFiltrosActivos)
                <span class="sigem-filters-active-count">●</span>
            @endif
            <span class="sigem-filters-chevron" x-text="filtersOpen ? '▲' : '▼'">▼</span>
        </button>

        <div class="sigem-bitacora-filters sigem-filters-collapsible" :class="{ 'is-open': filtersOpen }" style="border-bottom: 1px solid var(--sig-border); margin-bottom: 0; padding: 10px 16px;">
            <div class="sigem-config-search">
                <span class="sigem-config-search-icon" aria-hidden="true">🔍</span>
                <input type="text"
                       wire:model.live.debounce.300ms="catalogoSearch"
                       aria-label="Buscar en catálogo"
                       placeholder="{{ $placeholder }}">
            </div>

            @if ($catActivo['id'] === 'areas')
                <select wire:model.live="filtroDepartamento"
                        aria-label="Filtrar por departamento"
                        class="sigem-config-filter-select {{ filled($this->filtroDepartamento ?? null) ? 'is-active' : '' }}"
                        style="min-width: 180px;">
                    <option value="">Todos los departamentos</option>
                    @foreach (($opcionesFiltros['departamentos'] ?? []) as $depId => $depNom)
                        <option value="{{ $depId }}" title="{{ $depNom }}">{{ $depNom }}</option>
                    @endforeach
                </select>
            @elseif ($catActivo['id'] === 'receptores')
                <select wire:model.live="filtroDepartamento"
                        aria-label="Filtrar por departamento"
                        class="sigem-config-filter-select {{ filled($this->filtroDepartamento ?? null) ? 'is-active' : '' }}"
                        style="min-width: 180px;">
                    <option value="">Todos los departamentos</option>
                    @foreach (($opcionesFiltros['departamentos'] ?? []) as $depId => $depNom)
                        <option value="{{ $depId }}" title="{{ $depNom }}">{{ $depNom }}</option>
                    @endforeach
                </select>
                <select wire:model.live="filtroTipoReceptor"
                        aria-label="Filtrar por tipo de receptor"
                        class="sigem-config-filter-select {{ filled($this->filtroTipoReceptor ?? null) ? 'is-active' : '' }}"
                        style="min-width: 150px;">
                    <option value="">Todos los tipos</option>
                    @foreach (($opcionesFiltros['tipos_receptor'] ?? []) as $tRec)
                        <option value="{{ $tRec }}" title="{{ $tRec }}">{{ $tRec }}</option>
                    @endforeach
                </select>
            @elseif ($catActivo['id'] === 'materiales')
                <select wire:model.live="filtroTipoMaterial"
                        aria-label="Filtrar por tipo de material"
                        class="sigem-config-filter-select {{ filled($this->filtroTipoMaterial ?? null) ? 'is-active' : '' }}"
                        style="min-width: 170px;">
                    <option value="">Todos los tipos</option>
                    @foreach (($opcionesFiltros['tipos'] ?? []) as $tipoId => $tipoNom)
                        <option value="{{ $tipoId }}" title="{{ $tipoNom }}">{{ $tipoNom }}</option>
                    @endforeach
                </select>
                <select wire:model.live="filtroMarca"
                        aria-label="Filtrar por marca"
                        class="sigem-config-filter-select {{ filled($this->filtroMarca ?? null) ? 'is-active' : '' }}"
                        style="min-width: 150px;">
                    <option value="">Todas las marcas</option>
                    @foreach (($opcionesFiltros['marcas'] ?? []) as $marcaId => $marcaNom)
                        <option value="{{ $marcaId }}" title="{{ $marcaNom }}">{{ $marcaNom }}</option>
                    @endforeach
                </select>
                <select wire:model.live="filtroStockMaterial"
                        aria-label="Filtrar por disponibilidad de stock"
                        class="sigem-config-filter-select {{ filled($this->filtroStockMaterial ?? null) ? 'is-active' : '' }}"
                        style="min-width: 150px;">
                    <option value="">Todo el stock</option>
                    <option value="bajo">⚠️ Stock bajo</option>
                    <option value="con_stock">🟢 Con stock</option>
                    <option value="sin_stock">🔴 Sin stock</option>
                </select>
            @elseif ($catActivo['id'] === 'tipos')
                <select wire:model.live="filtroFamiliaTipo"
                        aria-label="Filtrar por familia de material"
                        class="sigem-config-filter-select {{ filled($this->filtroFamiliaTipo ?? null) ? 'is-active' : '' }}"
                        style="min-width: 170px;">
                    <option value="">Todas las familias</option>
                    @foreach (($opcionesFiltros['familias'] ?? []) as $fam)
                        <option value="{{ $fam }}" title="{{ $fam }}">{{ $fam }}</option>
                    @endforeach
                </select>
            @elseif ($catActivo['id'] === 'proveedores')
                <select wire:model.live="filtroEstadoProveedor"
                        aria-label="Filtrar por estado de proveedor"
                        class="sigem-config-filter-select {{ ($this->filtroEstadoProveedor ?? '') !== '' ? 'is-active' : '' }}"
                        style="min-width: 150px;">
                    <option value="">Todos los estados</option>
                    <option value="1">🟢 Activos</option>
                    <option value="0">🔴 Inactivos</option>
                </select>
            @elseif ($catActivo['id'] === 'usuarios')
                <select wire:model.live="filtroRol"
                        aria-label="Filtrar por rol"
                        class="sigem-config-filter-select {{ filled($this->filtroRol ?? null) ? 'is-active' : '' }}"
                        style="min-width: 150px;">
                    <option value="">Todos los roles</option>
                    @foreach (($opcionesFiltros['roles'] ?? []) as $rolName)
                        <option value="{{ $rolName }}" title="{{ $rolName }}">{{ $rolName }}</option>
                    @endforeach
                </select>
                <select wire:model.live="filtroEstadoUsuario"
                        aria-label="Filtrar por estado de usuario"
                        class="sigem-config-filter-select {{ ($this->filtroEstadoUsuario ?? '') !== '' ? 'is-active' : '' }}"
                        style="min-width: 140px;">
                    <option value="">Todos los estados</option>
                    <option value="1">Activos</option>
                    <option value="0">Inactivos</option>
                </select>
            @endif

            @if ($tieneFiltrosActivos)
                <button type="button"
                        wire:click="limpiarFiltrosCatalogo"
                        class="sigem-rep-btn-sec"
                        style="color: #dc2626; border-color: #fca5a5; background: #fef2f2;"
                        title="Restablecer filtros">
                    ✕ Limpiar filtros
                </button>
            @endif
        </div>
    </div>

    @if ($mostrando > 0)
        <div class="sigem-rep-table-wrap sigem-scroll-top sigem-table-scroll">
            <table class="fi-ta-table sigem-cat-table sigem-table-modern sigem-cat-{{ $catActivo['id'] }}">
                <thead>
                    <tr>
                        @php $headersCount = count($catActivo['headers']); @endphp
                        @foreach ($catActivo['headers'] as $idx => $header)
                            <th class="{{ $idx === 0 ? 'sigem-col-id sigem-cell-id' : ($idx === $headersCount - 1 ? 'sigem-col-actions sigem-cell-actions' : 'sigem-col-content') }}">{{ $header }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($pagedRows as $rowIdx => $row)
                        @php $cellsCount = count($row); @endphp
                        <tr wire:key="cat-{{ $catActivo['id'] }}-{{ $offset + $rowIdx }}-{{ md5((string) ($row[0] ?? ($offset + $rowIdx))) }}">
                            @foreach ($row as $idx => $cell)
                                @php
                                    $cellPlain = trim(strip_tags((string) $cell));
                                    $esCeldaIdSecuencial = $idx === 0 && preg_match('/^#\d+$/', $cellPlain);
                                    $tdClass = match (true) {
                                        $idx === 0 => 'sigem-col-id sigem-cell-id',
                                        $idx === $cellsCount - 1 => 'sigem-col-actions sigem-cell-actions fi-ta-actions-cell',
                                        $idx === 1 => 'sigem-col-content sigem-cell-primary sigem-cell-truncate',
                                        default => 'sigem-col-content sigem-cell-truncate',
                                    };
                                @endphp
                                <td class="{{ $tdClass }}" @if ($idx > 0 && $idx < $cellsCount - 1 && $cellPlain !== '') title="{{ $cellPlain }}" @endif>
                                    @if ($esCeldaIdSecuencial)
                                        <span class="sigem-td-folio">#{{ $offset + $rowIdx + 1 }}</span>
                                    @else
                                        {!! $cell !!}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="sigem-table-footer">
            <span class="sigem-table-footer-info">
                Se muestran de {{ $from }} a {{ $to }} de {{ $mostrando }} registros
            </span>
            <div class="sigem-table-footer-pagination">
                @if ($lastPage > 1)
                    <button type="button" wire:click="previousCatalogoPage" @disabled($currentPage <= 1)>Anterior</button>
                    <span>Página {{ $currentPage }} de {{ $lastPage }}</span>
                    <button type="button" wire:click="nextCatalogoPage({{ $lastPage }})" @disabled($currentPage >= $lastPage)>Siguiente</button>
                @endif
                <span>por página</span>
                <select wire:model.live="perPage" aria-label="Registros por página">
                    <option value="10">10</option>
                    <option value="20">20</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
            </div>
        </div>
    @else
        <div class="sigem-empty-state">
            <div class="sigem-empty-state-icon">{{ $tieneFiltrosActivos ? '🔍' : $emptyMeta['icono'] }}</div>
            <div class="sigem-empty-state-title">
                {{ $tieneFiltrosActivos ? 'Sin coincidencias para los filtros actuales' : $emptyMeta['titulo'] }}
            </div>
            <div class="sigem-empty-state-desc">
                {{ $tieneFiltrosActivos ? 'Prueba cambiando el término de búsqueda o pulsa "Quitar filtros".' : $emptyMeta['desc'] }}
            </div>
        </div>
    @endif
</div>
</div>
