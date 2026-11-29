@props([
    'rep',
    'livewire',
    'esAdmin' => true,
    'esInicialmenteAbierto' => false,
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
@endphp

<div class="sigem-rep-card sigem-rep-acc-item"
     :class="{ 'is-open': openId === '{{ $repId }}' }"
     wire:key="sigem-new-table-{{ $repId }}">
    {{-- Fila clickeable del acordeón (descriptiva en 2 líneas: título + resumen inline + descripción visible) --}}
    <button type="button"
            class="sigem-rep-acc-trigger sigem-rep-acc-trigger-rich"
            :class="{ 'is-open': openId === '{{ $repId }}' }"
            :aria-expanded="(openId === '{{ $repId }}').toString()"
            @click="openId = (openId === '{{ $repId }}' ? null : '{{ $repId }}')">
        <span class="sigem-rep-acc-arrow"
              :class="{ 'is-open': openId === '{{ $repId }}' }"
              x-text="openId === '{{ $repId }}' ? '▼' : '▶'">{{ $esInicialmenteAbierto ? '▼' : '▶' }}</span>
        <span class="sigem-rep-ico sigem-rep-acc-ico">{{ $rep['emoji'] }}</span>
        <span class="sigem-rep-acc-meta-col">
            <span class="sigem-rep-acc-line1">
                <span class="sigem-rep-t sigem-rep-acc-title-text">{{ $tituloUi }}</span>
                @if ($tituloLegacy !== $tituloUi)
                    <span class="sr-only">{{ $tituloLegacy }}</span>
                @endif
                @if (! empty($resumenInline))
                    <span class="sigem-rep-acc-summary">{{ $resumenInline }}</span>
                @endif
            </span>
            @if (! empty($descCorta))
                <span class="sigem-rep-acc-subdesc">{{ $descCorta }}</span>
            @endif
        </span>
        <span class="sigem-rep-acc-badge" title="{{ $totalFilas }} registros">{{ $totalFilas }}</span>
    </button>

    {{-- Panel colapsable: toggle SS + Excel/CSV + tabla completa + paginación --}}
    <div class="sigem-rep-acc-panel accordion-content"
         x-show="openId === '{{ $repId }}'"
         @if (! $esInicialmenteAbierto) x-cloak @endif
         x-transition:enter="sigem-acc-enter"
         x-transition:enter-start="sigem-acc-enter-start"
         x-transition:enter-end="sigem-acc-enter-end"
         x-transition:leave="sigem-acc-leave"
         x-transition:leave-start="sigem-acc-leave-start"
         x-transition:leave-end="sigem-acc-leave-end">
        <div class="sigem-rep-acc-toolbar">
            <div class="sigem-rep-foot sigem-rep-principal-controls" style="border-top: none; padding-top: 0;">
                @if ($esAdmin)
                    <label class="sigem-sw" title="Activar o desactivar visibilidad para Servicio Social">
                        <input type="checkbox"
                               wire:click="toggleVisibilidad('{{ $repId }}')"
                               @checked($esVisible)>
                        <span class="sigem-sw-ui"></span>
                        <span class="sigem-sw-l">Visible para Servicio Social</span>
                    </label>
                @else
                    <span class="sigem-pill ok" style="font-size: 13px;">✓ Autorizado</span>
                @endif

                <div style="display: inline-flex; align-items: center; gap: 8px;">
                    <button type="button"
                            wire:click="exportarNuevoReporte('{{ $repId }}', 'xlsx')"
                            class="sigem-btn-primary"
                            title="Descargar como archivo XLSX de Excel">
                        ↓ Excel
                    </button>
                    <button type="button"
                            wire:click="exportarNuevoReporte('{{ $repId }}', 'csv')"
                            class="sigem-rep-btn-sec"
                            title="Descargar como archivo CSV">
                        ↓ CSV
                    </button>
                </div>
            </div>
        </div>

        {{-- Tabla completa con IDs secuenciales (#1, #2, ...) o estado vacío amigable --}}
        @if ($totalFilas > 0)
            <div class="sigem-rep-table-wrap sigem-rep-principal-table-wrap">
                <table class="sigem-rep-table sigem-rep-principal-table">
                    <thead>
                        <tr>
                            <th class="sigem-col-id">#</th>
                            @foreach ($headers as $header)
                                <th class="{{ $esColNum($header) ? 'sigem-col-num' : '' }}">{{ $header }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($filasPagina as $rowIdx => $row)
                            @php $numFila = $offset + $rowIdx + 1; @endphp
                            <tr wire:key="rep-row-{{ $repId }}-{{ $paginaActual }}-{{ $rowIdx }}-{{ md5(json_encode($row)) }}">
                                <td class="sigem-col-id"><span class="sigem-td-folio">#{{ $numFila }}</span></td>
                                @foreach (array_values((array) $row) as $cIdx => $celda)
                                    <x-reportes.tabla-celda :header="$headers[$cIdx] ?? ''" :valor="$celda" :rowNumber="$numFila" />
                                @endforeach
                            </tr>
                        @endforeach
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
                @if ($totalFilas === 0)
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
</div>
