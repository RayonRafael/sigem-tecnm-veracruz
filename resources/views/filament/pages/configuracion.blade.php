<x-filament-panels::page>
    <div class="sigem-config-page sigem-cat-{{ $tabActiva === 'catalogos' ? $catalogoActivo : 'tipos' }}">
        {{-- Encabezado principal --}}
        <div class="sigem-rep-header">
            <h1>⚙️ Configuración y Catálogos</h1>
            <p>Gestiona los catálogos del sistema, consulta la bitácora de auditoría y ajusta las preferencias del panel.</p>
        </div>

        {{-- Barra de pestañas --}}
        @php $papeleraResumen = $tabActiva === 'papelera' ? $this->getPapeleraResumenTipos() : null; @endphp
        <div class="sigem-tabs" role="tablist" aria-label="Secciones de configuración">
            <button type="button"
                    role="tab"
                    aria-selected="{{ $tabActiva === 'catalogos' ? 'true' : 'false' }}"
                    wire:click="setTab('catalogos')"
                    class="sigem-tab {{ $tabActiva === 'catalogos' ? 'active' : '' }}">
                📁 Catálogos
            </button>
            <button type="button"
                    role="tab"
                    aria-selected="{{ $tabActiva === 'bitacora' ? 'true' : 'false' }}"
                    wire:click="setTab('bitacora')"
                    class="sigem-tab {{ $tabActiva === 'bitacora' ? 'active' : '' }}">
                🕘 Bitácora
            </button>
            <button type="button"
                    role="tab"
                    aria-selected="{{ $tabActiva === 'preferencias' ? 'true' : 'false' }}"
                    wire:click="setTab('preferencias')"
                    class="sigem-tab {{ $tabActiva === 'preferencias' ? 'active' : '' }}">
                ⚙️ Preferencias
            </button>
            <button type="button"
                    role="tab"
                    aria-selected="{{ $tabActiva === 'papelera' ? 'true' : 'false' }}"
                    wire:click="setTab('papelera')"
                    class="sigem-tab {{ $tabActiva === 'papelera' ? 'active' : '' }}">
                🗑️ Papelera
            </button>
        </div>

        {{-- CONTENIDO POR PESTAÑA --}}
        @if ($tabActiva === 'catalogos')
            @php $catalogosList = $this->getCatalogosList(); @endphp
            <x-configuracion.config-catalogos
                :catalogos="$catalogosList"
                :catalogo-activo="$catalogoActivo"
                :cat-activo="$this->getDatosCatalogoActivo($catalogosList)"
                :placeholder="$this->getPlaceholderCatalogo()"
                :tiene-filtros-activos="$this->tieneFiltrosCatalogoActivos()"
                :opciones-filtros="$this->getOpcionesFiltrosCatalogoActivo()"
                :per-page="$perPage"
                :catalogo-page="$catalogoPage"
            />
        @elseif ($tabActiva === 'bitacora')
            @php $bitacoraResumen = $this->getBitacoraResumen(); @endphp
            <x-configuracion.config-bitacora
                :bitacora-rows="$bitacoraResumen['rows']"
                :bitacora-total="$bitacoraResumen['total']"
                :bitacora-total-base="$bitacoraResumen['total_base'] ?? $bitacoraResumen['total']"
                :bitacora-page="$bitacoraResumen['page'] ?? $bitacoraPage"
                :bitacora-per-page="$bitacoraResumen['per_page'] ?? $bitacoraPerPage"
                :bitacora-last-page="$bitacoraResumen['last_page'] ?? 1"
                :tiene-filtros-activos="$this->tieneFiltrosBitacoraActivos()"
                :usuarios="$this->getBitacoraUsuarios()"
                :roles="$this->getBitacoraRoles()"
                :acciones="$this->getBitacoraAcciones()"
                :modelos="$this->getBitacoraModelos()"
            />
        @elseif ($tabActiva === 'preferencias')
            <x-configuracion.config-preferencias
                :registros-por-hoja="$registrosPorHoja"
                :otro-valor="$otroValor"
                :mensaje-preferencia="$mensajePreferencia"
                :mensaje-preferencia-ok="$mensajePreferenciaOk"
            />
        @elseif ($tabActiva === 'papelera')
            <x-configuracion.config-papelera
                :papelera="$this->papelera"
                :resumen-tipos="$papeleraResumen"
                :tipos="$this->getPapeleraTipos()"
                :papelera-tipo="$papeleraTipo"
                :tiene-filtros-activos="$this->tieneFiltrosPapeleraActivos()"
            />
        @endif
    </div>
</x-filament-panels::page>
