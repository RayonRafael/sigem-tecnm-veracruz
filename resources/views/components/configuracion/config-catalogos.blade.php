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
        'tipos_receptor' => ['icono' => '🪪', 'titulo' => 'No hay tipos de receptor registrados', 'desc' => 'Agrega tipos de receptor usando el botón "+ Nuevo tipo de receptor"'],
        'usuarios' => ['icono' => '👥', 'titulo' => 'No hay usuarios registrados', 'desc' => 'Agrega usuarios usando el botón "+ Nuevo usuario"'],
    ];
    $catSlug = $catActivo['id'] ?? $catalogoActivo;
    $emptyMeta = $emptyCatalogos[$catSlug] ?? [
        'icono' => '📭',
        'titulo' => 'No hay registros en este catálogo',
        'desc' => 'Agrega un nuevo registro usando el botón superior.',
    ];
    $allRows = array_values($catActivo['rows'] ?? []);
    $serverPaginated = ! empty($catActivo['server_paginated']);
    $mostrando = $serverPaginated ? (int) ($catActivo['filtered_total'] ?? count($allRows)) : count($allRows);
    $totalCatalogo = (int) ($catActivo['total'] ?? $mostrando);
    $totalCatalogosCount = count($catalogos);
    $porPagina = max(1, (int) ($perPage ?: 10));
    $lastPage = max(1, (int) ceil($mostrando / $porPagina));
    $currentPage = min(max(1, (int) ($catalogoPage ?: 1)), $lastPage);
    $offset = ($currentPage - 1) * $porPagina;
    $pagedRows = $serverPaginated ? $allRows : array_slice($allRows, $offset, $porPagina);
    $from = $mostrando > 0 ? $offset + 1 : 0;
    $to = $mostrando > 0 ? $offset + count($pagedRows) : 0;

    // Filtros en encabezados SOLO en columnas categóricas donde tiene sentido (0 en Departamentos, Marcas, Unidades)
    $filtrosColumnaCat = match ($catSlug) {
        'areas' => [
            'departamento' => [
                'model' => 'filtroDepartamento',
                'all' => 'Todos',
                'options' => $opcionesFiltros['departamentos'] ?? [],
                'active' => filled($this->filtroDepartamento ?? null),
                'aria' => 'Filtrar áreas por departamento',
            ],
        ],
        'receptores' => [
            'tipo' => [
                'model' => 'filtroTipoReceptor',
                'all' => 'Todos',
                'options' => $opcionesFiltros['tipos_receptor'] ?? [],
                'active' => filled($this->filtroTipoReceptor ?? null),
                'aria' => 'Filtrar receptores por tipo',
            ],
            'departamento' => [
                'model' => 'filtroDepartamento',
                'all' => 'Todos',
                'options' => $opcionesFiltros['departamentos'] ?? [],
                'active' => filled($this->filtroDepartamento ?? null),
                'aria' => 'Filtrar receptores por departamento',
            ],
            'área' => [
                'model' => 'filtroArea',
                'all' => 'Todas',
                'options' => $opcionesFiltros['areas'] ?? [],
                'active' => filled($this->filtroArea ?? null),
                'aria' => 'Filtrar receptores por área',
            ],
        ],
        'materiales' => [
            'marca' => [
                'model' => 'filtroMarca',
                'all' => 'Todas',
                'options' => $opcionesFiltros['marcas'] ?? [],
                'active' => filled($this->filtroMarca ?? null),
                'aria' => 'Filtrar materiales por marca',
            ],
            'tipo' => [
                'model' => 'filtroTipoMaterial',
                'all' => 'Todos',
                'options' => $opcionesFiltros['tipos'] ?? [],
                'active' => filled($this->filtroTipoMaterial ?? null),
                'aria' => 'Filtrar materiales por tipo',
            ],
            'stock' => [
                'model' => 'filtroStockMaterial',
                'all' => 'Todos',
                'options' => [
                    'bajo' => 'Stock bajo',
                    'con_stock' => 'Con stock',
                    'sin_stock' => 'Sin stock',
                ],
                'active' => filled($this->filtroStockMaterial ?? null),
                'aria' => 'Filtrar materiales por stock',
            ],
        ],
        'tipos' => [
            'familia' => [
                'model' => 'filtroFamiliaTipo',
                'all' => 'Todas',
                'options' => $opcionesFiltros['familias'] ?? [],
                'active' => filled($this->filtroFamiliaTipo ?? null),
                'aria' => 'Filtrar tipos por familia',
            ],
        ],
        'proveedores' => [
            'estado' => [
                'model' => 'filtroEstadoProveedor',
                'all' => 'Todos',
                'options' => ['1' => 'Activos', '0' => 'Inactivos'],
                'active' => ($this->filtroEstadoProveedor ?? '') !== '',
                'aria' => 'Filtrar proveedores por estado',
            ],
        ],
        'usuarios' => [
            'rol' => [
                'model' => 'filtroRol',
                'all' => 'Todos',
                'options' => $opcionesFiltros['roles'] ?? [],
                'active' => filled($this->filtroRol ?? null),
                'aria' => 'Filtrar usuarios por rol',
            ],
            'estado' => [
                'model' => 'filtroEstadoUsuario',
                'all' => 'Todos',
                'options' => ['1' => 'Activos', '0' => 'Inactivos'],
                'active' => ($this->filtroEstadoUsuario ?? '') !== '',
                'aria' => 'Filtrar usuarios por estado',
            ],
        ],
        default => [], // Departamentos, Marcas, Unidades: 0 filtros por columna
    };
    $conteoColCat = collect($filtrosColumnaCat)->filter(fn ($f) => ! empty($f['active']))->count();
