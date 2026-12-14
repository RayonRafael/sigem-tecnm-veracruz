@props([
    'bitacoraRows' => [],
    'bitacoraTotal' => null,
    'bitacoraTotalBase' => null,
    'bitacoraPage' => 1,
    'bitacoraPerPage' => 50,
    'bitacoraLastPage' => 1,
    'tieneFiltrosActivos' => false,
    'usuarios' => [],
    'roles' => [],
    'acciones' => [],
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
    $conteoColBit = collect([
        $this->bitacoraUsuario ?? '',
        $this->bitacoraRol ?? '',
        $this->bitacoraAccion ?? '',
        $this->bitacoraModelo ?? '',
    ])->filter(fn ($v) => filled($v))->count();
@endphp

<div class="sigem-mod-bitacora">
    <div class="sigem-mod-breadcrumb">
        <div>
            <div class="sigem-mod-breadcrumb-title">
                <span>📉 Bitácora de actividades</span>
                <span aria-hidden="true">·</span>
                <span class="sigem-mod-pill" aria-live="polite">{{ $totalBitacora }} eventos registrados</span>
            </div>
            <p class="sigem-mod-breadcrumb-sub">
                Registro cronológico de operaciones, accesos y modificaciones auditables en el sistema.
            </p>
        </div>
    </div>

    {{-- Barra superior limpia: búsqueda global + rango de fechas + quitar filtros (categóricos en encabezados) --}}
    <div class="sigem-filters-shell" x-data="{ mobileColsOpen: false }">
        <div class="sigem-bitacora-filters">
            <input type="text"
                   wire:model.live.debounce.300ms="bitacoraSearch"
                   placeholder="🔍 Buscar usuario, equipo, evento o detalle..."
                   aria-label="Buscar en bitácora"
                   style="min-width: 240px; flex: 1;">

            <input type="date"
                   wire:model.live="bitacoraFechaDesde"
                   aria-label="Bitácora desde fecha"
                   title="Desde fecha"
                   style="min-width: 140px;">

            <input type="date"
                   wire:model.live="bitacoraFechaHasta"
                   aria-label="Bitácora hasta fecha"
                   title="Hasta fecha"
                   style="min-width: 140px;">

            @if ($tieneFiltrosActivos)
                <button type="button"
                        wire:click="limpiarFiltrosBitacora"
                        wire:loading.attr="disabled"
                        class="sigem-rep-btn-sec"
                        style="color: #dc2626; border-color: #fca5a5; background: #fef2f2;"
                        title="Restablecer filtros">
                    ✕ Quitar filtros
                </button>
            @endif
        </div>

        {{-- Acordeón móvil para los 4 filtros de columna --}}
        <div class="sigem-mobile-col-filters">
            <button type="button"
                    class="sigem-filters-mobile-toggle"
                    @click="mobileColsOpen = !mobileColsOpen"
                    :aria-expanded="mobileColsOpen ? 'true' : 'false'">
                <span>🎛 Filtros por columna</span>
                @if ($conteoColBit > 0)
                    <span class="sigem-filters-active-count">{{ $conteoColBit }}</span>
                @endif
                <span class="sigem-filters-chevron" x-text="mobileColsOpen ? '▲' : '▼'">▼</span>
            </button>
            <div class="sigem-mobile-col-drawer" :class="{ 'is-open': mobileColsOpen }">
                <select wire:model.live="bitacoraUsuario" aria-label="Usuario (móvil)" class="{{ filled($this->bitacoraUsuario ?? null) ? 'is-active' : '' }}">
                    <option value="">Todos los usuarios</option>
                    @foreach ($usuarios as $uid => $uname)
                        <option value="{{ $uid }}">{{ $uname }}</option>
                    @endforeach
                </select>
                <select wire:model.live="bitacoraRol" aria-label="Rol (móvil)" class="{{ filled($this->bitacoraRol ?? null) ? 'is-active' : '' }}">
                    <option value="">Todos los roles</option>
                    @foreach ($roles as $rolVal => $rolLabel)
                        <option value="{{ $rolVal }}">{{ $rolLabel }}</option>
                    @endforeach
                </select>
                <select wire:model.live="bitacoraAccion" aria-label="Acción (móvil)" class="{{ filled($this->bitacoraAccion ?? null) ? 'is-active' : '' }}">
                    <option value="">Todas las acciones</option>
                    @foreach ($acciones as $accVal => $accLabel)
                        <option value="{{ $accVal }}">{{ $accLabel }}</option>
                    @endforeach
                </select>
                <select wire:model.live="bitacoraModelo" aria-label="Módulo (móvil)" class="{{ filled($this->bitacoraModelo ?? null) ? 'is-active' : '' }}">
                    <option value="">Todos los módulos</option>
                    @foreach ($modelos as $modeloClass => $modeloLabel)
                        <option value="{{ $modeloClass }}">{{ $modeloLabel }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>

    {{-- Tabla de bitácora con filtros categóricos en encabezados --}}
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

        @if (count($bitacoraRows) > 0 || $tieneFiltrosActivos)
            <div class="sigem-rep-table-wrap sigem-scroll-top sigem-table-scroll">
                <table class="fi-ta-table sigem-table-modern sigem-table">
                    <thead>
                        <tr>
                            <th class="sigem-col-id">#</th>
                            <th>Fecha</th>
                            <th class="sigem-th-filterable">
                                <span class="sigem-th-label">Usuario</span>
                                <select class="sigem-col-filter {{ filled($this->bitacoraUsuario ?? null) ? 'is-active' : '' }}"
                                        wire:model.live="bitacoraUsuario"
                                        aria-label="Filtrar bitácora por usuario">
                                    <option value="">Todos</option>
                                    @foreach ($usuarios as $uid => $uname)
                                        <option value="{{ $uid }}">{{ $uname }}</option>
                                    @endforeach
                                </select>
                            </th>
                            <th class="sigem-th-filterable">
                                <span class="sigem-th-label">Rol</span>
                                <select class="sigem-col-filter {{ filled($this->bitacoraRol ?? null) ? 'is-active' : '' }}"
                                        wire:model.live="bitacoraRol"
                                        aria-label="Filtrar bitácora por rol">
                                    <option value="">Todos</option>
                                    @foreach ($roles as $rolVal => $rolLabel)
                                        <option value="{{ $rolVal }}">{{ $rolLabel }}</option>
                                    @endforeach
                                </select>
                            </th>
                            <th class="sigem-th-filterable">
                                <span class="sigem-th-label">Acción</span>
                                <select class="sigem-col-filter {{ filled($this->bitacoraAccion ?? null) ? 'is-active' : '' }}"
                                        wire:model.live="bitacoraAccion"
                                        aria-label="Filtrar bitácora por acción">
                                    <option value="">Todas</option>
                                    @foreach ($acciones as $accVal => $accLabel)
                                        <option value="{{ $accVal }}">{{ $accLabel }}</option>
                                    @endforeach
                                </select>
                            </th>
                            <th class="sigem-th-filterable">
                                <span class="sigem-th-label">Equipo</span>
                                <select class="sigem-col-filter {{ filled($this->bitacoraModelo ?? null) ? 'is-active' : '' }}"
                                        wire:model.live="bitacoraModelo"
                                        aria-label="Filtrar bitácora por módulo afectado">
                                    <option value="">Todos los módulos</option>
                                    @foreach ($modelos as $modeloClass => $modeloLabel)
                                        <option value="{{ $modeloClass }}">{{ $modeloLabel }}</option>
                                    @endforeach
                                </select>
                            </th>
                            <th style="text-align: left !important;">Detalle</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($bitacoraRows as $bIdx => $brow)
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
                        @empty
                            <tr>
                                <td colspan="7" style="padding: 24px 16px;">
                                    <div class="sigem-empty-state" style="padding: 12px 0;">
                                        <div class="sigem-empty-state-icon">🔍</div>
                                        <div class="sigem-empty-state-title">No hay movimientos registrados</div>
                                        <div class="sigem-empty-state-desc">Los movimientos aparecerán cronológicamente. Ajusta los filtros o pulsa "Quitar filtros".</div>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($totalBitacora > 0)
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
            @endif
        @else
            <div class="sigem-empty-state">
                <div class="sigem-empty-state-icon">📉</div>
                <div class="sigem-empty-state-title">No hay movimientos registrados</div>
                <div class="sigem-empty-state-desc">Los movimientos aparecerán cronológicamente</div>
            </div>
        @endif
    </div>
</div>
