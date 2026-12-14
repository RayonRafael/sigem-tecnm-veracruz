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
                        class="sigem-rep-btn-sec"
                        style="color: #dc2626; border-color: #fca5a5; background: #fef2f2;"
                        title="Restablecer filtros de papelera">
                    ✕ Quitar filtros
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
                                                class="sigem-btn-restaurar"
                                                style="display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 7px; border: 1px solid #bfdbfe; background: #eff6ff; cursor: pointer; font-size: 15px; line-height: 1;">
                                            🔄
                                        </button>
                                        <button type="button"
                                                wire:click="mountAction('purgarPapelera', { tipo: '{{ $item['tipo'] }}', id: {{ $item['id'] }} })"
                                                wire:loading.attr="disabled"
                                                title="Purgar permanentemente"
                                                aria-label="Purgar permanentemente {{ $item['nombre'] }}"
                                                class="sigem-btn-purgar"
                                                style="display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 7px; border: 1px solid #fecaca; background: #fef2f2; cursor: pointer; font-size: 15px; line-height: 1;">
                                            🗑️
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
