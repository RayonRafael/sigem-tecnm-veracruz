@props([
    'panel' => 'admin',
    'isSkeletonPreview' => false,
    'items' => [],
    'mostrarColumnaRenta' => false,
    'emptyMessage' => 'No hay registros de inventario disponibles.',
    'tieneFiltrosActivos' => false,
])

@if($isSkeletonPreview)
    {{-- SKELETON: TABLA INVENTARIO (5 FILAS) --}}
    <tbody>
        @for($i = 0; $i < 5; $i++)
            <tr class="sigem-skeleton-tr">
                <td style="width: 44px; text-align: center;"><span class="sigem-skeleton" style="width: 16px; height: 16px; border-radius: 4px; display: inline-block;"></span></td>
                <td class="sigem-col-id" style="text-align: center;"><span class="sigem-skeleton sigem-skeleton-cell" style="width: 24px;"></span></td>
                <td><span class="sigem-skeleton sigem-skeleton-cell" style="width: 120px;"></span></td>
                <td>
                    <div style="display: flex; flex-direction: column; gap: 4px;">
                        <span class="sigem-skeleton sigem-skeleton-cell" style="width: 140px; height: 16px;"></span>
                        <span class="sigem-skeleton sigem-skeleton-cell" style="width: 90px; height: 12px;"></span>
                    </div>
                </td>
                <td><span class="sigem-skeleton sigem-skeleton-cell" style="width: 75px; height: 22px; border-radius: 9999px;"></span></td>
                <td><span class="sigem-skeleton sigem-skeleton-cell" style="width: 95px; height: 22px; border-radius: 9999px;"></span></td>
                <td><span class="sigem-skeleton sigem-skeleton-cell" style="width: 100px;"></span></td>
                <td><span class="sigem-skeleton sigem-skeleton-cell" style="width: 105px;"></span></td>
                <td><span class="sigem-skeleton sigem-skeleton-cell" style="width: 90px;"></span></td>
                <td><span class="sigem-skeleton sigem-skeleton-cell" style="width: 80px;"></span></td>
                <td><span class="sigem-skeleton sigem-skeleton-cell" style="width: 95px;"></span></td>
                <td class="fi-ta-actions-cell" style="width: 104px; text-align: center; white-space: nowrap;">
                    <div style="display: inline-flex; align-items: center; justify-content: center; gap: 4px;">
                        <span class="sigem-skeleton" style="width: 26px; height: 26px; border-radius: 6px;"></span>
                        <span class="sigem-skeleton" style="width: 26px; height: 26px; border-radius: 6px;"></span>
                        <span class="sigem-skeleton" style="width: 26px; height: 26px; border-radius: 6px;"></span>
                    </div>
                </td>
            </tr>
        @endfor
    </tbody>
