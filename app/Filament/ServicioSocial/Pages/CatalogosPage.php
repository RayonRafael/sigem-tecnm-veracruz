<?php

namespace App\Filament\ServicioSocial\Pages;

use App\Enums\RoleEnum;
use App\Filament\Concerns\ConDashboardBreadcrumb;
use App\Filament\Resources\DepartamentoResource;
use App\Filament\Resources\ProveedorResource;
use App\Filament\ServicioSocial\Resources\AreaResource;
use App\Filament\ServicioSocial\Resources\MarcaMaterialResource;
use App\Filament\ServicioSocial\Resources\MaterialResource;
use App\Filament\ServicioSocial\Resources\ReceptorResource;
use App\Filament\ServicioSocial\Resources\TipoMaterialResource;
use App\Filament\ServicioSocial\Resources\UnidadMedidaResource;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Proveedor;
use App\Models\Receptor;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use Filament\Actions;
use Filament\Forms\Form;
use Filament\Infolists\Infolist;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class CatalogosPage extends Page
{
    use ConDashboardBreadcrumb;

    protected static ?string $navigationIcon = 'heroicon-o-folder';

    protected static ?string $navigationGroup = 'Gestión de inventario';

    protected static ?string $navigationLabel = 'Catálogos';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'catalogos';

    protected static ?string $title = '📁 Catálogos';

    protected static string $view = 'filament.servicio-social.pages.catalogos';

    public function getTitle(): string
    {
        return '📁 Catálogos';
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    public string $catalogoActivo = 'departamentos';

    public string $search = '';

    public string $filtroDepartamento = '';

    public string $filtroArea = '';

    public string $filtroTipoMaterial = '';

    public string $filtroMarca = '';

    public string $filtroStockMaterial = '';

    public string $filtroFamiliaTipo = '';

    public string $filtroTipoReceptor = '';

    public string $filtroEstadoProveedor = '';

    public int $perPage = 10;

    public int $catalogoPage = 1;

    protected function esUsuarioAdmin(): bool
    {
        $user = auth()->user();

        return (bool) ($user && $user->activo && (
            $user->hasRole(RoleEnum::ADMIN->value)
            || $user->hasRole('Admin')
            || $user->tipo_usuario === RoleEnum::ADMIN->value
        ));
    }

    public static function canAccess(): bool
    {
        return auth()->user() && auth()->user()->activo && (
            auth()->user()->hasRole(RoleEnum::SERVICIO_SOCIAL->value) ||
            auth()->user()->hasPermissionTo(RoleEnum::PERM_ACCESS_SERVICIO) ||
            auth()->user()->hasRole(RoleEnum::ADMIN->value)
        );
    }

    public function setCatalogo(string $catalogo): void
    {
        if ($catalogo === 'proveedores' && ! $this->esUsuarioAdmin()) {
            abort(403);
        }

        if (array_key_exists($catalogo, $this->getCatalogosConfig())) {
            $this->catalogoActivo = $catalogo;
            $this->limpiarFiltros();
        }
    }

    public function mount(): void
    {
        $this->perPage = \App\Services\ConfigPreferenciasService::obtenerRegistrosPorHoja();
    }

    public function updatedPerPage(): void
    {
        if ($this->perPage < 5 || $this->perPage > 500) {
            $this->perPage = \App\Services\ConfigPreferenciasService::obtenerRegistrosPorHoja();
        }
        $this->catalogoPage = 1;
    }

    public function updatedSearch(): void { $this->catalogoPage = 1; }
    public function updatedFiltroDepartamento(): void { $this->filtroArea = ''; $this->catalogoPage = 1; }
    public function updatedFiltroArea(): void { $this->catalogoPage = 1; }
    public function updatedFiltroTipoMaterial(): void { $this->catalogoPage = 1; }
    public function updatedFiltroMarca(): void { $this->catalogoPage = 1; }
    public function updatedFiltroStockMaterial(): void { $this->catalogoPage = 1; }
    public function updatedFiltroFamiliaTipo(): void { $this->catalogoPage = 1; }
    public function updatedFiltroTipoReceptor(): void { $this->catalogoPage = 1; }
    public function updatedFiltroEstadoProveedor(): void { $this->catalogoPage = 1; }

    public function limpiarFiltros(): void
    {
        $this->search = '';
        $this->filtroDepartamento = '';
        $this->filtroArea = '';
        $this->filtroTipoMaterial = '';
        $this->filtroMarca = '';
        $this->filtroStockMaterial = '';
        $this->filtroFamiliaTipo = '';
        $this->filtroTipoReceptor = '';
        $this->filtroEstadoProveedor = '';
        $this->catalogoPage = 1;
    }

    public function tieneFiltrosActivos(): bool
    {
        return filled($this->search)
            || filled($this->filtroDepartamento)
            || filled($this->filtroArea)
            || filled($this->filtroTipoMaterial)
            || filled($this->filtroMarca)
            || filled($this->filtroStockMaterial)
            || filled($this->filtroFamiliaTipo)
            || filled($this->filtroTipoReceptor)
            || ($this->filtroEstadoProveedor !== '');
    }

    public function getOpcionesFiltrosCatalogoActivo(): array
    {
        $permitidos = array_keys($this->getCatalogosConfig());
        abort_unless(in_array($this->catalogoActivo, $permitidos, true), 403);

        return \App\Services\ConfigCatalogosService::getOpcionesFiltros($this->catalogoActivo, $this->filtroDepartamento);
    }

    public function previousCatalogoPage(): void
    {
        $this->catalogoPage = max(1, $this->catalogoPage - 1);
    }

    public function nextCatalogoPage(int $lastPage): void
    {
        $this->catalogoPage = min(max(1, $lastPage), $this->catalogoPage + 1);
    }

    public function getPlaceholder(): string
    {
        return match ($this->catalogoActivo) {
            'departamentos' => 'Buscar por nombre del departamento...',
            'areas' => 'Buscar por nombre o departamento...',
            'materiales' => 'Buscar por nombre, modelo, marca o tipo...',
            'marcas' => 'Buscar por nombre de la marca...',
            'tipos' => 'Buscar por nombre del tipo...',
            'unidades' => 'Buscar por nombre de la unidad...',
            'proveedores' => 'Buscar por empresa, RFC, contacto o correo...',
            'receptores' => 'Buscar por nombre, cargo, área o correo...',
            'tipos_receptor' => 'Buscar por nombre del tipo de receptor...',
            default => 'Buscar en este catálogo...',
        };
    }

    protected function getCatalogosConfig(): array
    {
        $config = [
            'departamentos' => ['nombre' => 'Departamentos', 'emoji' => '🏢', 'singular' => 'departamento'],
            'areas' => ['nombre' => 'Áreas', 'emoji' => '📍', 'singular' => 'área'],
            'materiales' => ['nombre' => 'Materiales', 'emoji' => '🏷️', 'singular' => 'material'],
            'marcas' => ['nombre' => 'Marcas', 'emoji' => '🔖', 'singular' => 'marca'],
            'tipos' => ['nombre' => 'Tipos de material', 'emoji' => '📑', 'singular' => 'tipo de material'],
            'unidades' => ['nombre' => 'Unidades de medida', 'emoji' => '⚖️', 'singular' => 'unidad de medida'],
            'receptores' => ['nombre' => 'Receptores', 'emoji' => '👤', 'singular' => 'receptor'],
            'tipos_receptor' => ['nombre' => 'Tipos de receptor', 'emoji' => '🪪', 'singular' => 'tipo de receptor'],
        ];

        if ($this->esUsuarioAdmin()) {
            $config['proveedores'] = ['nombre' => 'Proveedores', 'emoji' => '🚚', 'singular' => 'proveedor'];
        }

        return $config;
    }

    public function getCatalogosList(): array
    {
        $counts = \App\Services\ConfigCatalogosService::getConteosCatalogos();

        $lista = [
            ['id' => 'departamentos', 'nombre' => 'Departamentos', 'emoji' => '🏢', 'total' => $counts['departamentos']],
            ['id' => 'areas', 'nombre' => 'Áreas', 'emoji' => '📍', 'total' => $counts['areas']],
            ['id' => 'materiales', 'nombre' => 'Materiales', 'emoji' => '🏷️', 'total' => $counts['materiales']],
            ['id' => 'marcas', 'nombre' => 'Marcas', 'emoji' => '🔖', 'total' => $counts['marcas']],
            ['id' => 'tipos', 'nombre' => 'Tipos de material', 'emoji' => '📑', 'total' => $counts['tipos']],
            ['id' => 'unidades', 'nombre' => 'Unidades de medida', 'emoji' => '⚖️', 'total' => $counts['unidades']],
            ['id' => 'receptores', 'nombre' => 'Receptores', 'emoji' => '👤', 'total' => $counts['receptores']],
            ['id' => 'tipos_receptor', 'nombre' => 'Tipos de receptor', 'emoji' => '🪪', 'total' => $counts['tipos_receptor']],
        ];

        if ($this->esUsuarioAdmin()) {
            $lista[] = ['id' => 'proveedores', 'nombre' => 'Proveedores', 'emoji' => '🚚', 'total' => $counts['proveedores']];
        }

        return $lista;
    }

    public function getDatosCatalogoActivo(): array
    {
        if ($this->catalogoActivo === 'proveedores' && ! $this->esUsuarioAdmin()) {
            abort(403);
        }

        $config = $this->getCatalogosConfig()[$this->catalogoActivo] ?? $this->getCatalogosConfig()['departamentos'];
        $headers = [];
        $rows = [];
        $term = trim($this->search);
        $porPagina = max(1, (int) ($this->perPage ?: 10));
        $requestedPage = max(1, (int) ($this->catalogoPage ?: 1));
        $filteredTotal = 0;
        $counts = \App\Services\ConfigCatalogosService::getConteosCatalogos();
        $totalCatalogo = (int) ($counts[$this->catalogoActivo] ?? 0);
        $currentPage = 1;
        $lastPage = 1;

        $paginar = static function ($query) use ($porPagina, $requestedPage, &$filteredTotal, &$currentPage, &$lastPage) {
            $filteredTotal = (int) (clone $query)->count();
            $lastPage = max(1, (int) ceil($filteredTotal / $porPagina));
            $currentPage = min($requestedPage, $lastPage);

            return $query->forPage($currentPage, $porPagina)->get();
        };

        switch ($this->catalogoActivo) {
            case 'departamentos':
                $headers = ['ID', 'Departamento', 'Encargado', 'Detalle'];
                $query = Departamento::orderBy('nombre');
                if ($term !== '') {
                    $query->where(function ($q) use ($term) {
                        $q->where('nombre', 'like', "%{$term}%")
                          ->orWhere('encargado', 'like', "%{$term}%");
                    });
                }
                foreach ($paginar($query) as $d) {
                    $rows[] = [
                        '<span class="sigem-td-folio">#' . $d->id_departamento . '</span>',
                        '<strong>' . e($d->nombre) . '</strong>',
                        e($d->encargado ?: '—'),
                        $this->renderActionButtons('verDepartamento', $d->getKey()),
                    ];
                }
                break;

            case 'areas':
                $headers = ['ID', 'Área', 'Departamento', 'Detalle'];
                $query = Area::with('departamento')->orderBy('nombre');
                if ($term !== '') {
                    $query->where(function ($q) use ($term) {
                        $q->where('nombre', 'like', "%{$term}%")
                          ->orWhereHas('departamento', fn ($dq) => $dq->where('nombre', 'like', "%{$term}%"));
                    });
                }
                if ($this->filtroDepartamento !== '') {
                    $query->where('id_departamento', $this->filtroDepartamento);
                }
                foreach ($paginar($query) as $a) {
                    $rows[] = [
                        '<span class="sigem-td-folio">#' . $a->id_area . '</span>',
                        '<strong>' . e($a->nombre) . '</strong>',
                        e($a->departamento?->nombre ?? 'N/A'),
                        $this->renderActionButtons('verArea', $a->getKey()),
                    ];
                }
                break;

            case 'materiales':
                $headers = ['Modelo / ID', 'Material / Equipo', 'Marca', 'Tipo', 'Stock', 'Detalle'];
                $query = Material::withStockDerivado()->with(['marca', 'tipo'])->orderBy('nombre');
                if ($term !== '') {
                    $query->where(function ($q) use ($term) {
                        $q->where('nombre', 'like', "%{$term}%")
                          ->orWhere('modelo', 'like', "%{$term}%")
                          ->orWhereHas('marca', fn ($mq) => $mq->where('nombre', 'like', "%{$term}%"))
                          ->orWhereHas('tipo', fn ($tq) => $tq->where('nombre', 'like', "%{$term}%"));
                    });
                }
                if ($this->filtroTipoMaterial !== '') {
                    $query->where('id_tipodematerial', $this->filtroTipoMaterial);
                }
                if ($this->filtroMarca !== '') {
                    $query->where('id_marca', $this->filtroMarca);
                }
                if ($this->filtroStockMaterial === 'bajo') {
                    $query->stockBajo();
                } elseif ($this->filtroStockMaterial === 'con_stock') {
                    $query->whereRaw('(' . Material::stockDerivadoSql() . ') > 0');
                } elseif ($this->filtroStockMaterial === 'sin_stock') {
                    $query->whereRaw('(' . Material::stockDerivadoSql() . ') <= 0');
                }
                foreach ($paginar($query) as $m) {
                    $codigo = $m->modelo ?: ('#' . $m->id_producto);
                    $rows[] = [
                        '<span class="sigem-td-folio" title="' . e($codigo) . '" style="white-space:nowrap;">' . e($codigo) . '</span>',
                        '<strong>' . e($m->nombre) . '</strong>',
                        e($m->marca?->nombre ?? 'N/A'),
                        e($m->tipo?->nombre ?? 'N/A'),
                        '<span class="sigem-pill ok">' . $m->stock_actual . '</span>',
                        $this->renderActionButtons('verMaterial', $m->getKey()),
                    ];
                }
                break;

            case 'marcas':
                $headers = ['ID', 'Marca de material', 'Detalle'];
                $query = MarcaMaterial::orderBy('nombre');
                if ($term !== '') {
                    $query->where('nombre', 'like', "%{$term}%");
                }
                foreach ($paginar($query) as $mc) {
                    $rows[] = [
                        '<span class="sigem-td-folio">#' . $mc->id_marca . '</span>',
                        '<strong>' . e($mc->nombre) . '</strong>',
                        $this->renderActionButtons('verMarca', $mc->getKey()),
                    ];
                }
                break;

            case 'tipos':
                $headers = ['ID', 'Tipo de material', 'Familia', 'Detalle'];
                $query = TipoMaterial::orderBy('nombre');
                if ($term !== '') {
                    $query->where(function ($q) use ($term) {
                        $q->where('nombre', 'like', "%{$term}%")
                          ->orWhere('familia', 'like', "%{$term}%");
                    });
                }
                if ($this->filtroFamiliaTipo !== '') {
                    $query->where('familia', $this->filtroFamiliaTipo);
                }
                foreach ($paginar($query) as $t) {
                    $familiaCell = $t->familia
                        ? '<span class="sigem-pill info">' . e($t->familia) . '</span>'
                        : '—';
                    $rows[] = [
                        '<span class="sigem-td-folio">#' . $t->id_tipodematerial . '</span>',
                        '<strong>' . e($t->nombre) . '</strong>',
                        $familiaCell,
                        $this->renderActionButtons('verTipo', $t->getKey()),
                    ];
                }
                break;

            case 'unidades':
                $headers = ['ID', 'Unidad de medida', 'Detalle'];
                $query = UnidadMedida::orderBy('nombre');
                if ($term !== '') {
                    $query->where('nombre', 'like', "%{$term}%");
                }
                foreach ($paginar($query) as $u) {
                    $rows[] = [
                        '<span class="sigem-td-folio">#' . $u->id_unidad . '</span>',
                        '<strong>' . e($u->nombre) . '</strong>',
                        $this->renderActionButtons('verUnidad', $u->getKey()),
                    ];
                }
                break;

            case 'proveedores':
                $headers = ['ID', 'Proveedor', 'RFC', 'Contacto / Teléfono', 'Dirección', 'Estado', 'Detalle'];
                $query = Proveedor::orderBy('nombre_empresa');
                if ($term !== '') {
                    $query->where(function ($q) use ($term) {
                        $q->where('nombre_empresa', 'like', "%{$term}%")
                          ->orWhere('rfc', 'like', "%{$term}%")
                          ->orWhere('direccion', 'like', "%{$term}%")
                          ->orWhere('contacto_nombre', 'like', "%{$term}%")
                          ->orWhere('contacto_telefono', 'like', "%{$term}%");
                    });
                }
                if ($this->filtroEstadoProveedor !== '') {
                    $query->where('activo', (bool) $this->filtroEstadoProveedor);
                }
                foreach ($paginar($query) as $p) {
                    $contacto = trim(($p->contacto_nombre ? $p->contacto_nombre . ' · ' : '') . ($p->contacto_telefono ?? ''));
                    $estadoBadge = ($p->activo ?? true)
                        ? '<span class="sigem-badge-estado sigem-badge-estado--activo">🟢 Activo</span>'
                        : '<span class="sigem-badge-estado sigem-badge-estado--inactivo">🔴 Inactivo</span>';
                    $rows[] = [
                        '<span class="sigem-td-folio">#' . $p->id_proveedor . '</span>',
                        '<strong>' . e($p->nombre_empresa) . '</strong>',
                        e($p->rfc ?? 'N/A'),
                        e($contacto ?: 'N/A'),
                        e($p->direccion ?: '—'),
                        $estadoBadge,
                        $this->renderActionButtons('verProveedor', $p->getKey()),
                    ];
                }
                break;

            case 'receptores':
                $headers = ['ID', 'Nombre', 'Tipo', 'No. Control', 'Departamento', 'Área', 'Detalle'];
                $query = Receptor::with('area.departamento')->orderBy('nombre');
                if ($term !== '') {
                    $query->where(function ($q) use ($term) {
                        $q->where('nombre', 'like', "%{$term}%")
                          ->orWhere('apellido_paterno', 'like', "%{$term}%")
                          ->orWhere('tipo', 'like', "%{$term}%")
                          ->orWhere('num_control', 'like', "%{$term}%")
                          ->orWhereHas('area', fn ($aq) => $aq->where('nombre', 'like', "%{$term}%"));
                    });
                }
                if ($this->filtroDepartamento !== '') {
                    $query->whereHas('area', fn ($aq) => $aq->where('id_departamento', $this->filtroDepartamento));
                }
                if ($this->filtroArea !== '') {
                    $query->where('id_area', (int) $this->filtroArea);
                }
                if ($this->filtroTipoReceptor !== '') {
                    $query->where('tipo', $this->filtroTipoReceptor);
                }
                foreach ($paginar($query) as $r) {
                    $nombreCompleto = trim("{$r->nombre} {$r->apellido_paterno} {$r->apellido_materno}");
                    $tipoPill = $r->tipo
                        ? '<span class="sigem-pill info">' . e($r->tipo) . '</span>'
                        : '—';
                    $rows[] = [
                        '<span class="sigem-td-folio">#' . $r->id_receptor . '</span>',
                        '<strong>' . e($nombreCompleto ?: $r->nombre) . '</strong>',
                        $tipoPill,
                        e($r->num_control ?: '—'),
                        e($r->area?->departamento?->nombre ?? '—'),
                        e($r->area?->nombre ?? 'N/A'),
                        $this->renderActionButtons('verReceptor', $r->getKey()),
                    ];
                }
                break;

            case 'tipos_receptor':
                $headers = ['ID', 'Tipo de receptor', 'Receptores', 'Detalle'];
                $query = \App\Models\TipoReceptor::withCount('receptores')->orderBy('nombre');
                if ($term !== '') {
                    $query->where('nombre', 'like', "%{$term}%");
                }
                foreach ($paginar($query) as $tr) {
                    $rows[] = [
                        '<span class="sigem-td-folio">#' . $tr->id_tipo_receptor . '</span>',
                        '<strong>' . e($tr->nombre) . '</strong>',
                        '<span class="sigem-pill neutral">' . (int) $tr->receptores_count . '</span>',
                        $this->renderActionButtons('verTipoReceptor', $tr->getKey()),
                    ];
                }
                break;
        }

        return [
            'id' => $this->catalogoActivo,
            'nombre' => $config['nombre'],
            'emoji' => $config['emoji'],
            'singular' => $config['singular'],
            'headers' => $headers,
            'rows' => $rows,
            'total' => $totalCatalogo,
            'filtered_total' => $filteredTotal,
            'server_paginated' => true,
            'page' => $currentPage,
            'per_page' => $porPagina,
            'last_page' => $lastPage,
        ];
    }

    protected function renderActionButtons(string $accionVer, int|string $id): string
    {
        return '
          <div class="sigem-row-actions" style="display:inline-flex;align-items:center;justify-content:center;gap:3px;">
            <button type="button" wire:click="mountAction(\'' . $accionVer . '\', { record: ' . json_encode($id) . ' })"
                    class="fi-icon-btn sigem-cat-btn" title="Ver detalle" aria-label="Ver detalle">
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" style="width:16px;height:16px;">
                <path d="M10 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z" />
                <path fill-rule="evenodd" d="M.664 10.59a1.651 1.651 0 0 1 0-1.186A10.004 10.004 0 0 1 10 3c4.257 0 7.893 2.66 9.336 6.41.147.381.146.804 0 1.186A10.004 10.004 0 0 1 10 17c-4.257 0-7.893-2.66-9.336-6.41ZM14 10a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z" clip-rule="evenodd" />
              </svg>
            </button>
          </div>
        ';
    }

    // Acciones de Slide-Over para visualización (solo lectura)
    public function verDepartamentoAction(): Actions\ViewAction { return $this->accionVer('verDepartamento', DepartamentoResource::class, 'departamento'); }
    public function verAreaAction(): Actions\ViewAction { return $this->accionVer('verArea', AreaResource::class, 'área'); }
    public function verMaterialAction(): Actions\ViewAction { return $this->accionVer('verMaterial', MaterialResource::class, 'material'); }
    public function verMarcaAction(): Actions\ViewAction { return $this->accionVer('verMarca', MarcaMaterialResource::class, 'marca'); }
    public function verTipoAction(): Actions\ViewAction { return $this->accionVer('verTipo', TipoMaterialResource::class, 'tipo de material'); }
    public function verUnidadAction(): Actions\ViewAction { return $this->accionVer('verUnidad', UnidadMedidaResource::class, 'unidad de medida'); }
    public function verProveedorAction(): Actions\ViewAction { return $this->accionVer('verProveedor', ProveedorResource::class, 'proveedor'); }
    public function verReceptorAction(): Actions\ViewAction { return $this->accionVer('verReceptor', ReceptorResource::class, 'receptor'); }
    public function verTipoReceptorAction(): Actions\ViewAction { return $this->accionVer('verTipoReceptor', \App\Filament\Resources\TipoReceptorResource::class, 'tipo de receptor'); }

    protected function accionVer(string $nombre, string $resource, string $singular): Actions\ViewAction
    {
        $model = $resource::getModel();

        $action = Actions\ViewAction::make($nombre)
            ->model($model)
            ->modalHeading(function (?Model $record, array $arguments = []) use ($model) {
                $rec = $record ?? $model::find($arguments['record'] ?? null);
                if ($rec instanceof Receptor) {
                    return trim(($rec->nombre ?? '') . ' ' . ($rec->apellido_paterno ?? '') . ' ' . ($rec->apellido_materno ?? '')) ?: 'Detalle de receptor';
                }

                return trim($rec?->nombre ?? $rec?->nombre_empresa ?? 'Detalle');
            })
            ->modalDescription(function (?Model $record, array $arguments = []) use ($model, $singular) {
                $rec = $record ?? $model::find($arguments['record'] ?? null);
                if ($rec instanceof Proveedor) {
                    return new HtmlString(
                        e($rec->contacto_email ?? '—') . ' · ID: #' . e($rec->getKey())
                    );
                }
                if ($rec instanceof Receptor) {
                    return new HtmlString(
                        e($rec->cargo ?? '—') . ' · ID: #' . e($rec->getKey())
                    );
                }

                return new HtmlString(
                    '🏢 ' . e($singular) . ' · 👁 Solo lectura · ID: #' . e($rec?->getKey())
                );
            })
            ->modalCancelActionLabel('Cerrar')
            ->record(fn (array $arguments) => $model::find($arguments['record'] ?? null))
            ->authorize(fn (): bool => $resource === ProveedorResource::class
                ? $this->esUsuarioAdmin()
                : (bool) (auth()->user()?->activo))
            ->slideOver();

        if (method_exists($resource, 'infolist')) {
            $action->infolist(fn (Infolist $infolist): Infolist => $resource::infolist($infolist));
        }

        $action->form(fn (Form $form): Form => $resource::form($form));

        return $action;
    }
}
