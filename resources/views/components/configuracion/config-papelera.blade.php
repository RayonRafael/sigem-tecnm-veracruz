@props([
    'papelera' => [],
    'resumenTipos' => ['total' => 0, 'badges' => []],
    'tipos' => [],
    'papeleraTipo' => '',
    'tieneFiltrosActivos' => false,
])

@php
    $datos = $papelera['datos'] ?? [];
    $total = (int) ($papelera['total'] ?? count($datos));
    $mostrando = (int) ($papelera['mostrando'] ?? count($datos));
    $currentPage = max(1, (int) ($papelera['page'] ?? 1));
    $perPage = max(1, (int) ($papelera['per_page'] ?? 10));
    $lastPage = max(1, (int) ($papelera['last_page'] ?? 1));
    $from = (int) ($papelera['from'] ?? 0);
    $to = (int) ($papelera['to'] ?? 0);
    $offset = ($currentPage - 1) * $perPage;

    $totalGeneral = (int) ($resumenTipos['total'] ?? $total);
    $badges = $resumenTipos['badges'] ?? [];
    $conteoColPapelera = filled($papeleraTipo) ? 1 : 0;
@endphp

<div class="sigem-mod-bitacora sigem-mod-papelera">
    {{-- Encabezado --}}
    <div class="sigem-mod-breadcrumb">
        <div>
            <div class="sigem-mod-breadcrumb-title">
                <span>🗑️ Papelera</span>
                <span aria-hidden="true">·</span>
                <span class="sigem-mod-pill" aria-live="polite">
                    {{ $totalGeneral }} {{ $totalGeneral === 1 ? 'elemento eliminado' : 'elementos eliminados' }}
                </span>
            </div>
            <p class="sigem-mod-breadcrumb-sub">
                Registros eliminados con SoftDeletes que puedes restaurar o purgar permanentemente.
            </p>
        </div>
    </div>

    {{-- Contadores por tipo (badges clicables para filtrado rápido) --}}
    <div class="sigem-config-nav-panel">
        <div class="sigem-cat-tabs" role="group" aria-label="Filtrar papelera por tipo de registro">
            <button type="button"
                    wire:click="seleccionarTipoPapelera('')"
                    class="sigem-cat-tab {{ $papeleraTipo === '' ? 'active is-active' : '' }}"
                    title="Mostrar todos los tipos eliminados">
                📋 Todos
                <b>{{ $totalGeneral }}</b>
            </button>

            @foreach ($badges as $badge)
                @php
                    $esActivo = $papeleraTipo === $badge['tipo'];
                    $esVacio = ((int) $badge['count']) === 0;
                @endphp
                <button type="button"
                        wire:click="seleccionarTipoPapelera('{{ $badge['tipo'] }}')"
                        class="sigem-cat-tab {{ $esActivo ? 'active is-active' : '' }}"
                        @if ($esVacio && ! $esActivo) style="opacity: 0.62;" @endif
                        title="Filtrar por {{ $badge['label'] }}">
                    {{ $badge['icon'] }} {{ $badge['label'] }}
                    <b>{{ $badge['count'] }}</b>
                </button>
            @endforeach
        </div>
    </div>

    {{-- Barra de filtros superior + acordeón móvil (<=767px) --}}
    <div class="sigem-filters-shell" x-data="{ mobileColsOpen: false }">
        <div class="sigem-bitacora-filters">
            <input type="text"
                   wire:model.live.debounce.300ms="papeleraBusqueda"
                   placeholder="🔍 Buscar nombre, código o usuario..."
                   aria-label="Buscar en papelera"
                   style="min-width: 240px; flex: 1;">

            <input type="date"
                   wire:model.live="papeleraFechaDesde"
                   aria-label="Papelera desde fecha"
                   title="Eliminado desde"
                   style="min-width: 140px;">

            <input type="date"
                   wire:model.live="papeleraFechaHasta"
                   aria-label="Papelera hasta fecha"
                   title="Eliminado hasta"
                   style="min-width: 140px;">

            @if ($tieneFiltrosActivos)
                <button type="button"
                        wire:click="limpiarFiltrosPapelera"
                        wire:loading.attr="disabled"
                        class="sigem-btn sigem-btn--danger-ghost sigem-btn--sm"
                        title="Restablecer filtros de papelera">
                    Quitar filtros
                </button>
            @endif
        </div>

        {{-- Acordeón móvil para filtro por tipo (<=767px) --}}
        <div class="sigem-mobile-col-filters">
            <button type="button"
                    class="sigem-filters-mobile-toggle"
                    @click="mobileColsOpen = !mobileColsOpen"
                    :aria-expanded="mobileColsOpen ? 'true' : 'false'">
                <span>🎛 Filtros por columna</span>
                @if ($conteoColPapelera > 0)
                    <span class="sigem-filters-active-count">{{ $conteoColPapelera }}</span>
                @endif
                <span class="sigem-filters-chevron" x-text="mobileColsOpen ? '▲' : '▼'">▼</span>
            </button>
            <div class="sigem-mobile-col-drawer" :class="{ 'is-open': mobileColsOpen }">
                <select wire:model.live="papeleraTipo"
                        aria-label="Filtrar papelera por tipo (móvil)"
                        class="{{ filled($papeleraTipo) ? 'is-active' : '' }}">
                    <option value="">Todos los tipos</option>
                    @foreach ($tipos as $tipoKey => $tipoPlural)
                        <option value="{{ $tipoKey }}">{{ $tipoPlural }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>

    {{-- Contenedor principal de la tabla --}}
    <div class="sigem-rep-view sigem-table-container">
        <div class="sigem-rep-vh">
            <div class="sigem-rep-meta" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                @if ($tieneFiltrosActivos)
                    <span class="sigem-config-counter-badge">Mostrando {{ $total }} de {{ $totalGeneral }} resultados</span>
                @else
                    Mostrando {{ $mostrando }} de {{ $total }} elementos eliminados
                @endif
            </div>
        </div>

        @if ($totalGeneral > 0 || $tieneFiltrosActivos)
            <div class="sigem-rep-table-wrap sigem-scroll-top sigem-table-scroll">
                <table class="fi-ta-table sigem-table-modern sigem-table">
                    <thead>
                        <tr>
                            <th class="sigem-col-id">#</th>
                            <th class="sigem-th-filterable">
                                <span class="sigem-th-label">Tipo</span>
                                <select class="sigem-col-filter {{ filled($papeleraTipo) ? 'is-active' : '' }}"
                                        wire:model.live="papeleraTipo"
                                        aria-label="Filtrar papelera por tipo">
                                    <option value="">Todos</option>
                                    @foreach ($tipos as $tipoKey => $tipoPlural)
                                        <option value="{{ $tipoKey }}">{{ $tipoPlural }}</option>
                                    @endforeach
                                </select>
                            </th>
                            <th><span class="sigem-th-label">Nombre</span></th>
                            <th><span class="sigem-th-label">Eliminó</span></th>
                            <th><span class="sigem-th-label">Fecha</span></th>
                            <th class="sigem-col-actions"><span class="sigem-th-label">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($datos as $item)
                            <tr wire:key="papelera-{{ $item['tipo'] }}-{{ $item['id'] }}">
                                <td class="sigem-col-id">
                                    <span class="sigem-td-folio">#{{ $offset + $loop->iteration }}</span>
                                </td>
                                <td>
                                    <span class="sigem-mod-pill" style="white-space: nowrap;">
                                        {{ $item['tipo_icon'] ?? '📄' }} {{ $item['tipo_label'] }}
                                    </span>
                                </td>
                                <td class="sigem-cell-primary sigem-cell-truncate" title="{{ $item['nombre'] }}">
                                    <div style="font-weight: 600;">{{ $item['nombre'] }}</div>
                                    @if (! empty($item['detalle']))
                                        <div style="font-size: 11.5px; color: var(--sig-muted);">{{ $item['detalle'] }}</div>
                                    @endif
                                </td>
                                <td class="sigem-cell-truncate" title="{{ $item['eliminado_por'] }}">
                                    {{ $item['eliminado_por'] }}
                                </td>
                                <td class="sigem-cell-date">
                                    <span class="sigem-td-folio">{{ $item['fecha'] }}</span>
                                </td>
                                <td class="sigem-col-actions" style="white-space: nowrap; text-align: center;">
                                    <div style="display: inline-flex; align-items: center; justify-content: center; gap: 6px;">
                                        <button type="button"
                                                wire:click="restaurarPapelera('{{ $item['tipo'] }}', {{ $item['id'] }})"
                                                wire:loading.attr="disabled"
                                                title="Restaurar registro"
                                                aria-label="Restaurar {{ $item['nombre'] }}"
                                                class="sigem-btn-restaurar sigem-icon-btn sigem-icon-btn--view">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                <path fill-rule="evenodd" d="M7.793 2.232a.75.75 0 0 1-.025 1.06L3.622 7.25h10.003a5.375 5.375 0 0 1 0 10.75H10.75a.75.75 0 0 1 0-1.5h2.875a3.875 3.875 0 0 0 0-7.75H3.622l4.146 3.957a.75.75 0 0 1-1.036 1.085l-5.5-5.25a.75.75 0 0 1 0-1.085l5.5-5.25a.75.75 0 0 1 1.06.025Z" clip-rule="evenodd" />
                                            </svg>
                                        </button>
                                        <button type="button"
                                                wire:click="mountAction('purgarPapelera', { tipo: '{{ $item['tipo'] }}', id: {{ $item['id'] }} })"
                                                wire:loading.attr="disabled"
                                                title="Purgar permanentemente"
                                                aria-label="Purgar permanentemente {{ $item['nombre'] }}"
                                                class="sigem-btn-purgar sigem-icon-btn sigem-icon-btn--danger">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                <path fill-rule="evenodd" d="M8.75 1A2.75 2.75 0 0 0 6 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 1 0 .23 1.482l.149-.022.841 10.518A2.75 2.75 0 0 0 7.596 19h4.807a2.75 2.75 0 0 0 2.742-2.53l.841-10.52.149.023a.75.75 0 0 0 .23-1.482A41.03 41.03 0 0 0 14 4.193V3.75A2.75 2.75 0 0 0 11.25 1h-2.5ZM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4ZM8.58 7.72a.75.75 0 0 0-1.5.06l.3 7.5a.75.75 0 1 0 1.5-.06l-.3-7.5Zm4.34.06a.75.75 0 1 0-1.5-.06l-.3 7.5a.75.75 0 1 0 1.5-.06l.3-7.5Z" clip-rule="evenodd" />
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" style="padding: 24px 16px;">
                                    <div class="sigem-empty-state" style="padding: 12px 0;">
                                        <div class="sigem-empty-state-icon">🔍</div>
                                        <div class="sigem-empty-state-title">Sin coincidencias en la papelera</div>
                                        <div class="sigem-empty-state-desc">No se encontraron elementos eliminados con esos filtros. Pulsa "Quitar filtros" para ver todo.</div>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($total > 0)
                <div class="sigem-table-footer">
                    <span class="sigem-table-footer-info">
                        Se muestran de {{ $from }} a {{ $to }} de {{ $total }} elementos
                    </span>
                    <div class="sigem-table-footer-pagination">
                        @if ($lastPage > 1)
                            <button type="button" wire:click="previousPapeleraPage" @disabled($currentPage <= 1)>Anterior</button>
                            <span>Página {{ $currentPage }} de {{ $lastPage }}</span>
                            <button type="button" wire:click="nextPapeleraPage({{ $lastPage }})" @disabled($currentPage >= $lastPage)>Siguiente</button>
                        @endif
                        <span>por página</span>
                        <select wire:model.live="papeleraPerPage" aria-label="Elementos de papelera por página">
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
                <div class="sigem-empty-state-icon">🗑️</div>
                <div class="sigem-empty-state-title">La papelera está vacía</div>
                <div class="sigem-empty-state-desc">No hay registros eliminados actualmente. Cuando elimines un registro sin dependencias, aparecerá aquí para poder restaurarlo.</div>
            </div>
        @endif
    </div>
</div>
