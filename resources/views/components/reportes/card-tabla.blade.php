@props([
    'rep',
    'livewire',
    'esAdmin' => true,
    'esInicialmenteAbierto' => true,
    'seccion' => 'inventario',
])

@php
    $repId = $rep['id'];
    $porPagina = \App\Filament\Pages\ReportesPage::NUEVOS_REPORTES_POR_PAGINA;
    $esVisible = $livewire->visibilidadServicioSocial[$repId] ?? true;

    $headers = $rep['headers'] ?? [];
    $todasFilas = $rep['rows'] ?? [];
    $totalFilas = count($todasFilas);
    $totalPaginas = max(1, (int) ceil($totalFilas / $porPagina));
    $paginaActual = min($totalPaginas, max(1, $livewire->getPaginaNuevoReporte($repId)));
    $offset = ($paginaActual - 1) * $porPagina;
    $filasPagina = array_slice($todasFilas, $offset, $porPagina);
    $desde = $totalFilas > 0 ? $offset + 1 : 0;
    $hasta = min($totalFilas, $offset + count($filasPagina));

    $esColNum = fn (string $h): bool => (bool) preg_match('/^(cantidad|total|propios|rentados|solicitudes|completadas|pendientes|porcentaje|%|días|dias|mín|min|máx|max|equipos|deptos|áreas|areas|usuarios|acciones|costo|año|frecuencia)/u', mb_strtolower(trim($h), 'UTF-8'))
        || str_contains(mb_strtolower($h, 'UTF-8'), 'cantidad')
        || str_contains(mb_strtolower($h, 'UTF-8'), 'porcentaje')
        || str_contains(mb_strtolower($h, 'UTF-8'), 'días');

    $tituloUi = $rep['titulo_ui'] ?? $rep['titulo'];
    $tituloLegacy = $rep['titulo'] ?? $tituloUi;
    $resumenInline = $rep['resumen_inline'] ?? ("· {$totalFilas} registros");
    $descCorta = $rep['descripcion_corta'] ?? ($rep['descripcion'] ?? '');
    $emptyState = $rep['empty_state'] ?? \App\Support\SigemReportExporter::getEmptyState($repId);

    $tieneFiltrosTabla = method_exists($livewire, 'tieneFiltrosReportesActivos') && $livewire->tieneFiltrosReportesActivos();
    $totalSinFiltrosTabla = $tieneFiltrosTabla && method_exists($livewire, 'getTotalSinFiltrosNuevoReporte')
        ? $livewire->getTotalSinFiltrosNuevoReporte($repId)
        : $totalFilas;

    // Tablas agregadas simples (3-4 cols calculadas) NO llevan filtros de columna
    $tablasSinFiltrosColumna = [
        'mantenimiento_por_mes',
        'mantenimiento_tiempo_promedio',
        'rentas_gasto_mensual',
        'rentas_por_proveedor',
        'historico_actividad_usuario',
        'estadisticas_propio_vs_rentado',
        'estadisticas_resumen_general',
        'estadisticas_depto_mas_equipos',
        'mantenimiento_depto_pide_mas',
        'mantenimiento_tipo_mas_frecuente',
    ];
    $permiteFiltrosColumna = ! in_array($repId, $tablasSinFiltrosColumna, true) && count($headers) >= 4;

    $deptosOpciones = $permiteFiltrosColumna ? $livewire->departamentosParaFiltros : [];
    $areasOpciones = $permiteFiltrosColumna ? $livewire->areasParaFiltros : [];
    $tiposOpciones = ($permiteFiltrosColumna && in_array($seccion, ['inventario', 'estadisticas'], true))
        ? $livewire->tiposEquipoParaFiltros
        : [];
    $marcasOpciones = ($permiteFiltrosColumna && $repId === 'inventario_general')
        ? $livewire->marcasParaFiltros
        : [];
    $proveedoresOpciones = ($permiteFiltrosColumna && $seccion === 'rentas')
        ? $livewire->proveedoresParaFiltros
        : [];
    $usuariosOpciones = ($permiteFiltrosColumna && in_array($repId, ['historico_bajas', 'historico_general'], true))
        ? $livewire->usuariosParaFiltros
        : [];

    $resolverFiltroColumna = function (string $header) use ($permiteFiltrosColumna, $seccion, $repId, $deptosOpciones, $areasOpciones, $tiposOpciones, $marcasOpciones, $proveedoresOpciones, $usuariosOpciones, $livewire): ?array {
        if (! $permiteFiltrosColumna) {
            return null;
        }
        $norm = mb_strtolower(trim($header), 'UTF-8');

        if (in_array($norm, ['depto', 'departamento'], true)) {
            return [
                'model' => 'filtroDepartamentoId',
                'all' => 'Todos',
                'options' => $deptosOpciones,
                'active' => filled($livewire->filtroDepartamentoId ?? null),
                'aria' => 'Filtrar por departamento',
            ];
        }
        if ($norm === 'área' || $norm === 'area') {
            return [
                'model' => 'filtroAreaId',
                'all' => 'Todas',
                'options' => $areasOpciones,
                'active' => filled($livewire->filtroAreaId ?? null),
                'aria' => 'Filtrar por área',
            ];
        }
        if (in_array($norm, ['estado', 'estado nuevo'], true)) {
            $opts = match (true) {
                $seccion === 'mantenimiento' => \App\Enums\EstadoMantenimiento::options(),
                $seccion === 'rentas' || $repId === 'rent_seguimiento' => [
                    'Vigente' => 'Vigente',
                    'Por vencer' => 'Por vencer',
                    'Vencida' => 'Vencida',
                ],
                default => \App\Enums\EstadoInventario::options(),
            };

            return [
                'model' => 'filtroEstado',
                'all' => 'Todos',
                'options' => $opts,
                'active' => filled($livewire->filtroEstado ?? null),
                'aria' => 'Filtrar por estado',
            ];
        }
        if ($norm === 'tipo' && in_array($seccion, ['inventario', 'estadisticas'], true) && ! empty($tiposOpciones)) {
            return [
                'model' => 'filtroTipo',
                'all' => 'Todos',
                'options' => $tiposOpciones,
                'active' => filled($livewire->filtroTipo ?? null),
                'aria' => 'Filtrar por tipo de equipo',
            ];
        }
        if ($norm === 'marca' && $repId === 'inventario_general' && ! empty($marcasOpciones)) {
            return [
                'model' => 'filtroMarcaId',
                'all' => 'Todas',
                'options' => $marcasOpciones,
                'active' => filled($livewire->filtroMarcaId ?? null),
                'aria' => 'Filtrar por marca',
            ];
        }
        if ($norm === 'proveedor' && $seccion === 'rentas' && ! empty($proveedoresOpciones)) {
            return [
                'model' => 'filtroProveedorId',
                'all' => 'Todos',
                'options' => $proveedoresOpciones,
                'active' => filled($livewire->filtroProveedorId ?? null),
                'aria' => 'Filtrar por proveedor',
            ];
        }
        if ($norm === 'tipo propiedad' && $repId !== 'inventario_general' && $seccion !== 'rentas') {
            return [
                'model' => 'filtroPropiedad',
                'all' => 'Todos',
                'options' => ['Propio' => 'Propio', 'Rentado' => 'Rentado'],
                'active' => filled($livewire->filtroPropiedad ?? null),
                'aria' => 'Filtrar por tipo de propiedad',
            ];
        }
        if ($norm === 'usuario' && in_array($repId, ['historico_bajas', 'historico_general'], true) && ! empty($usuariosOpciones)) {
            return [
                'model' => 'filtroUsuarioId',
                'all' => 'Todos',
                'options' => $usuariosOpciones,
                'active' => filled($livewire->filtroUsuarioId ?? null),
                'aria' => 'Filtrar por usuario',
            ];
        }
        if (in_array($norm, ['tipo', 'tipo servicio', 'tipo mantenimiento'], true) && $seccion === 'mantenimiento') {
            return [
                'model' => 'filtroTipo',
                'all' => 'Todos',
                'options' => \App\Enums\TipoMantenimiento::options(),
                'active' => filled($livewire->filtroTipo ?? null),
                'aria' => 'Filtrar por tipo de mantenimiento',
            ];
        }

        return null;
    };
