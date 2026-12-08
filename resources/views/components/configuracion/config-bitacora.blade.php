@props([
    'bitacoraRows' => [],
    'bitacoraTotal' => null,
    'bitacoraTotalBase' => null,
    'bitacoraPage' => 1,
    'bitacoraPerPage' => 20,
    'bitacoraLastPage' => 1,
    'tieneFiltrosActivos' => false,
    'usuarios' => [],
    'modelos' => [],
])

@php
    $mostrandoBitacora = count($bitacoraRows);
    $totalBitacora = $bitacoraTotal !== null ? (int) $bitacoraTotal : $mostrandoBitacora;
    $totalBase = $bitacoraTotalBase !== null ? (int) $bitacoraTotalBase : $totalBitacora;
    $currentPage = max(1, (int) $bitacoraPage);
    $perPage = max(1, (int) $bitacoraPerPage);
    $lastPage = max(1, (int) $bitacoraLastPage);
    $offset = ($currentPage - 1) * $perPage;
    $from = $totalBitacora > 0 ? $offset + 1 : 0;
    $to = $totalBitacora > 0 ? $offset + $mostrandoBitacora : 0;
@endphp

<div class="sigem-mod-bitacora">
    <div class="sigem-mod-breadcrumb">
        <div>
            <div class="sigem-mod-breadcrumb-title">
                <span>📉 Bitácora de actividades</span>
                <span aria-hidden="true">·</span>
                <span class="sigem-mod-pill">{{ $totalBitacora }} eventos registrados</span>
            </div>
            <p class="sigem-mod-breadcrumb-sub">
                Registro cronológico de operaciones, accesos y modificaciones auditables en el sistema.
            </p>
        </div>
    </div>

    {{-- Barra de filtros (colapsable en móvil, consistente con Dashboard) --}}
    <div class="sigem-filters-shell" x-data="{ filtersOpen: false }">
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

        <div class="sigem-bitacora-filters sigem-filters-collapsible" :class="{ 'is-open': filtersOpen }">
            <input type="text"
                   wire:model.live.debounce.300ms="bitacoraSearch"
                   placeholder="🔍 Buscar usuario, equipo, evento o detalle..."
                   aria-label="Buscar en bitácora"
                   style="min-width: 220px; flex: 1;">

            <select wire:model.live="bitacoraUsuario"
                    aria-label="Filtrar bitácora por usuario"
                    class="{{ filled($this->bitacoraUsuario ?? null) ? 'is-active' : '' }}"
                    style="min-width: 160px;">
                <option value="">Todos los usuarios</option>
                @foreach ($usuarios as $uid => $uname)
                    <option value="{{ $uid }}">{{ $uname }}</option>
                @endforeach
            </select>

            <select wire:model.live="bitacoraRol"
                    aria-label="Filtrar bitácora por rol"
                    class="{{ filled($this->bitacoraRol ?? null) ? 'is-active' : '' }}"
                    style="min-width: 145px;">
                <option value="">Todos los roles</option>
                <option value="Administrador">Administrador</option>
                <option value="Servicio Social">Servicio Social</option>
            </select>

            <select wire:model.live="bitacoraAccion"
                    aria-label="Filtrar bitácora por acción"
                    class="{{ filled($this->bitacoraAccion ?? null) ? 'is-active' : '' }}"
                    style="min-width: 145px;">
                <option value="">Todas las acciones</option>
                <option value="created">Creación</option>
                <option value="updated">Actualización</option>
                <option value="deleted">Eliminación</option>
            </select>

            <select wire:model.live="bitacoraModelo"
                    aria-label="Filtrar bitácora por modelo afectado"
                    class="{{ filled($this->bitacoraModelo ?? null) ? 'is-active' : '' }}"
                    style="min-width: 165px;">
                <option value="">Todos los módulos</option>
                @foreach ($modelos as $modeloClass => $modeloLabel)
                    <option value="{{ $modeloClass }}">{{ $modeloLabel }}</option>
                @endforeach
            </select>

            <input type="date"
                   wire:model.live="bitacoraFechaDesde"
                   aria-label="Bitácora desde fecha"
                   title="Desde fecha"
                   style="min-width: 138px;">

            <input type="date"
                   wire:model.live="bitacoraFechaHasta"
                   aria-label="Bitácora hasta fecha"
                   title="Hasta fecha"
                   style="min-width: 138px;">

            @if ($tieneFiltrosActivos)
                <button type="button"
                        wire:click="limpiarFiltrosBitacora"
                        wire:loading.attr="disabled"
                        class="sigem-rep-btn-sec"
                        style="color: #dc2626; border-color: #fca5a5; background: #fef2f2;"
                        title="Restablecer filtros">
                    ✕ Limpiar filtros
                </button>
            @endif
        </div>
    </div>

    {{-- Tabla de bitácora --}}
    <div class="sigem-rep-view sigem-table-container">
        <div class="sigem-rep-vh">
            <div class="sigem-rep-meta" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                @if ($tieneFiltrosActivos)
                    <span class="sigem-config-counter-badge">Mostrando {{ $totalBitacora }} de {{ $totalBase }} resultados</span>
                @elseif ($totalBitacora > $mostrandoBitacora)
                    Mostrando {{ $mostrandoBitacora }} de {{ $totalBitacora }} eventos recientes
                @else
                    Mostrando {{ $mostrandoBitacora }} eventos recientes
                @endif
            </div>
        </div>

        @if (count($bitacoraRows) > 0)
            <div class="sigem-rep-table-wrap sigem-scroll-top sigem-table-scroll">
                <table class="fi-ta-table sigem-table-modern">
                    <thead>
                        <tr>
                            <th class="sigem-col-id">#</th>
                            <th>Fecha</th>
                            <th>Usuario</th>
                            <th>Rol</th>
                            <th>Acción</th>
                            <th>Equipo</th>
                            <th>Detalle</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($bitacoraRows as $bIdx => $brow)
                            @php
                                $equipoTxt = $brow['equipo'] ?? '—';
                                $usuarioPlain = strip_tags((string) ($brow['usuario'] ?? ''));
                            @endphp
                            <tr wire:key="bitacora-row-{{ $brow['id'] ?? ($offset + $bIdx) }}">
                                <td class="sigem-col-id"><span class="sigem-td-folio">#{{ $offset + $loop->iteration }}</span></td>
                                <td class="sigem-cell-date"><span class="sigem-td-folio">{{ $brow['fecha'] }}</span></td>
                                <td class="sigem-cell-primary sigem-cell-truncate" title="{{ $usuarioPlain }}">{!! $brow['usuario'] !!}</td>
                                <td>{!! $brow['rol'] !!}</td>
                                <td>{!! $brow['accion'] !!}</td>
                                <td class="sigem-cell-id">
                                    @if ($equipoTxt !== '—')
                                        <span class="sigem-td-folio">{{ $equipoTxt }}</span>
                                    @else
                                        <span style="color: var(--sig-muted);">—</span>
                                    @endif
                                </td>
                                <td class="sigem-cell-wrap-2-td" title="{{ $brow['detalle'] }}">
                                    <div class="sigem-cell-wrap-2">{{ $brow['detalle'] }}</div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="sigem-table-footer">
                <span class="sigem-table-footer-info">
                    Se muestran de {{ $from }} a {{ $to }} de {{ $totalBitacora }} eventos
                </span>
                <div class="sigem-table-footer-pagination">
                    @if ($lastPage > 1)
                        <button type="button" wire:click="previousBitacoraPage" @disabled($currentPage <= 1)>Anterior</button>
                        <span>Página {{ $currentPage }} de {{ $lastPage }}</span>
                        <button type="button" wire:click="nextBitacoraPage({{ $lastPage }})" @disabled($currentPage >= $lastPage)>Siguiente</button>
                    @endif
                    <span>por página</span>
                    <select wire:model.live="bitacoraPerPage" aria-label="Eventos por página">
                        <option value="10">10</option>
                        <option value="20">20</option>
                        <option value="50">50</option>
                        <option value="100">100</option>
                    </select>
                </div>
            </div>
        @else
            <div class="sigem-empty-state">
                <div class="sigem-empty-state-icon">{{ $tieneFiltrosActivos ? '🔍' : '📉' }}</div>
                <div class="sigem-empty-state-title">
                    {{ $tieneFiltrosActivos ? 'Sin coincidencias para los filtros actuales' : 'No hay movimientos registrados' }}
                </div>
                <div class="sigem-empty-state-desc">
                    {{ $tieneFiltrosActivos ? 'Ajusta los filtros o pulsa "Limpiar filtros".' : 'Los movimientos aparecerán cronológicamente' }}
                </div>
            </div>
        @endif
    </div>
</div>
