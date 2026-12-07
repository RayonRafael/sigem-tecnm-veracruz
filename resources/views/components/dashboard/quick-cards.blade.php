@props([
    'panel' => 'admin',
    'isSkeletonPreview' => false,
    'mantenimientosPendientes' => 0,
    'mantenimientosEnProceso' => 0,
    'solicitudesPendientes' => 0,
    'solicitudesAutorizadasHoy' => 0,
    'bitacoraUltimoEvento' => null,
    'bitacoraEventosMes' => 0,
    'misSolicitudesPendientes' => 0,
    'resumenRentas' => ['total' => 0, 'vigentes' => 0, 'por_vencer' => 0, 'vencidas' => 0],
])

@if($isSkeletonPreview)
    {{-- SKELETON PREVIEW: ACCIONES RÁPIDAS (4 CARDS) --}}
    <div class="sigem-quick-grid sigem-skeleton-grid">
        @for($i = 0; $i < 4; $i++)
            <div class="sigem-skeleton-card sigem-skeleton-quick">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 10px;">
                    <span class="sigem-skeleton" style="width: 36px; height: 36px; border-radius: 10px;"></span>
                    <span class="sigem-skeleton" style="width: 14px; height: 14px; border-radius: 4px;"></span>
                </div>
                <span class="sigem-skeleton sigem-skeleton-cell" style="width: 65%; height: 16px; margin-bottom: 6px;"></span>
                <span class="sigem-skeleton sigem-skeleton-cell" style="width: 85%; height: 12px;"></span>
            </div>
        @endfor
    </div>
@else
    <div class="sigem-quick-grid">
        @if($panel === 'admin')
            <!-- 1. Autorizar mantenimiento -->
            <a class="sigem-quick" href="{{ url('/admin/mantenimientos') }}">
                <div class="arrow">→</div>
                <div class="sigem-quick-head">
                    <div class="sigem-quick-ico sigem-i-warning">🔧</div>
                    <div class="sigem-quick-title">Autorizar mantenimiento</div>
                </div>
                <div class="sigem-quick-body sigem-quick-meta">
                    <span>{{ $mantenimientosPendientes }} {{ $mantenimientosPendientes === 1 ? 'pendiente' : 'pendientes' }} de autorizar</span>
                    <span>·</span>
                    <span>{{ $mantenimientosEnProceso }} en proceso</span>
                </div>
            </a>

            <!-- 2. Revisar solicitudes -->
            <a class="sigem-quick" href="{{ url('/admin/solicituds') }}">
                <div class="arrow">→</div>
                <div class="sigem-quick-head">
                    <div class="sigem-quick-ico sigem-i-primary">📋</div>
                    <div class="sigem-quick-title">Revisar solicitudes</div>
                </div>
                <div class="sigem-quick-body sigem-quick-meta">
                    <span>{{ $solicitudesPendientes }} {{ $solicitudesPendientes === 1 ? 'pendiente' : 'pendientes' }}</span>
                    <span>·</span>
                    <span>{{ $solicitudesAutorizadasHoy }} {{ $solicitudesAutorizadasHoy === 1 ? 'autorizada' : 'autorizadas' }} hoy</span>
                </div>
            </a>

            {{-- 3. Equipos en renta --}}
            @php
                $rentVigentes = (int) ($resumenRentas['vigentes'] ?? 0);
                $rentPorVencer = (int) ($resumenRentas['por_vencer'] ?? 0);
                $rentVencidas = (int) ($resumenRentas['vencidas'] ?? 0);
            @endphp
            <a class="sigem-quick" href="{{ url('/admin/reportes?pestana=rentas&reporte=rent_seguimiento') }}" title="Ver seguimiento de equipos en renta">
                <div class="arrow">→</div>
                <div class="sigem-quick-head">
                    <div class="sigem-quick-ico sigem-i-info">🏢</div>
                    <div class="sigem-quick-title">Equipos en renta</div>
                </div>
                <div class="sigem-quick-body" style="display: flex; flex-wrap: wrap; gap: 4px; align-items: center; font-size: 11.5px; color: #6b7280;">
                    <span title="Vigentes (> 6 meses)">🟢 {{ $rentVigentes }} vigente{{ $rentVigentes === 1 ? '' : 's' }}</span>
                    <span>·</span>
                    <span title="Por vencer (0-6 meses)">🟡 {{ $rentPorVencer }} por vencer</span>
                    <span>·</span>
                    <span title="Vencidas">🔴 {{ $rentVencidas }} vencida{{ $rentVencidas === 1 ? '' : 's' }}</span>
                    <span style="font-weight: 600; color: #1b65d4; margin-left: auto;">→ Ver detalle</span>
                </div>
            </a>

            <!-- 4. Ver bitácora -->
            <a class="sigem-quick" href="{{ url('/admin/configuracion?tab=bitacora') }}">
                <div class="arrow">→</div>
                <div class="sigem-quick-head">
                    <div class="sigem-quick-ico sigem-i-info">🕘</div>
                    <div class="sigem-quick-title">Ver bitácora</div>
                </div>
                <div class="sigem-quick-body sigem-quick-meta">
                    <span>Último: {{ $bitacoraUltimoEvento ?: 'sin eventos' }}</span>
                    <span>·</span>
                    <span>{{ $bitacoraEventosMes }} {{ $bitacoraEventosMes === 1 ? 'evento' : 'eventos' }} este mes</span>
                </div>
            </a>
        @else
            {{-- 1. Crear solicitud --}}
            <a class="sigem-quick" href="{{ url('/servicio-social/solicituds?abrir=create') }}">
                <div class="arrow">→</div>
                <div class="sigem-quick-head">
                    <div class="sigem-quick-ico sigem-i-primary">📋</div>
                    <div class="sigem-quick-title">Crear solicitud</div>
                </div>
            </a>

            {{-- 2. Reportar mantenimiento --}}
            <a class="sigem-quick" href="{{ url('/servicio-social/mantenimientos?abrir=create') }}">
                <div class="arrow">→</div>
                <div class="sigem-quick-head">
                    <div class="sigem-quick-ico sigem-i-warning">🔧</div>
                    <div class="sigem-quick-title">Reportar mantenimiento</div>
                </div>
            </a>

            {{-- 3. Registrar equipo --}}
            <button type="button" class="sigem-quick" wire:click="mountAction('registrarEquipo')" style="width: 100%; text-align: left; font: inherit;">
                <div class="arrow">→</div>
                <div class="sigem-quick-head">
                    <div class="sigem-quick-ico sigem-i-success">＋</div>
                    <div class="sigem-quick-title">Registrar equipo</div>
                </div>
            </button>

            {{-- 4. Seguir mis trámites --}}
            <a class="sigem-quick" href="{{ url('/servicio-social/solicituds') }}">
                <div class="arrow">→</div>
                <div class="sigem-quick-head">
                    <div class="sigem-quick-ico sigem-i-info">🕘</div>
                    <div class="sigem-quick-title">Seguir mis trámites</div>
                </div>
            </a>
        @endif
    </div>
@endif
