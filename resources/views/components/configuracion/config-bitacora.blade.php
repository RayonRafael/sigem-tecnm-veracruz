@props([
    'bitacoraRows' => [],
    'bitacoraTotal' => null,
    'usuarios' => [],
])

@php
    $mostrandoBitacora = count($bitacoraRows);
    $totalBitacora = $bitacoraTotal !== null ? (int) $bitacoraTotal : $mostrandoBitacora;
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

    {{-- Barra de filtros --}}
    <div class="sigem-bitacora-filters">
        <input type="text"
               wire:model.live.debounce.300ms="bitacoraSearch"
               placeholder="🔍 Buscar usuario, equipo, evento o detalle..."
               aria-label="Buscar en bitácora"
               style="min-width: 220px; flex: 1;">

        <select wire:model.live="bitacoraUsuario" aria-label="Filtrar bitácora por usuario" style="min-width: 170px;">
            <option value="">Todos los usuarios</option>
            @foreach ($usuarios as $uid => $uname)
                <option value="{{ $uid }}">{{ $uname }}</option>
            @endforeach
        </select>

        <select wire:model.live="bitacoraRol" aria-label="Filtrar bitácora por rol" style="min-width: 150px;">
            <option value="">Todos los roles</option>
            <option value="Administrador">Administrador</option>
            <option value="Servicio Social">Servicio Social</option>
        </select>

        <select wire:model.live="bitacoraAccion" aria-label="Filtrar bitácora por acción" style="min-width: 150px;">
            <option value="">Todas las acciones</option>
            <option value="created">Creación</option>
            <option value="updated">Actualización</option>
            <option value="deleted">Eliminación</option>
        </select>

        <button type="button"
                wire:click="limpiarFiltrosBitacora"
                wire:loading.attr="disabled"
                class="sigem-rep-btn-sec"
                title="Restablecer filtros">
            ✕ Quitar filtros
        </button>
    </div>

    {{-- Tabla de bitácora --}}
    <div class="sigem-rep-view sigem-table-container">
        <div class="sigem-rep-vh">
            <div class="sigem-rep-meta">
                @if ($totalBitacora > $mostrandoBitacora)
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
                            <tr wire:key="bitacora-row-{{ $brow['id'] ?? $bIdx }}">
                                <td class="sigem-col-id"><span class="sigem-td-folio">#{{ $loop->iteration }}</span></td>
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
        @else
            <div class="sigem-empty-state">
                <div class="sigem-empty-state-icon">📉</div>
                <div class="sigem-empty-state-title">No hay movimientos registrados</div>
                <div class="sigem-empty-state-desc">Los movimientos aparecerán cronológicamente</div>
            </div>
        @endif
    </div>
</div>
