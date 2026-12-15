@props([
    'livewire',
    'pestanaFormatoActiva' => 'entrega',
])

@php
    $conteos = $livewire->conteosFormatos;
    $coloresFormatos = $livewire->getColoresSeccion('formatos');
    $deptosFormatos = $livewire->departamentosParaFiltros;
@endphp

<section class="sigem-fmt-section" aria-labelledby="sigem-fmt-heading" style="margin-bottom: 32px;">
    {{-- Mismo patrón Nivel 2 en 1 línea SIN scroll: Breadcrumb con pill integrado + pastel rosa + sub-pestañas ultra compactas --}}
    <div class="sigem-level2-bar sigem-level2-bar--single-row sigem-section-formatos"
         style="--sigem-section-bg: {{ $coloresFormatos['bg'] }}; --sigem-section-color: {{ $coloresFormatos['color'] }}; --sigem-section-text: {{ $coloresFormatos['text'] }};">
        <div class="sigem-level2-breadcrumb"
             aria-label="Sección activa: Formatos PDF"
             title="Formatos oficiales del TecNM Veracruz">
            <span>📄</span>
            <span>Formatos PDF</span>
            <span class="sigem-level2-breadcrumb-pill">(Oficiales TecNM)</span>
        </div>
        <span id="sigem-fmt-heading" class="sr-only">📄 Formatos Institucionales (PDF)</span>

        <div class="sigem-subtabs-bar sigem-level2-tabs sigem-level2-tabs--compact" role="tablist" aria-label="Formatos Institucionales PDF">
            <button type="button"
                    role="tab"
                    aria-selected="{{ $pestanaFormatoActiva === 'entrega' ? 'true' : 'false' }}"
                    wire:click="cambiarPestanaFormato('entrega')"
                    title="Entrega de Equipo"
                    class="sigem-subtab-btn sigem-level2-btn {{ $pestanaFormatoActiva === 'entrega' ? 'is-active' : '' }}">
                <span class="sigem-level2-btn-label">📋 Entrega de Equipo</span>
                <span class="sigem-subtab-count">({{ $conteos['entrega'] }})</span>
            </button>

            <button type="button"
                    role="tab"
                    aria-selected="{{ $pestanaFormatoActiva === 'orden_trabajo' ? 'true' : 'false' }}"
                    wire:click="cambiarPestanaFormato('orden_trabajo')"
                    title="Orden de Trabajo"
                    class="sigem-subtab-btn sigem-level2-btn {{ $pestanaFormatoActiva === 'orden_trabajo' ? 'is-active' : '' }}">
                <span class="sigem-level2-btn-label">🔧 Orden de Trabajo</span>
                <span class="sigem-subtab-count">({{ $conteos['orden_trabajo'] }})</span>
            </button>

            <button type="button"
                    role="tab"
                    aria-selected="{{ $pestanaFormatoActiva === 'lista_verificacion' ? 'true' : 'false' }}"
                    wire:click="cambiarPestanaFormato('lista_verificacion')"
                    title="Lista de Verificación"
                    class="sigem-subtab-btn sigem-level2-btn {{ $pestanaFormatoActiva === 'lista_verificacion' ? 'is-active' : '' }}">
                <span class="sigem-level2-btn-label">✅ Lista de Verificación</span>
                <span class="sigem-subtab-count">({{ $conteos['lista_verificacion'] }})</span>
            </button>

            <button type="button"
                    role="tab"
                    aria-selected="{{ $pestanaFormatoActiva === 'baja' ? 'true' : 'false' }}"
                    wire:click="cambiarPestanaFormato('baja')"
                    title="Trámite de Baja"
                    class="sigem-subtab-btn sigem-level2-btn {{ $pestanaFormatoActiva === 'baja' ? 'is-active' : '' }}">
                <span class="sigem-level2-btn-label">⚠️ Trámite de Baja</span>
                <span class="sr-only">⚠️ Baja</span>
                <span class="sigem-subtab-count">({{ $conteos['baja'] }})</span>
            </button>

            <button type="button"
                    role="tab"
                    aria-selected="{{ $pestanaFormatoActiva === 'cambio_area' ? 'true' : 'false' }}"
                    wire:click="cambiarPestanaFormato('cambio_area')"
                    title="Cambio de Área"
                    class="sigem-subtab-btn sigem-level2-btn {{ $pestanaFormatoActiva === 'cambio_area' ? 'is-active' : '' }}">
                <span class="sigem-level2-btn-label">🔄 Cambio de Área</span>
                <span class="sigem-subtab-count">({{ $conteos['cambio_area'] }})</span>
            </button>

            <button type="button"
                    role="tab"
                    aria-selected="{{ $pestanaFormatoActiva === 'filtrar' ? 'true' : 'false' }}"
                    wire:click="cambiarPestanaFormato('filtrar')"
                    title="Filtrar formatos existentes"
                    class="sigem-subtab-btn sigem-level2-btn {{ $pestanaFormatoActiva === 'filtrar' ? 'is-active' : '' }}">
                <span class="sigem-level2-btn-label">🔍 Filtrar</span>
                <span class="sr-only">🔍 Filtrar existentes</span>
            </button>
        </div>
    </div>

    {{-- Barra superior limpia para Formatos PDF: búsqueda + fechas + quitar filtros (filtros categóricos en encabezados) --}}
    @if ($pestanaFormatoActiva !== 'filtrar')
        @php
            $tieneFiltrosFmt = $livewire->tieneFiltrosFormatosActivos();
            $conteoFmtCol = collect([
                $livewire->formatoDepartamentoId ?? '',
                $livewire->formatoEstado ?? '',
                $livewire->formatoTipoServicio ?? '',
            ])->filter(fn ($v) => filled($v))->count();
        @endphp
        <div class="sigem-filters-shell" x-data="{ mobileColsOpen: false }">
            <div class="sigem-filter-toolbar">
                <div class="sigem-filter-group sigem-filter-search-group">
                    <input id="sigem-fmt-search"
                           type="text"
                           wire:model.live.debounce.300ms="formatoSearch"
                           placeholder="🔍 Buscar folio, código, equipo, receptor o técnico..."
                           aria-label="Buscar en formatos PDF"
                           class="sigem-filter-input sigem-filter-search-input">
                </div>

                <div class="sigem-filter-group sigem-filter-fecha">
                    <label for="sigem-fmt-desde" class="sigem-filter-label">📅 Desde:</label>
                    <input id="sigem-fmt-desde" type="date" wire:model.live="formatoFechaDesde" aria-label="Formatos desde fecha" class="sigem-filter-input">
                </div>

                <div class="sigem-filter-group sigem-filter-fecha">
                    <label for="sigem-fmt-hasta" class="sigem-filter-label">📅 Hasta:</label>
                    <input id="sigem-fmt-hasta" type="date" wire:model.live="formatoFechaHasta" aria-label="Formatos hasta fecha" class="sigem-filter-input">
                </div>

                @if ($tieneFiltrosFmt)
                    <button type="button"
                            wire:click="limpiarFiltrosFormatos"
                            class="sigem-btn sigem-btn--danger-ghost sigem-btn--sm">
                        Quitar filtros
                    </button>
                @endif
            </div>

            <div class="sigem-mobile-col-filters">
                <button type="button"
                        class="sigem-filters-mobile-toggle"
                        @click="mobileColsOpen = !mobileColsOpen"
                        :aria-expanded="mobileColsOpen ? 'true' : 'false'">
                    <span>🎛 Filtros por columna</span>
                    @if ($conteoFmtCol > 0)
                        <span class="sigem-filters-active-count">{{ $conteoFmtCol }}</span>
                    @endif
                    <span class="sigem-filters-chevron" x-text="mobileColsOpen ? '▲' : '▼'">▼</span>
                </button>
                <div class="sigem-mobile-col-drawer" :class="{ 'is-open': mobileColsOpen }">
                    @if ($pestanaFormatoActiva === 'orden_trabajo')
                        <select wire:model.live="formatoTipoServicio" aria-label="Tipo de servicio (móvil)" class="sigem-filter-input {{ filled($livewire->formatoTipoServicio) ? 'is-active' : '' }}">
                            <option value="">Todos los tipos de servicio</option>
                            @foreach (\App\Enums\TipoMantenimiento::options() as $tmVal => $tmLbl)
                                <option value="{{ $tmVal }}">{{ $tmLbl }}</option>
                            @endforeach
                        </select>
                    @elseif ($pestanaFormatoActiva === 'lista_verificacion')
                        <select wire:model.live="formatoEstado" aria-label="Estado (móvil)" class="sigem-filter-input {{ filled($livewire->formatoEstado) ? 'is-active' : '' }}">
                            <option value="">Todos los estados</option>
                            @foreach (\App\Enums\EstadoMantenimiento::options() as $ev => $el)
                                <option value="{{ $ev }}">{{ $el }}</option>
                            @endforeach
                        </select>
                    @else
                        <select wire:model.live="formatoDepartamentoId" aria-label="Departamento (móvil)" class="sigem-filter-input {{ filled($livewire->formatoDepartamentoId) ? 'is-active' : '' }}">
                            <option value="">Todos los departamentos</option>
                            @foreach ($deptosFormatos as $idDepto => $nombreDepto)
                                <option value="{{ $idDepto }}">{{ $nombreDepto }}</option>
                            @endforeach
                        </select>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- Tablas Desglosadas (carga perezosa: SOLO consulta la sub-pestaña activa) --}}
    <div class="sigem-fmt-tab-content">
        {{-- TABLA 1: ENTREGA DE EQUIPO --}}
        @if ($pestanaFormatoActiva === 'entrega')
            @php $solicitudesEntrega = $livewire->getSolicitudesParaFormato(); @endphp
            <div class="sigem-rep-table-wrap" wire:key="sigem-fmt-tab-entrega">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                    <div>
                        <h3 style="font-size: 16px; font-weight: 700; color: #1e293b; margin: 0;">📋 Entrega de Equipo</h3>
                        <p style="font-size: 12.5px; color: #64748b; margin: 2px 0 0 0;">Actas oficiales de entrega de equipo con receptor y unidad orgánica ({{ $solicitudesEntrega->count() }} registros)</p>
                    </div>
                    @if ($solicitudesEntrega->isNotEmpty())
                        <button type="button"
                                wire:click="descargarFormatoInstitucional('entrega')"
                                class="sigem-btn-export-excel"
                                title="Descargar la solicitud más reciente">
                            ↓ Descargar más reciente
                        </button>
                    @endif
                </div>
                <table class="sigem-fmt-table sigem-table">
                    <thead>
                        <tr>
                            <th class="sigem-col-id">#</th>
                            <th><span class="sigem-th-label">Folio</span></th>
                            <th><span class="sigem-th-label">Equipo</span></th>
                            <th><span class="sigem-th-label">Receptor</span></th>
                            <th class="sigem-th-filterable">
                                <span class="sigem-th-label">Departamento</span>
                                <select class="sigem-col-filter {{ filled($livewire->formatoDepartamentoId) ? 'is-active' : '' }}"
                                        wire:model.live="formatoDepartamentoId"
                                        aria-label="Filtrar entregas por departamento">
                                    <option value="">Todos</option>
                                    @foreach ($deptosFormatos as $idDepto => $nombreDepto)
                                        <option value="{{ $idDepto }}">{{ $nombreDepto }}</option>
                                    @endforeach
                                </select>
                            </th>
                            <th><span class="sigem-th-label">Fecha</span></th>
                            <th style="text-align: center; width: 90px;"><span class="sigem-th-label">PDF</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($solicitudesEntrega as $sol)
                            @php
                                $folioSol = 'FOLIO-' . str_pad((string) $sol->id_solicitud, 5, '0', STR_PAD_LEFT);
                                $primerDetalle = $sol->detalles->first();
                                $nomEq = $primerDetalle?->material?->nombre ?? ($primerDetalle?->material?->subtipo ?? 'Equipo asignado');
                                $receptorSol = $sol->receptor ? trim(($sol->receptor->nombre ?? '') . ' ' . ($sol->receptor->apellido_paterno ?? '')) : 'Sin receptor';
                                $deptoSol = $sol->receptor?->area?->departamento?->nombre ?? ($sol->receptor?->area?->nombre ?? '—');
                                $fechaSol = $sol->fecha_solicitud ? $sol->fecha_solicitud->format('d/m/Y') : '—';
                            @endphp
                            <tr wire:key="fmt-ent-{{ $sol->id_solicitud }}">
                                <td class="sigem-col-id"><span class="sigem-td-folio">#{{ $loop->iteration }}</span></td>
                                <td><strong>{{ $folioSol }}</strong></td>
                                <td>{{ $nomEq }}</td>
                                <td>{{ $receptorSol }}</td>
                                <td>{{ $deptoSol }}</td>
                                <td>{{ $fechaSol }}</td>
                                <td style="text-align: center;">
                                    <x-reportes.pdf-actions tipo="entrega" :id="$sol->id_solicitud" />
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" style="text-align: center; color: #94a3b8; padding: 24px;">
                                    No hay formatos disponibles
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

        {{-- TABLA 2: ORDEN DE TRABAJO --}}
        @elseif ($pestanaFormatoActiva === 'orden_trabajo')
            @php $mantenimientosOrden = $livewire->getMantenimientosParaOrdenFormato(); @endphp
            <div class="sigem-rep-table-wrap" wire:key="sigem-fmt-tab-orden">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                    <div>
                        <h3 style="font-size: 16px; font-weight: 700; color: #1e293b; margin: 0;">🔧 Orden de Trabajo</h3>
                        <p style="font-size: 12.5px; color: #64748b; margin: 2px 0 0 0;">Órdenes de mantenimiento y servicio técnico del Centro de Cómputo ({{ $mantenimientosOrden->count() }} registros)</p>
                    </div>
                    @if ($mantenimientosOrden->isNotEmpty())
                        <button type="button"
                                wire:click="descargarFormatoInstitucional('orden_trabajo')"
                                class="sigem-btn-export-excel"
                                title="Descargar la orden más reciente">
                            ↓ Descargar más reciente
                        </button>
                    @endif
                </div>
                <table class="sigem-fmt-table sigem-table">
                    <thead>
                        <tr>
                            <th class="sigem-col-id">#</th>
                            <th><span class="sigem-th-label">Folio</span></th>
                            <th><span class="sigem-th-label">Equipo</span></th>
                            <th class="sigem-th-filterable">
                                <span class="sigem-th-label">Tipo servicio</span>
                                <select class="sigem-col-filter {{ filled($livewire->formatoTipoServicio) ? 'is-active' : '' }}"
                                        wire:model.live="formatoTipoServicio"
                                        aria-label="Filtrar órdenes por tipo de servicio">
                                    <option value="">Todos</option>
                                    @foreach (\App\Enums\TipoMantenimiento::options() as $tmVal => $tmLbl)
                                        <option value="{{ $tmVal }}">{{ $tmLbl }}</option>
                                    @endforeach
                                </select>
                            </th>
                            <th><span class="sigem-th-label">Técnico</span></th>
                            <th><span class="sigem-th-label">Fecha</span></th>
                            <th style="text-align: center; width: 90px;"><span class="sigem-th-label">PDF</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($mantenimientosOrden as $mant)
                            @php
                                $folioMant = 'MANT-' . str_pad((string) $mant->id_mantenimiento, 4, '0', STR_PAD_LEFT);
                                $eqNom = $mant->inventario?->codigo ?: ($mant->inventario?->material?->nombre ?? 'Equipo');
                                $tipoServ = $mant->tipo_servicio ?: ($mant->tipo_mantenimiento ?: 'Preventivo');
                                $tecnico = $mant->nombre_tecnico ?: ($mant->usuarioSolicita?->name ?? 'Centro de Cómputo');
                                $fechaMant = $mant->fecha_solicitud ? $mant->fecha_solicitud->format('d/m/Y') : '—';
                            @endphp
                            <tr wire:key="fmt-ord-{{ $mant->id_mantenimiento }}">
                                <td class="sigem-col-id"><span class="sigem-td-folio">#{{ $loop->iteration }}</span></td>
                                <td><strong>{{ $folioMant }}</strong></td>
                                <td>{{ $eqNom }}</td>
                                <td>{{ $tipoServ }}</td>
                                <td>{{ $tecnico }}</td>
                                <td>{{ $fechaMant }}</td>
                                <td style="text-align: center;">
                                    <x-reportes.pdf-actions tipo="orden_trabajo" :id="$mant->id_mantenimiento" />
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" style="text-align: center; color: #94a3b8; padding: 24px;">
                                    No hay formatos disponibles
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

        {{-- TABLA 3: LISTA DE VERIFICACIÓN --}}
        @elseif ($pestanaFormatoActiva === 'lista_verificacion')
            @php $mantenimientosVerif = $livewire->getMantenimientosParaVerificacionFormato(); @endphp
            <div class="sigem-rep-table-wrap" wire:key="sigem-fmt-tab-verif">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                    <div>
                        <h3 style="font-size: 16px; font-weight: 700; color: #1e293b; margin: 0;">✅ Lista Verificación</h3>
                        <p style="font-size: 12.5px; color: #64748b; margin: 2px 0 0 0;">Listas de verificación con hallazgo, atención y validación técnica ({{ $mantenimientosVerif->count() }} registros)</p>
                    </div>
                    @if ($mantenimientosVerif->isNotEmpty())
                        <button type="button"
                                wire:click="descargarFormatoInstitucional('lista_verificacion')"
                                class="sigem-btn-export-excel"
                                title="Descargar la lista más reciente">
                            ↓ Descargar más reciente
                        </button>
                    @endif
                </div>
                <table class="sigem-fmt-table sigem-table">
                    <thead>
                        <tr>
                            <th class="sigem-col-id">#</th>
                            <th><span class="sigem-th-label">Folio</span></th>
                            <th><span class="sigem-th-label">Equipo</span></th>
                            <th class="sigem-th-filterable">
                                <span class="sigem-th-label">Estado</span>
                                <select class="sigem-col-filter {{ filled($livewire->formatoEstado) ? 'is-active' : '' }}"
                                        wire:model.live="formatoEstado"
                                        aria-label="Filtrar listas de verificación por estado">
                                    <option value="">Todos</option>
                                    @foreach (\App\Enums\EstadoMantenimiento::options() as $ev => $el)
                                        <option value="{{ $ev }}">{{ $el }}</option>
                                    @endforeach
                                </select>
                            </th>
                            <th><span class="sigem-th-label">Atendido por</span></th>
                            <th><span class="sigem-th-label">Fecha</span></th>
                            <th style="text-align: center; width: 90px;"><span class="sigem-th-label">PDF</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($mantenimientosVerif as $mantV)
                            @php
                                $folioV = 'MANT-' . str_pad((string) $mantV->id_mantenimiento, 4, '0', STR_PAD_LEFT);
                                $eqV = $mantV->inventario?->codigo ?: ($mantV->inventario?->material?->nombre ?? 'Equipo');
                                $estadoTag = $mantV->estado;
                                $atendidoPor = $mantV->nombre_tecnico ?: ($mantV->usuarioSolicita?->name ?? 'Centro de Cómputo');
                                $fechaV = $mantV->fecha_fin ? $mantV->fecha_fin->format('d/m/Y') : ($mantV->fecha_solicitud ? $mantV->fecha_solicitud->format('d/m/Y') : '—');
                            @endphp
                            <tr wire:key="fmt-ver-{{ $mantV->id_mantenimiento }}">
                                <td class="sigem-col-id"><span class="sigem-td-folio">#{{ $loop->iteration }}</span></td>
                                <td><strong>{{ $folioV }}</strong></td>
                                <td>{{ $eqV }}</td>
                                <td>
                                    <span class="sigem-pill {{ $estadoTag === 'Completado' ? 'ok' : 'warn' }}" style="font-size: 11.5px;">
                                        {{ $estadoTag === 'Completado' ? '✓ ' . $estadoTag : $estadoTag }}
                                    </span>
                                </td>
                                <td>{{ $atendidoPor }}</td>
                                <td>{{ $fechaV }}</td>
                                <td style="text-align: center;">
                                    <x-reportes.pdf-actions tipo="lista_verificacion" :id="$mantV->id_mantenimiento" />
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" style="text-align: center; color: #94a3b8; padding: 24px;">
                                    No hay formatos disponibles
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

        {{-- TABLA 4: TRÁMITE DE BAJA --}}
        @elseif ($pestanaFormatoActiva === 'baja')
            @php $inventariosBaja = $livewire->getInventariosBajaParaFormato(); @endphp
            <div class="sigem-rep-table-wrap" wire:key="sigem-fmt-tab-baja">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                    <div>
                        <h3 style="font-size: 16px; font-weight: 700; color: #1e293b; margin: 0;">⚠️ Trámite de Baja</h3>
                        <p style="font-size: 12.5px; color: #64748b; margin: 2px 0 0 0;">Equipos con trámite o dictamen de baja para desincorporación ({{ $inventariosBaja->count() }} registros)</p>
                    </div>
                    @if ($inventariosBaja->isNotEmpty())
                        <button type="button"
                                wire:click="descargarFormatoInstitucional('baja')"
                                class="sigem-pdf-btn"
                                title="Descargar lote completo de bajas en PDF">
                            ↓ Descargar lote completo en PDF
                        </button>
                    @endif
                </div>
                <table class="sigem-fmt-table sigem-table">
                    <thead>
                        <tr>
                            <th class="sigem-col-id">#</th>
                            <th><span class="sigem-th-label">Código</span></th>
                            <th><span class="sigem-th-label">Equipo</span></th>
                            <th><span class="sigem-th-label">Motivo</span></th>
                            <th class="sigem-th-filterable">
                                <span class="sigem-th-label">Departamento</span>
                                <select class="sigem-col-filter {{ filled($livewire->formatoDepartamentoId) ? 'is-active' : '' }}"
                                        wire:model.live="formatoDepartamentoId"
                                        aria-label="Filtrar bajas por departamento">
                                    <option value="">Todos</option>
                                    @foreach ($deptosFormatos as $idDepto => $nombreDepto)
                                        <option value="{{ $idDepto }}">{{ $nombreDepto }}</option>
                                    @endforeach
                                </select>
                            </th>
                            <th><span class="sigem-th-label">Fecha</span></th>
                            <th style="text-align: center; width: 90px;"><span class="sigem-th-label">PDF</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($inventariosBaja as $invBaja)
                            @php
                                $codBaja = $invBaja->codigo ?: ($invBaja->num_serie ?: ('#' . $invBaja->id_inventario));
                                $nomBaja = $invBaja->material?->nombre ?? ($invBaja->subtipo ?? 'Equipo');
                                $motivoBaja = $invBaja->motivo_baja ?? 'Daño severo';
                                $deptoBaja = $invBaja->departamento?->nombre ?? ($invBaja->area?->departamento?->nombre ?? '—');
                                $fechaBaja = $invBaja->fecha_baja ? \Illuminate\Support\Carbon::parse($invBaja->fecha_baja)->format('d/m/Y') : '—';
                            @endphp
                            <tr wire:key="fmt-baja-{{ $invBaja->id_inventario }}">
                                <td class="sigem-col-id"><span class="sigem-td-folio">#{{ $loop->iteration }}</span></td>
                                <td><strong>{{ $codBaja }}</strong></td>
                                <td>{{ $nomBaja }}</td>
                                <td><span class="sigem-pill warn" style="font-size: 11.5px;">{{ $motivoBaja }}</span></td>
                                <td>{{ $deptoBaja }}</td>
                                <td>{{ $fechaBaja }}</td>
                                <td style="text-align: center;">
                                    <x-reportes.pdf-actions tipo="baja" :id="$invBaja->id_inventario" />
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" style="text-align: center; color: #94a3b8; padding: 24px;">
                                    No hay formatos disponibles
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

        {{-- TABLA 5: CAMBIO DE ÁREA --}}
        @elseif ($pestanaFormatoActiva === 'cambio_area')
            @php $inventariosCambio = $livewire->getInventariosCambioAreaParaFormato(); @endphp
            <div class="sigem-rep-table-wrap" wire:key="sigem-fmt-tab-cambio">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                    <div>
                        <h3 style="font-size: 16px; font-weight: 700; color: #1e293b; margin: 0;">🔄 Cambio de Área</h3>
                        <p style="font-size: 12.5px; color: #64748b; margin: 2px 0 0 0;">Constancias oficiales de reubicación y traslado de bienes ({{ $inventariosCambio->count() }} registros)</p>
                    </div>
                    @if ($inventariosCambio->isNotEmpty())
                        <button type="button"
                                wire:click="descargarFormatoInstitucional('cambio_area')"
                                class="sigem-btn-export-excel"
                                title="Descargar el cambio de área más reciente">
                            ↓ Descargar más reciente
                        </button>
                    @endif
                </div>
                <table class="sigem-fmt-table sigem-table">
                    <thead>
                        <tr>
                            <th class="sigem-col-id">#</th>
                            <th><span class="sigem-th-label">Código</span></th>
                            <th><span class="sigem-th-label">Equipo</span></th>
                            <th><span class="sigem-th-label">Origen</span></th>
                            <th class="sigem-th-filterable">
                                <span class="sigem-th-label">Destino</span>
                                <select class="sigem-col-filter {{ filled($livewire->formatoDepartamentoId) ? 'is-active' : '' }}"
                                        wire:model.live="formatoDepartamentoId"
                                        aria-label="Filtrar cambios de área por departamento destino">
                                    <option value="">Todos</option>
                                    @foreach ($deptosFormatos as $idDepto => $nombreDepto)
                                        <option value="{{ $idDepto }}">{{ $nombreDepto }}</option>
                                    @endforeach
                                </select>
                            </th>
                            <th><span class="sigem-th-label">Fecha</span></th>
                            <th style="text-align: center; width: 90px;"><span class="sigem-th-label">PDF</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($inventariosCambio as $invC)
                            @php
                                $codC = $invC->codigo ?: ($invC->num_serie ?: ('#' . $invC->id_inventario));
                                $nomC = $invC->material?->nombre ?? ($invC->subtipo ?? 'Equipo');
                                $origenC = $invC->especificaciones['cambio_origen_depto'] ?? ($invC->departamento?->nombre ?? '—');
                                $destinoC = $invC->departamento?->nombre ?? ($invC->area?->departamento?->nombre ?? '—');
                                $fechaC = $invC->fecha_cambio_area ? \Illuminate\Support\Carbon::parse($invC->fecha_cambio_area)->format('d/m/Y') : '—';
                            @endphp
                            <tr wire:key="fmt-camb-{{ $invC->id_inventario }}">
                                <td class="sigem-col-id"><span class="sigem-td-folio">#{{ $loop->iteration }}</span></td>
                                <td><strong>{{ $codC }}</strong></td>
                                <td>{{ $nomC }}</td>
                                <td>{{ $origenC }}</td>
                                <td>{{ $destinoC }}</td>
                                <td>{{ $fechaC }}</td>
                                <td style="text-align: center;">
                                    <x-reportes.pdf-actions tipo="cambio_area" :id="$invC->id_inventario" />
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" style="text-align: center; color: #94a3b8; padding: 24px;">
                                    No hay formatos disponibles
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

        {{-- TABLA 6: FILTRAR FORMATOS EXISTENTES --}}
        @elseif ($pestanaFormatoActiva === 'filtrar')
            @php
                $deptosFiltros = $livewire->departamentosParaFiltros;
                $filasFiltradas = $livewire->getFilasFiltradasFormatos();
            @endphp
            <div class="sigem-rep-table-wrap" wire:key="sigem-fmt-tab-filtrar">
                <div style="margin-bottom: 14px;">
                    <h3 style="font-size: 16px; font-weight: 700; color: #1e293b; margin: 0;">🔍 Filtrar formatos existentes</h3>
                    <p style="font-size: 12.5px; color: #64748b; margin: 2px 0 0 0;">Busca y descarga formatos ya generados</p>
                </div>

                {{-- Toolbar de filtros --}}
                <div class="sigem-filter-toolbar" style="margin-bottom: 16px;">
                    <div class="sigem-filter-group">
                        <label for="sigem-fmt-fecha-desde" class="sigem-filter-label">Desde:</label>
                        <input id="sigem-fmt-fecha-desde"
                               type="date"
                               wire:model.live="formatoFechaDesde"
                               aria-label="Filtrar formatos desde fecha"
                               class="sigem-filter-input">
                    </div>
                    <div class="sigem-filter-group">
                        <label for="sigem-fmt-fecha-hasta" class="sigem-filter-label">Hasta:</label>
                        <input id="sigem-fmt-fecha-hasta"
                               type="date"
                               wire:model.live="formatoFechaHasta"
                               aria-label="Filtrar formatos hasta fecha"
                               class="sigem-filter-input">
                    </div>
                    <div class="sigem-filter-group">
                        <label for="sigem-fmt-depto" class="sigem-filter-label">Depto:</label>
                        <select id="sigem-fmt-depto"
                                wire:model.live="formatoDepartamentoId"
                                aria-label="Filtrar formatos por departamento"
                                class="sigem-filter-input">
                            <option value="">Todos</option>
                            @foreach ($deptosFiltros as $idDepto => $nombreDepto)
                                <option value="{{ $idDepto }}">{{ $nombreDepto }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sigem-filter-group">
                        <label for="sigem-fmt-tipo" class="sigem-filter-label">Formato:</label>
                        <select id="sigem-fmt-tipo"
                                wire:model.live="formatoFiltroTipo"
                                aria-label="Filtrar por tipo de formato"
                                class="sigem-filter-input">
                            <option value="baja">Trámite de Baja ({{ $conteos['baja'] }})</option>
                            <option value="entrega">Entrega de Equipo ({{ $conteos['entrega'] }})</option>
                            <option value="orden_trabajo">Orden de Trabajo ({{ $conteos['orden_trabajo'] }})</option>
                            <option value="lista_verificacion">Lista Verificación ({{ $conteos['lista_verificacion'] }})</option>
                            <option value="cambio_area">Cambio de Área ({{ $conteos['cambio_area'] }})</option>
                        </select>
                    </div>

                    <div style="display: flex; gap: 8px; margin-left: auto;">
                        <button type="button"
                                wire:click="limpiarFiltrosFormatos"
                                class="sigem-rep-btn-sec"
                                title="Limpiar filtros">
                            Limpiar
                        </button>
                        @if ($livewire->formatoFiltroTipo === 'baja')
                            <button type="button"
                                    wire:click="generarFormatosFiltrados"
                                    wire:loading.attr="disabled"
                                    wire:target="generarFormatosFiltrados"
                                    class="sigem-pdf-btn"
                                    title="Descargar lote de formatos de baja filtrados (máx. 50)">
                                <span wire:loading.remove wire:target="generarFormatosFiltrados">📥 Descargar lote de bajas (máx. 50)</span>
                                <span wire:loading wire:target="generarFormatosFiltrados">Generando PDF...</span>
                            </button>
                        @endif
                    </div>
                </div>

                {{-- Tabla desglosada con resultados filtrados --}}
                <table class="sigem-fmt-table sigem-table">
                    <thead>
                        <tr>
                            <th class="sigem-col-id">#</th>
                            <th><span class="sigem-th-label">Tipo formato</span></th>
                            <th><span class="sigem-th-label">Código</span></th>
                            <th class="sigem-th-filterable">
                                <span class="sigem-th-label">Departamento</span>
                                <select class="sigem-col-filter {{ filled($livewire->formatoDepartamentoId) ? 'is-active' : '' }}"
                                        wire:model.live="formatoDepartamentoId"
                                        aria-label="Filtrar formatos por departamento">
                                    <option value="">Todos</option>
                                    @foreach ($deptosFormatos as $idDepto => $nombreDepto)
                                        <option value="{{ $idDepto }}">{{ $nombreDepto }}</option>
                                    @endforeach
                                </select>
                            </th>
                            <th><span class="sigem-th-label">Fecha</span></th>
                            <th style="text-align: center; width: 90px;"><span class="sigem-th-label">PDF</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($filasFiltradas as $fila)
                            <tr wire:key="fmt-flt-{{ $fila['tipo_clave'] }}-{{ $fila['id'] }}">
                                <td class="sigem-col-id"><span class="sigem-td-folio">#{{ $loop->iteration }}</span></td>
                                <td>
                                    <span class="sigem-pill {{ in_array($fila['tipo_clave'], ['baja', 'lista_verificacion']) ? 'warn' : 'ok' }}" style="font-size: 11.5px;">
                                        {{ $fila['tipo_nombre'] }}
                                    </span>
                                </td>
                                <td><strong>{{ $fila['codigo'] }}</strong></td>
                                <td>{{ $fila['depto'] }}</td>
                                <td>{{ $fila['fecha'] }}</td>
                                <td style="text-align: center;">
                                    <x-reportes.pdf-actions :tipo="$fila['tipo_clave']" :id="$fila['id']" />
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" style="text-align: center; color: #94a3b8; padding: 24px;">
                                    No hay formatos disponibles
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</section>