@else
    <tbody wire:loading.remove wire:target="tableColumnSearches, resetTableColumnSearches, sortBy, setPage, previousPage, nextPage, perPage">
        @forelse($items as $inv)
            @php
                $deptoNombre = $inv->departamento?->nombre
                    ?? $inv->area?->departamento?->nombre
                    ?? ($inv->ubicacion_fisica ? (explode(' > ', $inv->ubicacion_fisica)[0] ?? null) : null)
                    ?? '—';

                $codigo = ! empty($inv->codigo) ? $inv->codigo : ($inv->num_serie ?: ('#' . ($inv->id_inventario ?? $inv->id)));
                $nombreEquipo = $inv->material?->nombre ?? $inv->subtipo ?? 'Equipo general';
                $categoria = $inv->material?->tipo?->nombre ?? $inv->subtipo ?? 'General';

                $areaUbicacion = $inv->area?->nombre;
                if (! $areaUbicacion && ! empty($inv->ubicacion_fisica)) {
                    $parts = explode(' > ', $inv->ubicacion_fisica);
                    $areaUbicacion = $parts[1] ?? $parts[0] ?? null;
                }
                $areaUbicacion = $areaUbicacion ?: '—';

                $numSerie = $inv->num_serie ?: '—';
                $ipAddress = $inv->ip_address ?? ($inv->especificaciones['ip_address'] ?? null) ?? '—';
                $macAddress = $inv->mac_address ?? ($inv->especificaciones['mac_address'] ?? null) ?? '—';

                $estado = $inv->estado ?? 'Sin estado';
                $pillCls = match ($estado) {
                    'Disponible' => 'ok',
                    'Asignado' => 'info',
                    'Reasignado' => 'reassign',
                    'En Mantenimiento', 'En mantenimiento' => 'warn',
                    'Solicitud de baja' => 'warn',
                    'Cambio de área' => 'info',
                    'Dado de baja', 'Baja', 'Dañado' => 'danger',
                    default => 'neutral',
                };
                $estadoBadgeCls = match ($estado) {
                    'Disponible' => 'sigem-badge-inv--disponible',
                    'Asignado' => 'sigem-badge-inv--asignado',
                    'Reasignado' => 'sigem-badge-inv--reasignado',
                    'En Mantenimiento', 'En mantenimiento' => 'sigem-badge-inv--mantenimiento',
                    'Solicitud de baja' => 'sigem-badge-inv--solicitud-baja',
                    'Cambio de área' => 'sigem-badge-inv--cambio-area',
                    'Dado de baja', 'Baja', 'Dañado' => 'sigem-badge-inv--baja',
                    default => 'sigem-badge-sol--cancelado',
                };
            @endphp
            <tr wire:key="inv-row-{{ $inv->id_inventario ?? $inv->id }}">
                {{-- 0. CHECKBOX SELECCIÓN --}}
                <td style="width: 44px; min-width: 44px; text-align: center; padding: 6px;">
                    <input
                        type="checkbox"
                        wire:model.live="selectedRows"
                        value="{{ (string) ($inv->id_inventario ?? $inv->id) }}"
                        class="sigem-checkbox"
                        title="Seleccionar equipo #{{ $inv->codigo ?: ($inv->id_inventario ?? $inv->id) }}"
                        aria-label="Seleccionar equipo {{ $inv->codigo ?: ($inv->id_inventario ?? $inv->id) }}"
                    />
                </td>

                {{-- 0b. NUMERACIÓN SECUENCIAL --}}
                @php
                    $numFilaDash = $items instanceof \Illuminate\Pagination\LengthAwarePaginator
                        ? ((int) ($items->firstItem() ?? 1) + $loop->index)
                        : $loop->iteration;
                @endphp
                <td class="sigem-col-id sigem-cell-id" style="text-align: center;">
                    <span class="sigem-td-folio">#{{ $numFilaDash }}</span>
                </td>

                {{-- 1. DEPARTAMENTO --}}
                <td class="sigem-cell-wrap-2-td" style="min-width: 185px; max-width: 240px;" title="{{ $deptoNombre }}">
                    <div class="sigem-cell-wrap-2" style="font-size: 13px; color: var(--sig-text);">{{ $deptoNombre }}</div>
                </td>

                {{-- 2. EQUIPO --}}
                <td class="sigem-cell-wrap-2-td" style="min-width: 220px; max-width: 290px;">
                    <div style="display: flex; flex-direction: column; min-width: 0;">
                        <strong class="sigem-cell-primary sigem-cell-equipo" title="{{ $nombreEquipo }}">{{ $nombreEquipo }}</strong>
                        <span class="sigem-cell-id sigem-cell-equipo-id" title="ID: {{ $codigo }}">ID: {{ $codigo }}</span>
                    </div>
                </td>

                {{-- 3. CATEGORÍA --}}
                <td style="min-width: 120px; white-space: nowrap;">
                    <span class="sigem-pill neutral sigem-badge-pill sigem-badge-pill--gray sigem-badge-pill--no-dot" style="font-weight: 500; white-space: nowrap;" title="{{ $categoria }}">{{ $categoria }}</span>
                </td>

                {{-- 4. ESTADO --}}
                <td style="min-width: 130px; white-space: nowrap;">
                    <span class="sigem-pill {{ $pillCls }} sigem-badge sigem-badge-pill {{ $estadoBadgeCls }}" style="white-space: nowrap;">
                        <span class="sigem-dot"></span>{{ $estado }}
                    </span>
                    @if(($inv->estado_registro ?? null) === 'Rechazado')
                        <div style="margin-top: 3px;">
                            <span class="sigem-badge sigem-badge-pill sigem-badge-pill--red sigem-badge--danger" style="white-space: nowrap;">Rechazado</span>
                        </div>
                    @elseif(($inv->estado_registro ?? null) === 'Pendiente' || ! ($inv->aprobado ?? true))
                        <div style="margin-top: 3px;">
                            <span class="sigem-badge sigem-badge-pill sigem-badge-pill--yellow sigem-badge--warning" style="white-space: nowrap;">Pendiente de aprobación</span>
                        </div>
                    @endif
                    @if(in_array($panel, ['servicio-social', 'servicio_social'], true))
                        @php
                            $ultimoHistSS = $inv->ultimoHistorial;
                            $fechaHistSS = $ultimoHistSS?->fecha_cambio ?? $ultimoHistSS?->created_at;
                            $esRechazoRecienteSS = $ultimoHistSS
                                && str_contains(mb_strtolower((string) ($ultimoHistSS->motivo_cambio ?? '')), 'rechazad')
                                && $fechaHistSS
                                && $fechaHistSS->gt(now()->subHours(24));
                        @endphp
                        @if($esRechazoRecienteSS)
                            <div style="margin-top: 3px;">
                                <span class="sigem-badge sigem-badge-pill sigem-badge-pill--red sigem-badge--danger" style="white-space: nowrap;" title="{{ $ultimoHistSS->motivo_cambio }}">
                                    ✗ {{ \Illuminate\Support\Str::limit($ultimoHistSS->motivo_cambio, 42) }}
                                </span>
                            </div>
                        @endif
                    @endif
                </td>

                {{-- 4a. RESPONSABLE (quién solicitó el trámite pendiente) --}}
                @php
                    $invId = $inv->id_inventario ?? $inv->id;
                    $esAltaPendiente = ($inv->estado_registro ?? null) === 'Pendiente' && ! ($inv->aprobado ?? true);
                    $responsableNombre = null;
                    $responsableRol = null;
                    if ($esAltaPendiente) {
                        $responsableNombre = $inv->usuario?->name;
                        $responsableRol = $inv->usuario?->esAdmin() ? 'Administrador' : 'Servicio Social';
                    } elseif ($estado === 'Cambio de área') {
                        $solId = is_array($inv->ubicacion_solicitada) ? ($inv->ubicacion_solicitada['solicitado_por'] ?? null) : null;
                        $solUser = $inv->ultimoHistorial?->usuario;
                        if (! $solUser && is_numeric($solId)) {
                            $solUser = \App\Models\User::find((int) $solId);
                        }
                        $responsableNombre = $solUser?->name ?? (is_string($solId) && trim($solId) !== '' ? $solId : null);
                        $responsableRol = $solUser?->esAdmin() ? 'Administrador' : 'Servicio Social';
                    } elseif ($estado === 'Solicitud de baja') {
                        $solBajaUser = $inv->usuarioBaja ?? $inv->ultimoHistorial?->usuario;
                        $responsableNombre = $solBajaUser?->name;
                        $responsableRol = $solBajaUser?->esAdmin() ? 'Administrador' : 'Servicio Social';
                    }
                @endphp
                <td class="sigem-col-responsable" title="{{ $responsableNombre ? "{$responsableNombre} ({$responsableRol})" : 'Sin trámite pendiente' }}">
                    @if($responsableNombre)
                        <span class="sigem-responsable-nombre">{{ $responsableNombre }}</span>
                        <small class="sigem-responsable-rol">({{ $responsableRol }})</small>
                    @else
                        <span style="color: var(--sig-muted);">—</span>
                    @endif
                </td>

                {{-- 4b. ESTADO RENTA --}}
                @if($mostrarColumnaRenta)
                    <td style="min-width: 125px; white-space: nowrap;">
                        @if(($inv->tipo_propiedad ?? '') === 'Rentado' && $inv->renta_estado)
                            @php
                                $rentaEst = $inv->renta_estado;
                                $rentaFinStr = $inv->renta_fecha_fin?->format('d/m/Y') ?? '—';
                                $rentaDias = $inv->renta_dias_restantes ?? 0;
                                $rentaBadgeCls = match ($rentaEst) {
                                    'Vencida' => 'sigem-badge-renta--vencida',
                                    'Por vencer' => 'sigem-badge-renta--por-vencer',
                                    default => 'sigem-badge-renta--en-renta',
                                };
                                $rentaEmoji = match ($rentaEst) {
                                    'Vencida' => '🔴',
                                    'Por vencer' => '🟡',
                                    default => '🟢',
                                };
                                $rentaTooltip = "Vence el {$rentaFinStr} ({$rentaDias} días)";
                            @endphp
                            <span class="sigem-badge sigem-badge-pill sigem-badge-pill--no-dot {{ $rentaBadgeCls }}" style="white-space: nowrap;" title="{{ $rentaTooltip }}">
                                {{ $rentaEmoji }} {{ $rentaEst }}
                            </span>
                        @elseif(($inv->tipo_propiedad ?? '') === 'Propio')
                            <span class="sigem-badge sigem-badge-pill sigem-badge-pill--green sigem-badge-renta--propio" style="white-space: nowrap;">Propio</span>
                        @else
                            <span style="color: var(--sig-muted);">—</span>
                        @endif
                    </td>
                @endif

                {{-- 5. ÁREA --}}
                <td class="sigem-cell-wrap-2-td" style="min-width: 175px; max-width: 240px;" title="{{ $areaUbicacion }}">
                    <div class="sigem-cell-wrap-2" style="font-size: 13px; color: var(--sig-muted);">{{ $areaUbicacion }}</div>
                </td>

                {{-- 6. NO. DE SERIE --}}
                <td style="min-width: 165px; white-space: nowrap;" title="{{ $numSerie }}">
                    <span style="font-size: 12.5px; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; color: var(--sig-text);">{{ $numSerie }}</span>
                </td>

                {{-- 8. IP --}}
                <td class="sigem-cell-date" style="min-width: 115px; white-space: nowrap;" title="{{ $ipAddress }}">
                    <span style="font-size: 12.5px; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; color: var(--sig-muted);">{{ $ipAddress }}</span>
                </td>

                {{-- 9. MAC --}}
                <td class="sigem-cell-date" style="min-width: 140px; white-space: nowrap;" title="{{ $macAddress }}">
                    <span style="font-size: 12.5px; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; color: var(--sig-muted);">{{ $macAddress }}</span>
                </td>

                {{-- 10. ACCIONES --}}
                <td class="fi-ta-actions-cell sigem-cell-actions" style="min-width: 136px; text-align: center; white-space: nowrap;">
                    <div class="fi-ta-actions sigem-actions-modern">
                        @if($panel === 'admin')
                            @if($esAltaPendiente)
                                <button type="button"
                                        wire:click="aprobarAltaFila({{ $invId }})"
                                        class="fi-icon-btn sigem-dash-btn sigem-icon-btn sigem-icon-btn--success btn-icon"
                                        title="Aprobar alta"
                                        aria-label="Aprobar alta">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" style="width:16px;height:16px;">
                                        <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
                                    </svg>
                                </button>
                                <button type="button"
                                        wire:click="rechazarAltaFila({{ $invId }})"
                                        class="fi-icon-btn sigem-dash-btn sigem-icon-btn sigem-icon-btn--danger fi-icon-btn-danger btn-icon btn-icon--danger"
                                        title="Rechazar alta"
                                        aria-label="Rechazar alta">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" style="width:16px;height:16px;">
                                        <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                                    </svg>
                                </button>
                            @elseif($estado === 'Cambio de área')
                                <button type="button"
                                        wire:click="aprobarCambioFila({{ $invId }})"
                                        class="fi-icon-btn sigem-dash-btn sigem-icon-btn sigem-icon-btn--success btn-icon"
                                        title="Aprobar cambio de área"
                                        aria-label="Aprobar cambio de área">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" style="width:16px;height:16px;">
                                        <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
                                    </svg>
                                </button>
                                <button type="button"
                                        wire:click="rechazarCambioFila({{ $invId }})"
                                        class="fi-icon-btn sigem-dash-btn sigem-icon-btn sigem-icon-btn--danger fi-icon-btn-danger btn-icon btn-icon--danger"
                                        title="Rechazar cambio de área"
                                        aria-label="Rechazar cambio de área">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" style="width:16px;height:16px;">
                                        <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                                    </svg>
                                </button>
                            @elseif($estado === 'Solicitud de baja')
                                <button type="button"
                                        wire:click="aprobarBajaFila({{ $invId }})"
                                        class="fi-icon-btn sigem-dash-btn sigem-icon-btn sigem-icon-btn--success btn-icon"
                                        title="Aprobar baja"
                                        aria-label="Aprobar baja">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" style="width:16px;height:16px;">
                                        <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
                                    </svg>
                                </button>
                                <button type="button"
                                        wire:click="rechazarBajaFila({{ $invId }})"
                                        class="fi-icon-btn sigem-dash-btn sigem-icon-btn sigem-icon-btn--danger fi-icon-btn-danger btn-icon btn-icon--danger"
                                        title="Rechazar baja"
                                        aria-label="Rechazar baja">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" style="width:16px;height:16px;">
                                        <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                                    </svg>
                                </button>
                            @endif
                        @endif
                        <button type="button"
                                wire:click="verEquipo({{ $invId }})"
                                class="fi-icon-btn sigem-dash-btn sigem-icon-btn sigem-icon-btn--view btn-icon"
                                title="Ver detalle"
                                aria-label="Ver detalle">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" style="width:16px;height:16px;">
                                <path d="M10 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z" />
                                <path fill-rule="evenodd" d="M.664 10.59a1.651 1.651 0 0 1 0-1.186A10.004 10.004 0 0 1 10 3c4.257 0 7.893 2.66 9.336 6.41.147.381.146.804 0 1.186A10.004 10.004 0 0 1 10 17c-4.257 0-7.893-2.66-9.336-6.41ZM14 10a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z" clip-rule="evenodd" />
                            </svg>
                        </button>
                        @if($panel === 'admin')
                            <button type="button"
                                    wire:click="editarEquipo({{ $invId }})"
                                    class="fi-icon-btn sigem-dash-btn sigem-icon-btn sigem-icon-btn--edit btn-icon"
                                    title="Modificar"
                                    aria-label="Modificar">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" style="width:16px;height:16px;">
                                    <path d="m5.433 13.917 1.262-3.155A4 4 0 0 1 7.58 9.42l6.92-6.918a2.121 2.121 0 0 1 3 3l-6.92 6.918c-.383.383-.84.685-1.343.886l-3.154 1.262a.5.5 0 0 1-.65-.65Z" />
                                    <path d="M3.5 5.75c0-.69.56-1.25 1.25-1.25H10A.75.75 0 0 0 10 3H4.75A2.75 2.75 0 0 0 2 5.75v9.5A2.75 2.75 0 0 0 4.75 18h9.5A2.75 2.75 0 0 0 17 15.25V10a.75.75 0 0 0-1.5 0v5.25c0 .69-.56 1.25-1.25 1.25h-9.5c-.69 0-1.25-.56-1.25-1.25v-9.5Z" />
                                </svg>
                            </button>
                            @if(! $esAltaPendiente)
                                <button type="button"
                                        wire:click="eliminarEquipo({{ $invId }})"
                                        class="fi-icon-btn sigem-dash-btn sigem-icon-btn sigem-icon-btn--danger fi-icon-btn-danger btn-icon btn-icon--danger"
                                        title="Eliminar"
                                        aria-label="Eliminar">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" style="width:16px;height:16px;">
                                        <path fill-rule="evenodd" d="M8.75 1A2.75 2.75 0 0 0 6 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 1 0 .23 1.482l.149-.022.841 10.518A2.75 2.75 0 0 0 7.596 19h4.807a2.75 2.75 0 0 0 2.742-2.53l.841-10.52.149.023a.75.75 0 0 0 .23-1.482A41.03 41.03 0 0 0 14 4.193V3.75A2.75 2.75 0 0 0 11.25 1h-2.5ZM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4ZM8.58 7.72a.75.75 0 0 0-1.5.06l.3 7.5a.75.75 0 1 0 1.5-.06l-.3-7.5Zm4.34.06a.75.75 0 1 0-1.5-.06l-.3 7.5a.75.75 0 1 0 1.5.06l.3-7.5Z" clip-rule="evenodd" />
                                    </svg>
                                </button>
                            @endif
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ $mostrarColumnaRenta ? 13 : 12 }}" style="padding: 0;">
                    <div class="sigem-empty-state" role="status" aria-live="polite">
                        @if($tieneFiltrosActivos)
                            <div class="sigem-empty-state-icon" aria-hidden="true">🔍</div>
                            <div class="sigem-empty-state-title">Sin coincidencias para los filtros actuales</div>
                            <div class="sigem-empty-state-desc">Intenta cambiar los criterios de búsqueda o restablecer los filtros activos.</div>
                            <div style="margin-top: 12px;">
                                <button type="button"
                                        wire:click="resetTableColumnSearches"
                                        class="sigem-btn sigem-btn--danger-ghost sigem-btn--sm">
                                    Quitar filtros
                                </button>
                            </div>
                        @else
                            <div class="sigem-empty-state-icon" aria-hidden="true">📊</div>
                            <div class="sigem-empty-state-title">No hay datos para mostrar</div>
                            <div class="sigem-empty-state-desc">Los datos aparecerán cuando registres equipos</div>
                        @endif
                    </div>
                </td>
            </tr>
        @endforelse
    </tbody>

    {{-- SKELETON EN CARGA LIVEWIRE --}}
    <tbody wire:loading wire:target="tableColumnSearches, resetTableColumnSearches, sortBy, setPage, previousPage, nextPage, perPage" style="display: none;">
        @for($i = 0; $i < 5; $i++)
            <tr class="sigem-skeleton-tr">
                <td style="width: 44px; text-align: center;"><span class="sigem-skeleton" style="width: 16px; height: 16px; border-radius: 4px; display: inline-block;"></span></td>
                <td class="sigem-col-id" style="text-align: center;"><span class="sigem-skeleton sigem-skeleton-cell" style="width: 24px;"></span></td>
                <td><span class="sigem-skeleton sigem-skeleton-cell" style="width: 120px;"></span></td>
                <td>
                    <div style="display: flex; flex-direction: column; gap: 4px;">
                        <span class="sigem-skeleton sigem-skeleton-cell" style="width: 140px; height: 16px;"></span>
                        <span class="sigem-skeleton sigem-skeleton-cell" style="width: 90px; height: 12px;"></span>
                    </div>
                </td>
                <td><span class="sigem-skeleton sigem-skeleton-cell" style="width: 75px; height: 22px; border-radius: 9999px;"></span></td>
                <td><span class="sigem-skeleton sigem-skeleton-cell" style="width: 95px; height: 22px; border-radius: 9999px;"></span></td>
                <td><span class="sigem-skeleton sigem-skeleton-cell" style="width: 100px;"></span></td>
                <td><span class="sigem-skeleton sigem-skeleton-cell" style="width: 105px;"></span></td>
                <td><span class="sigem-skeleton sigem-skeleton-cell" style="width: 90px;"></span></td>
                <td><span class="sigem-skeleton sigem-skeleton-cell" style="width: 80px;"></span></td>
                <td><span class="sigem-skeleton sigem-skeleton-cell" style="width: 95px;"></span></td>
                <td class="fi-ta-actions-cell" style="width: 104px; text-align: center; white-space: nowrap;">
                    <div style="display: inline-flex; align-items: center; justify-content: center; gap: 4px;">
                        <span class="sigem-skeleton" style="width: 26px; height: 26px; border-radius: 6px;"></span>
                        <span class="sigem-skeleton" style="width: 26px; height: 26px; border-radius: 6px;"></span>
                        <span class="sigem-skeleton" style="width: 26px; height: 26px; border-radius: 6px;"></span>
                    </div>
                </td>
            </tr>
        @endfor
    </tbody>
@endif
