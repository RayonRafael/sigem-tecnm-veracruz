@props([
    'panel' => 'admin',
    'isSkeletonPreview' => false,
    'totalActivos' => 0,
    'creadosEsteMes' => 0,
    'inventarioDisponibles' => 0,
    'porcentajeDisponibles' => 0,
    'inventarioEnMantenimiento' => 0,
    'mantenimientosPendientes' => 0,
    'requierenAtencion' => 0,
    'inventarioSolicitudesBaja' => 0,
    'inventarioSolicitudesCambioArea' => 0,
    'inventarioDanados' => 0,
    'inventarioPendientesAprobacion' => 0,
    'misSolicitudes' => 0,
    'solicitudesAutorizadas' => 0,
    'misMantenimientos' => 0,
    'mantenimientoEnRevision' => 0,
])

@if($isSkeletonPreview)
    {{-- SKELETON PREVIEW: KPIS (4 MÉTRICAS) --}}
    <div class="sigem-stats-grid sigem-skeleton-grid">
        @for($i = 0; $i < 4; $i++)
            <div class="sigem-skeleton-card sigem-skeleton-stat">
                <span class="sigem-skeleton" style="width: 36px; height: 36px; border-radius: 10px; margin-bottom: 10px;"></span>
                <span class="sigem-skeleton sigem-skeleton-cell" style="width: 45%; height: 26px; margin-bottom: 6px;"></span>
                <span class="sigem-skeleton sigem-skeleton-cell" style="width: 65%; height: 14px; margin-bottom: 6px;"></span>
                <span class="sigem-skeleton sigem-skeleton-cell" style="width: 50%; height: 12px;"></span>
            </div>
        @endfor
    </div>
