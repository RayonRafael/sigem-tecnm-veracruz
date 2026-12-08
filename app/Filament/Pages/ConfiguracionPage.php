<?php

namespace App\Filament\Pages;

use App\Enums\RoleEnum;
use App\Filament\Concerns\ConAccionesCatalogoConfig;
use App\Services\ConfigBitacoraService;
use App\Services\ConfigCatalogosService;
use App\Services\ConfigPreferenciasService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class ConfiguracionPage extends Page
{
    use ConAccionesCatalogoConfig;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationGroup = 'Administración';

    protected static ?string $navigationLabel = 'Configuración';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'configuracion';

    protected static ?string $title = '⚙️ Configuración y Catálogos';

    protected static string $view = 'filament.pages.configuracion';

    public string $tabActiva = 'catalogos';

    public string $catalogoActivo = 'departamentos';

    // Filtros de Catálogos
    public string $catalogoSearch = '';
    public string $filtroDepartamento = '';
    public string $filtroArea = '';
    public string $filtroTipoMaterial = '';
    public string $filtroMarca = '';
    public string $filtroRol = '';
    public string $filtroEstadoUsuario = '';
    public string $filtroStockMaterial = '';
    public string $filtroEstadoProveedor = '';
    public string $filtroFamiliaTipo = '';
    public string $filtroTipoReceptor = '';
    public int $perPage = 10;
    public int $catalogoPage = 1;

    // Filtros de Bitácora
    public string $bitacoraSearch = '';
    public string $bitacoraUsuario = '';
    public string $bitacoraRol = '';
    public string $bitacoraAccion = '';
    public string $bitacoraModelo = '';
    public ?string $bitacoraFechaDesde = null;
    public ?string $bitacoraFechaHasta = null;
    public int $bitacoraPerPage = 50;
    public int $bitacoraPage = 1;

    // Preferencias
    public int $registrosPorHoja = 10;
    public string $otroValor = '';
    public string $mensajePreferencia = '';

    public function getTitle(): string
    {
        return '⚙️ Configuración y Catálogos';
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public static function canAccess(): bool
    {
        return auth()->user() && (
            auth()->user()->hasRole(RoleEnum::ADMIN->value) ||
            auth()->user()->hasPermissionTo(RoleEnum::PERM_ACCESS_ADMIN)
        );
    }

    public function mount(): void
    {
        $tab = request()->query('tab');
        if (in_array($tab, ['catalogos', 'bitacora', 'preferencias'], true)) {
            $this->tabActiva = $tab;
        }

        $this->registrosPorHoja = ConfigPreferenciasService::obtenerRegistrosPorHoja();
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['catalogos', 'bitacora', 'preferencias'], true)) {
            $this->tabActiva = $tab;
        }
    }

    public function setCatalogo(string $cat): void
    {
        $this->catalogoActivo = $cat;
        $this->catalogoPage = 1;
        $this->limpiarFiltrosCatalogo();
    }

    public function updatedPerPage(): void
    {
        if (! in_array($this->perPage, [10, 20, 50, 100], true)) {
            $this->perPage = 10;
        }
        $this->catalogoPage = 1;
    }

    public function updatedCatalogoSearch(): void
    {
        $this->catalogoPage = 1;
    }

    public function updatedFiltroDepartamento(): void
    {
        $this->filtroArea = '';
        $this->catalogoPage = 1;
    }

    public function updatedFiltroArea(): void
    {
        $this->catalogoPage = 1;
    }

    public function updatedFiltroTipoMaterial(): void
    {
        $this->catalogoPage = 1;
    }

    public function updatedFiltroMarca(): void
    {
        $this->catalogoPage = 1;
    }

    public function updatedFiltroRol(): void
    {
        $this->catalogoPage = 1;
    }

    public function updatedFiltroEstadoUsuario(): void
    {
        $this->catalogoPage = 1;
    }

    public function updatedFiltroStockMaterial(): void
    {
        $this->catalogoPage = 1;
    }

    public function updatedFiltroEstadoProveedor(): void
    {
        $this->catalogoPage = 1;
    }

    public function updatedFiltroFamiliaTipo(): void
    {
        $this->catalogoPage = 1;
    }

    public function updatedFiltroTipoReceptor(): void
    {
        $this->catalogoPage = 1;
    }

    public function updatedBitacoraSearch(): void { $this->bitacoraPage = 1; }
    public function updatedBitacoraUsuario(): void { $this->bitacoraPage = 1; }
    public function updatedBitacoraRol(): void { $this->bitacoraPage = 1; }
    public function updatedBitacoraAccion(): void { $this->bitacoraPage = 1; }
    public function updatedBitacoraModelo(): void { $this->bitacoraPage = 1; }
    public function updatedBitacoraFechaDesde(): void { $this->bitacoraPage = 1; }
    public function updatedBitacoraFechaHasta(): void { $this->bitacoraPage = 1; }

    public function updatedBitacoraPerPage(): void
    {
        if (! in_array($this->bitacoraPerPage, [10, 20, 50, 100], true)) {
            $this->bitacoraPerPage = 50;
        }
        $this->bitacoraPage = 1;
    }

    public function previousBitacoraPage(): void
    {
        $this->bitacoraPage = max(1, $this->bitacoraPage - 1);
    }

    public function nextBitacoraPage(int $lastPage): void
    {
        $this->bitacoraPage = min(max(1, $lastPage), $this->bitacoraPage + 1);
    }

    public function previousCatalogoPage(): void
    {
        $this->catalogoPage = max(1, $this->catalogoPage - 1);
    }

    public function nextCatalogoPage(int $lastPage): void
    {
        $this->catalogoPage = min(max(1, $lastPage), $this->catalogoPage + 1);
    }

    public function limpiarFiltrosCatalogo(): void
    {
        $this->catalogoSearch = '';
        $this->filtroDepartamento = '';
        $this->filtroArea = '';
        $this->filtroTipoMaterial = '';
        $this->filtroMarca = '';
        $this->filtroRol = '';
        $this->filtroEstadoUsuario = '';
        $this->filtroStockMaterial = '';
        $this->filtroEstadoProveedor = '';
        $this->filtroFamiliaTipo = '';
        $this->filtroTipoReceptor = '';
        $this->catalogoPage = 1;
    }

    public function getPlaceholderCatalogo(): string
    {
        return ConfigCatalogosService::getPlaceholder($this->catalogoActivo);
    }

    public function tieneFiltrosCatalogoActivos(): bool
    {
        return filled($this->catalogoSearch)
            || filled($this->filtroDepartamento)
            || filled($this->filtroArea)
            || filled($this->filtroTipoMaterial)
            || filled($this->filtroMarca)
            || filled($this->filtroRol)
            || ($this->filtroEstadoUsuario !== '')
            || filled($this->filtroStockMaterial)
            || ($this->filtroEstadoProveedor !== '')
            || filled($this->filtroFamiliaTipo)
            || filled($this->filtroTipoReceptor);
    }

    public function tieneFiltrosBitacoraActivos(): bool
    {
        return filled($this->bitacoraSearch)
            || filled($this->bitacoraUsuario)
            || filled($this->bitacoraRol)
            || filled($this->bitacoraAccion)
            || filled($this->bitacoraModelo)
            || filled($this->bitacoraFechaDesde)
            || filled($this->bitacoraFechaHasta);
    }

    public function limpiarFiltrosBitacora(): void
    {
        $this->bitacoraSearch = '';
        $this->bitacoraUsuario = '';
        $this->bitacoraRol = '';
        $this->bitacoraAccion = '';
        $this->bitacoraModelo = '';
        $this->bitacoraFechaDesde = null;
        $this->bitacoraFechaHasta = null;
        $this->bitacoraPage = 1;
    }

    public function seleccionarRegistrosPorHoja(int $valor): void
    {
        $this->registrosPorHoja = $valor;
        $this->otroValor = '';
        $this->mensajePreferencia = '';
    }

    public function guardarPreferencias(): void
    {
        $res = ConfigPreferenciasService::guardarRegistrosPorHoja($this->registrosPorHoja, $this->otroValor);
        $this->registrosPorHoja = $res['valor'];
        $this->mensajePreferencia = $res['mensaje'];

        if ($res['ok']) {
            Notification::make()
                ->title('Preferencias guardadas exitosamente')
                ->success()
                ->send();
        }
    }

    public function getCatalogosList(): array
    {
        return ConfigCatalogosService::getCatalogosList();
    }

    public function getOpcionesFiltrosCatalogoActivo(): array
    {
        return ConfigCatalogosService::getOpcionesFiltros($this->catalogoActivo, $this->filtroDepartamento);
    }

    public function getDatosCatalogoActivo(?array $catalogosPrecalculados = null): array
    {
        return ConfigCatalogosService::getDatosCatalogoActivo($this->catalogoActivo, [
            'search' => $this->catalogoSearch,
            'departamento' => $this->filtroDepartamento,
            'area' => $this->filtroArea,
            'tipo_material' => $this->filtroTipoMaterial,
            'marca' => $this->filtroMarca,
            'rol' => $this->filtroRol,
            'estado_usuario' => $this->filtroEstadoUsuario,
            'stock_material' => $this->filtroStockMaterial,
            'estado_proveedor' => $this->filtroEstadoProveedor,
            'familia_tipo' => $this->filtroFamiliaTipo,
            'tipo_receptor' => $this->filtroTipoReceptor,
            'per_page' => $this->perPage,
            'page' => $this->catalogoPage,
        ], $catalogosPrecalculados);
    }

    protected function obtenerFiltrosBitacora(): array
    {
        return [
            'search' => $this->bitacoraSearch,
            'usuario' => $this->bitacoraUsuario,
            'rol' => $this->bitacoraRol,
            'accion' => $this->bitacoraAccion,
            'modelo' => $this->bitacoraModelo,
            'fecha_desde' => $this->bitacoraFechaDesde,
            'fecha_hasta' => $this->bitacoraFechaHasta,
            'per_page' => $this->bitacoraPerPage,
            'page' => $this->bitacoraPage,
        ];
    }

    /**
     * @return array{rows: array<int, array<string, mixed>>, total: int, total_base: int, page: int, per_page: int, last_page: int}
     */
    public function getBitacoraResumen(): array
    {
        return ConfigBitacoraService::getBitacoraResumen($this->obtenerFiltrosBitacora());
    }

    public function getBitacoraData(): array
    {
        return ConfigBitacoraService::getBitacoraData($this->obtenerFiltrosBitacora());
    }

    public function getBitacoraTotal(): int
    {
        return ConfigBitacoraService::getBitacoraTotal($this->obtenerFiltrosBitacora());
    }

    public function getBitacoraUsuarios(): array
    {
        return ConfigBitacoraService::getBitacoraUsuarios();
    }

    public function getBitacoraModelos(): array
    {
        return ConfigBitacoraService::getBitacoraModelos();
    }

    public function getBitacoraRoles(): array
    {
        return ConfigBitacoraService::getBitacoraRoles();
    }

    public function getBitacoraAcciones(): array
    {
        return ConfigBitacoraService::getBitacoraAcciones();
    }

    public function refreshCatalogoData(): void
    {
        $this->dispatch('catalogo-actualizado');
    }
}