@endphp

<div class="sigem-rep-card sigem-principal-panel"
     role="tabpanel"
     wire:key="sigem-new-table-{{ $repId }}">
    {{-- LÍNEA 1 y 2: Título + resumen inline + descripción siempre visible --}}
    <div class="sigem-principal-panel-head">
        <div class="sigem-principal-title-row">
            <span class="sigem-rep-ico sigem-principal-ico">{{ $rep['emoji'] }}</span>
            <h3 class="sigem-principal-title">{{ $tituloUi }}</h3>
            @if ($tituloLegacy !== $tituloUi)
                <span class="sr-only">{{ $tituloLegacy }}</span>
            @endif
            @if (! empty($resumenInline))
                <span class="sigem-rep-acc-summary">{{ $resumenInline }}</span>
            @endif
        </div>
        @if (! empty($descCorta))
            <p class="sigem-principal-desc">{{ $descCorta }}</p>
        @endif
    </div>

    {{-- LÍNEA 3: Toggle SS + Excel / CSV --}}
    <div class="sigem-rep-acc-toolbar">
        <div class="sigem-rep-foot sigem-rep-principal-controls" style="border-top: none; padding-top: 0;">
            @if ($esAdmin)
                @if ($livewire->esReporteSoloAdmin($repId))
                    <span class="sigem-pill" style="font-size: 12.5px; background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1;" title="Este reporte es exclusivo de Administrador y no se muestra a Servicio Social">🔒 Solo Administrador</span>
                @else
                    <label class="sigem-sw" title="Activar o desactivar visibilidad para Servicio Social">
                        <input type="checkbox"
                               wire:click="toggleVisibilidad('{{ $repId }}')"
                               @checked($esVisible)>
                        <span class="sigem-sw-ui"></span>
                        <span class="sigem-sw-l">Visible para Servicio Social</span>
                    </label>
                @endif
            @else
                <span class="sigem-pill ok" style="font-size: 13px;">✓ Autorizado</span>
            @endif

            <div style="display: inline-flex; align-items: center; gap: 8px;">
                <button type="button"
                        wire:click="exportarNuevoReporte('{{ $repId }}', 'xlsx')"
                        wire:loading.attr="disabled"
                        class="sigem-btn-primary"
                        title="Descargar como archivo XLSX de Excel">
                    ↓ Excel
                </button>
                <button type="button"
                        wire:click="exportarNuevoReporte('{{ $repId }}', 'csv')"
                        wire:loading.attr="disabled"
                        class="sigem-rep-btn-sec"
                        title="Descargar como archivo CSV">
                    ↓ CSV
                </button>
            </div>
        </div>
    </div>

    {{-- LÍNEA 4: Tabla con filtros categóricos en encabezados (mantiene thead visible si hay filtros activos) --}}
    @if ($totalFilas > 0 || $tieneFiltrosTabla)
        <div class="sigem-rep-table-wrap sigem-rep-principal-table-wrap">
            <table class="sigem-rep-table sigem-rep-principal-table sigem-table">
                <thead>
                    <tr>
                        <th class="sigem-col-id">#</th>
                        @foreach ($headers as $header)
                            @php $colFilter = $resolverFiltroColumna((string) $header); @endphp
                            <th class="{{ $esColNum($header) ? 'sigem-col-num' : '' }} {{ $colFilter ? 'sigem-th-filterable' : '' }}">
                                <span class="sigem-th-label">{{ $header }}</span>
                                @if ($colFilter)
                                    <select class="sigem-col-filter {{ $colFilter['active'] ? 'is-active' : '' }}"
                                            wire:model.live="{{ $colFilter['model'] }}"
                                            aria-label="{{ $colFilter['aria'] }}">
                                        <option value="">{{ $colFilter['all'] }}</option>
                                        @foreach ($colFilter['options'] as $optVal => $optLbl)
                                            <option value="{{ $optVal }}">{{ $optLbl }}</option>
                                        @endforeach
                                    </select>
                                @endif
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($filasPagina as $rowIdx => $row)
                        @php $numFila = $offset + $rowIdx + 1; @endphp
                        <tr wire:key="rep-row-{{ $repId }}-{{ $paginaActual }}-{{ $rowIdx }}-{{ md5(json_encode($row)) }}">
                            <td class="sigem-col-id"><span class="sigem-td-folio">#{{ $numFila }}</span></td>
                            @foreach (array_values((array) $row) as $cIdx => $celda)
                                <x-reportes.tabla-celda :header="$headers[$cIdx] ?? ''" :valor="$celda" :rowNumber="$numFila" />
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($headers) + 1 }}" style="text-align: center; padding: 28px 16px; color: var(--sig-muted);">
                                🔍 Sin coincidencias para los filtros actuales. Ajusta los filtros o pulsa <strong>Quitar filtros</strong>.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @else
        <div class="sigem-empty-state">
            <div class="sigem-empty-icon">{{ $emptyState['icono'] }}</div>
            <div class="sigem-empty-title">{{ $emptyState['titulo'] }}</div>
            <div class="sigem-empty-desc">{{ $emptyState['descripcion'] }}</div>
        </div>
    @endif

    {{-- Pie de la tabla: conteo y paginación (10 por página) --}}
    <div class="sigem-rep-principal-footer">
        <div class="sigem-rep-meta">
            @if ($tieneFiltrosTabla)
                Mostrando {{ $totalFilas }} de {{ $totalSinFiltrosTabla }} resultados
            @elseif ($totalFilas === 0)
                Mostrando 0 de 0 registros
            @elseif ($totalFilas <= $porPagina)
                Mostrando {{ $totalFilas }} de {{ $totalFilas }} {{ $totalFilas === 1 ? 'registro' : 'registros' }}
            @else
                Mostrando {{ $desde }}–{{ $hasta }} de {{ $totalFilas }} registros
            @endif
        </div>

        @if ($totalPaginas > 1)
            <div class="sigem-rep-principal-pagination">
                <button type="button"
                        wire:click="cambiarPaginaNuevoReporte('{{ $repId }}', {{ $paginaActual - 1 }})"
                        @disabled($paginaActual <= 1)
                        class="sigem-rep-page-btn">
                    ← Anterior
                </button>
                <span class="sigem-rep-page-indicator">
                    Página {{ $paginaActual }} de {{ $totalPaginas }}
                </span>
                <button type="button"
                        wire:click="cambiarPaginaNuevoReporte('{{ $repId }}', {{ $paginaActual + 1 }})"
                        @disabled($paginaActual >= $totalPaginas)
                        class="sigem-rep-page-btn">
                    Siguiente →
                </button>
            </div>
        @endif
    </div>
</div>