@else
    <div class="sigem-stats-grid">
        @if($panel === 'admin')
            <!-- 1. Equipos registrados -->
            <div class="sigem-stat sigem-kpi--clickable"
                 role="button"
                 tabindex="0"
                 wire:click="filtrarKPI('todos')"
                 @keydown.enter.prevent="$wire.filtrarKPI('todos')"
                 @keydown.space.prevent="$wire.filtrarKPI('todos')"
                 title="Ver todos los equipos">
                <div class="sigem-stat-ico sigem-i-primary">📦</div>
                <div class="sigem-stat-val">{{ $totalActivos ?? 0 }}</div>
                <div class="sigem-stat-label">Equipos registrados</div>
                <div class="sigem-stat-hint sigem-h-ok">↗ {{ $creadosEsteMes ?? 0 }} nuevos este mes</div>
            </div>

            <!-- 2. Disponibles -->
            <div class="sigem-stat sigem-kpi--clickable"
                 role="button"
                 tabindex="0"
                 wire:click="filtrarKPI('Disponible')"
                 @keydown.enter.prevent="$wire.filtrarKPI('Disponible')"
                 @keydown.space.prevent="$wire.filtrarKPI('Disponible')"
                 title="Ver equipos disponibles">
                <div class="sigem-stat-ico sigem-i-success">✓</div>
                <div class="sigem-stat-val">{{ $inventarioDisponibles ?? 0 }}</div>
                <div class="sigem-stat-label">Disponibles</div>
                <div class="sigem-stat-hint sigem-h-info">{{ $porcentajeDisponibles }}% del parque</div>
            </div>

            <!-- 3. En mantenimiento -->
            <div class="sigem-stat sigem-kpi--clickable"
                 role="button"
                 tabindex="0"
                 wire:click="filtrarKPI('En Mantenimiento')"
                 @keydown.enter.prevent="$wire.filtrarKPI('En Mantenimiento')"
                 @keydown.space.prevent="$wire.filtrarKPI('En Mantenimiento')"
                 title="Ver equipos en mantenimiento">
                <div class="sigem-stat-ico sigem-i-warning">🔧</div>
                <div class="sigem-stat-val">{{ $inventarioEnMantenimiento ?? 0 }}</div>
                <div class="sigem-stat-label">En mantenimiento</div>
                <div class="sigem-stat-hint sigem-h-warn">{{ $mantenimientosPendientes ?? 0 }} pendientes</div>
            </div>

            <!-- 4. Requieren atención (clickeable, con desglose accionable por tipo) -->
            @php
                $cntBajas = (int) ($inventarioSolicitudesBaja ?? 0);
                $cntCambios = (int) ($inventarioSolicitudesCambioArea ?? 0);
                $cntDanados = (int) ($inventarioDanados ?? 0);
                $cntAltasSS = (int) ($inventarioPendientesAprobacion ?? 0);
                $tieneDesglose = ($cntBajas + $cntCambios + $cntDanados + $cntAltasSS) > 0;
            @endphp
            <div class="sigem-stat sigem-kpi--clickable"
                 role="button"
                 tabindex="0"
                 wire:click="filtrarRequierenAtencionDirecto()"
                 @keydown.enter.prevent="$wire.filtrarRequierenAtencionDirecto()"
                 @keydown.space.prevent="$wire.filtrarRequierenAtencionDirecto()"
                 title="Ver equipos que requieren atención">
                <div class="sigem-stat-ico sigem-i-danger">⚠️</div>
                <div class="sigem-stat-val">{{ $requierenAtencion }}</div>
                <div class="sigem-stat-label">Requieren atención</div>
                @if($tieneDesglose)
                    <div class="sigem-kpi-desglose">
                        @if($cntBajas > 0)
                            <button type="button"
                                    wire:click.stop="filtrarKPI('Solicitud de baja')"
                                    class="sigem-kpi-pill sigem-kpi-pill--warn"
                                    title="Filtrar solicitudes de baja pendientes">
                                {{ $cntBajas }} {{ $cntBajas === 1 ? 'baja por aprobar' : 'bajas por aprobar' }}
                            </button>
                        @endif
                        @if($cntCambios > 0)
                            <button type="button"
                                    wire:click.stop="filtrarKPI('Cambio de área')"
                                    class="sigem-kpi-pill sigem-kpi-pill--warn"
                                    title="Filtrar cambios de área pendientes">
                                {{ $cntCambios }} {{ $cntCambios === 1 ? 'cambio por autorizar' : 'cambios por autorizar' }}
                            </button>
                        @endif
                        @if($cntDanados > 0)
                            <button type="button"
                                    wire:click.stop="filtrarKPI('Dañado')"
                                    class="sigem-kpi-pill sigem-kpi-pill--danger"
                                    title="Filtrar equipos dañados">
                                {{ $cntDanados }} {{ $cntDanados === 1 ? 'dañado' : 'dañados' }}
                            </button>
                        @endif
                        @if($cntAltasSS > 0)
                            <button type="button"
                                    wire:click.stop="filtrarKPI('__pendientes_aprobacion__')"
                                    class="sigem-kpi-pill sigem-kpi-pill--info"
                                    title="Filtrar altas de Servicio Social sin aprobar">
                                {{ $cntAltasSS }} {{ $cntAltasSS === 1 ? 'alta por aprobar' : 'altas por aprobar' }}
                            </button>
                        @endif
                    </div>
                @else
                    <div class="sigem-stat-hint sigem-h-ok">✓ Todo al día — sin pendientes</div>
                @endif
            </div>
        @else
            {{-- 1. Equipos registrados --}}
            <div class="sigem-stat">
                <div class="sigem-stat-ico sigem-i-primary">📦</div>
                <div class="sigem-stat-val">{{ $totalActivos ?? 0 }}</div>
                <div class="sigem-stat-label">Equipos registrados</div>
                <div class="sigem-stat-hint sigem-h-info">✏️ Alta, cambios y bajas</div>
            </div>

            {{-- 2. Mis solicitudes --}}
            <div class="sigem-stat">
                <div class="sigem-stat-ico sigem-i-primary">📋</div>
                <div class="sigem-stat-val">{{ $misSolicitudes ?? 0 }}</div>
                <div class="sigem-stat-label">Mis solicitudes</div>
                <div class="sigem-stat-hint sigem-h-ok">✓ {{ $solicitudesAutorizadas ?? 0 }} autorizadas</div>
            </div>

            {{-- 3. Mis mantenimientos --}}
            <div class="sigem-stat">
                <div class="sigem-stat-ico sigem-i-warning">🔧</div>
                <div class="sigem-stat-val">{{ $misMantenimientos ?? 0 }}</div>
                <div class="sigem-stat-label">Mis mantenimientos</div>
                <div class="sigem-stat-hint sigem-h-warn">{{ $mantenimientoEnRevision ?? 0 }} en revisión</div>
            </div>

            {{-- 4. Equipos disponibles --}}
            <div class="sigem-stat">
                <div class="sigem-stat-ico sigem-i-success">✓</div>
                <div class="sigem-stat-val">{{ $inventarioDisponibles ?? 0 }}</div>
                <div class="sigem-stat-label">Equipos disponibles</div>
                <div class="sigem-stat-hint sigem-h-info">Número total</div>
            </div>
        @endif
    </div>
@endif