@endphp

<div class="sigem-cat-{{ $catSlug }}">
<div class="sigem-note-strip">
    <span style="font-size: 20px; line-height: 1;">💡</span>
    <div>
        Los catálogos alimentan los formularios del sistema (altas de equipos, solicitudes, mantenimientos).
        Cárgalos al inicio del ciclo; después solo necesitarás ediciones puntuales.
    </div>
</div>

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
                    class="sigem-btn sigem-btn--primary sigem-btn--md sigem-rep-btn-primary"
                    title="Crear nuevo registro en este catálogo">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                </svg>
                <span>Nuevo {{ $catActivo['singular'] }}</span>
            </button>
            <a href="{{ $catActivo['indexUrl'] }}"
               class="sigem-rep-btn-sec"
               title="Abrir la gestión completa con filtros y paginado">
                Gestionar en catálogo completo →
            </a>
        </div>
    </div>

    {{-- Barra superior limpia: búsqueda global + quitar filtros (filtros categóricos viven en encabezados) --}}
    <div class="sigem-filters-shell sigem-filters-shell--embedded" x-data="{ mobileColsOpen: false }">
        <div class="sigem-bitacora-filters" style="border-bottom: 1px solid var(--sig-border); margin-bottom: 0; padding: 10px 16px;">
            <div class="sigem-config-search">
                <span class="sigem-config-search-icon" aria-hidden="true">🔍</span>
                <input type="text"
                       wire:model.live.debounce.300ms="catalogoSearch"
                       aria-label="Buscar en catálogo"
                       placeholder="{{ $placeholder }}">
            </div>

            @if ($tieneFiltrosActivos)
                <button type="button"
                        wire:click="limpiarFiltrosCatalogo"
                        class="sigem-btn sigem-btn--danger-ghost sigem-btn--sm"
                        title="Restablecer filtros">
                    Quitar filtros
                </button>
            @endif
        </div>

        @if (! empty($filtrosColumnaCat))
            <div class="sigem-mobile-col-filters sigem-mobile-col-filters--embedded">
                <button type="button"
                        class="sigem-filters-mobile-toggle"
                        @click="mobileColsOpen = !mobileColsOpen"
                        :aria-expanded="mobileColsOpen ? 'true' : 'false'">
                    <span>🎛 Filtros por columna</span>
                    @if ($conteoColCat > 0)
                        <span class="sigem-filters-active-count">{{ $conteoColCat }}</span>
                    @endif
                    <span class="sigem-filters-chevron" x-text="mobileColsOpen ? '▲' : '▼'">▼</span>
                </button>
                <div class="sigem-mobile-col-drawer" :class="{ 'is-open': mobileColsOpen }">
                    @foreach ($filtrosColumnaCat as $colKey => $fCfg)
                        <select wire:model.live="{{ $fCfg['model'] }}"
                                aria-label="{{ $fCfg['aria'] }} (móvil)"
                                class="sigem-config-filter-select {{ $fCfg['active'] ? 'is-active' : '' }}">
                            <option value="">{{ ucfirst($colKey) }}: {{ $fCfg['all'] }}</option>
                            @foreach ($fCfg['options'] as $optVal => $optLbl)
                                <option value="{{ $optVal }}" title="{{ $optLbl }}">{{ $optLbl }}</option>
                            @endforeach
                        </select>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    @if ($mostrando > 0 || $tieneFiltrosActivos)
        <div class="sigem-rep-table-wrap sigem-scroll-top sigem-table-scroll">
            <table class="fi-ta-table sigem-cat-table sigem-table-modern sigem-table sigem-cat-{{ $catActivo['id'] }}">
                <thead>
                    <tr>
                        @php $headersCount = count($catActivo['headers']); @endphp
                        @foreach ($catActivo['headers'] as $idx => $header)
                            @php
                                $hNorm = mb_strtolower(trim((string) $header), 'UTF-8');
                                $colFilter = $filtrosColumnaCat[$hNorm] ?? null;
                                $thClass = $idx === 0
                                    ? 'sigem-col-id sigem-cell-id'
                                    : ($idx === $headersCount - 1 ? 'sigem-col-actions sigem-cell-actions' : 'sigem-col-content');
                            @endphp
                            <th class="{{ $thClass }} {{ $colFilter ? 'sigem-th-filterable' : '' }}">
                                <span class="sigem-th-label">{{ $header }}</span>
                                @if ($colFilter)
                                    <select class="sigem-col-filter {{ $colFilter['active'] ? 'is-active' : '' }}"
                                            wire:model.live="{{ $colFilter['model'] }}"
                                            aria-label="{{ $colFilter['aria'] }}">
                                        <option value="">{{ $colFilter['all'] }}</option>
                                        @foreach ($colFilter['options'] as $optVal => $optLbl)
                                            <option value="{{ $optVal }}" title="{{ $optLbl }}">{{ $optLbl }}</option>
                                        @endforeach
                                    </select>
                                @endif
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($pagedRows as $rowIdx => $row)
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
                    @empty
                        <tr>
                            <td colspan="{{ count($catActivo['headers']) }}" style="padding: 24px 16px;">
                                <div class="sigem-empty-state" style="padding: 12px 0;">
                                    <div class="sigem-empty-state-icon">🔍</div>
                                    <div class="sigem-empty-state-title">Sin coincidencias para los filtros actuales</div>
                                    <div class="sigem-empty-state-desc">Prueba cambiando el término de búsqueda o pulsa "Quitar filtros".</div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($mostrando > 0)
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
        @endif
    @else
        <div class="sigem-empty-state">
            <div class="sigem-empty-state-icon">{{ $emptyMeta['icono'] }}</div>
            <div class="sigem-empty-state-title">{{ $emptyMeta['titulo'] }}</div>
            <div class="sigem-empty-state-desc">{{ $emptyMeta['desc'] }}</div>
        </div>
    @endif
</div>
</div>
