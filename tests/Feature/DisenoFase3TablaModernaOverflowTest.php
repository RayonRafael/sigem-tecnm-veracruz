<?php

namespace Tests\Feature;

use App\Enums\RoleEnum;
use App\Filament\Pages\ConfiguracionPage;
use App\Filament\Pages\Dashboard as AdminDashboard;
use App\Filament\Resources\InventarioResource\Pages\ListInventarios;
use App\Filament\Resources\MantenimientoResource\Pages\ListMantenimientos;
use App\Filament\Resources\SolicitudResource\Pages\ListSolicituds;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\Inventario;
use App\Models\Mantenimiento;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Receptor;
use App\Models\Solicitud;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DisenoFase3TablaModernaOverflowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => RoleEnum::ADMIN->value, 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => RoleEnum::SERVICIO_SOCIAL->value, 'guard_name' => 'web']);

        $this->admin = User::factory()->create([
            'name' => 'Rafael Administrador Veracruz',
            'email' => 'rafael.admin.veracruz@tecnm.edu.mx',
            'tipo_usuario' => RoleEnum::ADMIN->value,
            'activo' => true,
        ]);
        $this->admin->assignRole(RoleEnum::ADMIN->value);
    }

    public function test_css_compilado_contiene_tabla_moderna_overflow_badges_pill_y_acciones(): void
    {
        $css = file_get_contents(public_path('css/sigem-theme.css'));
        $this->assertNotFalse($css);

        // Tabla moderna + contenedor + scroll + footer + iluminación permanente + filtros limpios
        foreach ([
            '.sigem-table-container',
            '.sigem-table-modern',
            '.sigem-table-scroll',
            '.sigem-table-footer',
            '.sigem-table-filtros',
            '.sigem-table-search',
            '.sigem-dash-hero',
            'linear-gradient(135deg, #1e3a8a, #2563eb)',
            'border-radius:12px',
            'border-left:2px solid var(--sm-border-row',
            'border-left:2px solid var(--sc-border-row',
            '--sm-bg-row',
            '--sm-border-row',
            '--sc-bg-row',
            '--sc-border-row',
            '#f8fcff',
            '#f8faff',
            '#fefcfe',
            '#fffcf8',
            'mask-image:linear-gradient',
            'position:sticky',
            '.sigem-cell-folio',
            'background:#fafbfc',
        ] as $token) {
            $this->assertStringContainsString($token, $css, "Falta token CSS moderno: {$token}");
        }

        // Helpers de overflow
        foreach ([
            '.sigem-cell-primary',
            '.sigem-cell-id',
            '.sigem-cell-truncate',
            '.sigem-cell-wrap-2',
            '.sigem-cell-equipo',
            '.sigem-cell-equipo-id',
            '.sigem-cell-date',
            '.sigem-cell-actions',
            '--sm-border-light',
            '--sm-text-light',
            'text-overflow:ellipsis',
        ] as $helper) {
            $this->assertStringContainsString($helper, $css, "Falta helper overflow: {$helper}");
        }

        // Badges pill-shaped + variantes
        foreach ([
            '.sigem-badge-pill',
            'border-radius:9999px',
            '.sigem-badge-pill--green',
            '.sigem-badge-pill--blue',
            '.sigem-badge-pill--yellow',
            '.sigem-badge-pill--red',
            '.sigem-badge-pill--orange',
            '.sigem-badge-pill--purple',
            '.sigem-badge-pill--gray',
        ] as $pill) {
            $this->assertStringContainsString($pill, $css, "Falta clase pill: {$pill}");
        }

        // Acciones modernas con fade-in
        $this->assertStringContainsString('.sigem-actions-modern', $css);
        $this->assertStringContainsString('.btn-icon--danger:hover', $css);
    }

    public function test_dashboard_y_catalogos_y_bitacora_usan_tabla_moderna_y_overflow(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $depto = Departamento::create(['nombre' => 'Departamento de Ingeniería en Sistemas Computacionales y Redes']);
        $area = Area::create(['nombre' => 'Laboratorio de Redes Avanzadas', 'id_departamento' => $depto->id_departamento]);
        $tipo = TipoMaterial::create(['nombre' => 'Cómputo']);
        $marca = MarcaMaterial::create(['nombre' => 'Dell']);
        $unidad = UnidadMedida::create(['nombre' => 'Pieza', 'abreviatura' => 'pza']);
        $mat = Material::create([
            'nombre' => 'Estación de Trabajo Dell Precision 7960 Torre Avanzada',
            'id_tipodematerial' => $tipo->id_tipodematerial,
            'id_marca' => $marca->id_marca,
            'id_unidad' => $unidad->id_unidad,
        ]);

        Inventario::create([
            'id_producto' => $mat->id_producto,
            'id_usuario' => $this->admin->id,
            'departamento_id' => $depto->id_departamento,
            'area_id' => $area->id_area,
            'codigo' => 'EQ-MOD-001',
            'estado' => 'Disponible',
            'fecha_registro' => now(),
            'aprobado' => true,
            'estado_registro' => 'Aprobado',
        ]);

        // Dashboard
        Livewire::test(AdminDashboard::class)
            ->assertSee('sigem-table-container', false)
            ->assertSee('sigem-table-scroll', false)
            ->assertSee('sigem-table-modern', false)
            ->assertSee('sigem-table-footer', false)
            ->assertSee('sigem-cell-primary sigem-cell-equipo', false)
            ->assertSee('sigem-cell-equipo-id', false)
            ->assertSee('sigem-cell-wrap-2', false)
            ->assertSee('sigem-cell-actions', false)
            ->assertSee('sigem-actions-modern', false)
            ->assertSee('sigem-badge-pill', false);

        // Catálogos
        Livewire::test(ConfiguracionPage::class)
            ->set('tabActiva', 'catalogos')
            ->set('catalogoActivo', 'departamentos')
            ->assertSee('sigem-table-container', false)
            ->assertSee('sigem-table-scroll', false)
            ->assertSee('sigem-table-modern', false)
            ->assertSee('sigem-cell-id', false)
            ->assertSee('sigem-cell-primary sigem-cell-truncate', false)
            ->assertSee('sigem-cell-actions', false);

        // Bitácora
        activity()
            ->causedBy($this->admin)
            ->event('updated')
            ->log('Actualización extensa de inventario para verificar wrap de dos líneas en tabla moderna');

        Livewire::test(ConfiguracionPage::class)
            ->call('setTab', 'bitacora')
            ->assertSee('sigem-table-container', false)
            ->assertSee('sigem-table-scroll', false)
            ->assertSee('sigem-table-modern', false)
            ->assertSee('sigem-cell-date', false)
            ->assertSee('sigem-cell-wrap-2', false)
            ->assertSee('sigem-badge-pill', false);
    }

    public function test_recursos_filament_renderizan_clases_overflow_y_badges_pill(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $depto = Departamento::create(['nombre' => 'Ingeniería Industrial']);
        $area = Area::create(['nombre' => 'Taller Central', 'id_departamento' => $depto->id_departamento]);
        $receptor = Receptor::create([
            'nombre' => 'Laura',
            'apellido_paterno' => 'Martínez',
            'apellido_materno' => 'Ruiz',
            'cargo' => 'Coordinadora',
            'id_area' => $area->id_area,
        ]);
        $tipo = TipoMaterial::create(['nombre' => 'Proyección']);
        $marca = MarcaMaterial::create(['nombre' => 'Epson']);
        $unidad = UnidadMedida::create(['nombre' => 'Pieza', 'abreviatura' => 'pza']);
        $mat = Material::create([
            'nombre' => 'Proyector PowerLite E20 Full HD',
            'id_tipodematerial' => $tipo->id_tipodematerial,
            'id_marca' => $marca->id_marca,
            'id_unidad' => $unidad->id_unidad,
        ]);
        $inv = Inventario::create([
            'id_producto' => $mat->id_producto,
            'id_usuario' => $this->admin->id,
            'departamento_id' => $depto->id_departamento,
            'area_id' => $area->id_area,
            'codigo' => 'EQ-MOD-002',
            'estado' => 'Asignado',
            'fecha_registro' => now(),
            'aprobado' => true,
            'estado_registro' => 'Aprobado',
        ]);

        Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Temporal',
            'estado' => 'Autorizado',
            'fecha_solicitud' => now(),
        ]);

        Mantenimiento::create([
            'id_inventario' => $inv->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'nombre_tecnico' => 'Técnico Especialista Veracruz',
            'tipo_mantenimiento' => 'Preventivo',
            'tipo_servicio' => 'Servicio Social',
            'estado' => 'Completado',
            'fecha_solicitud' => now(),
            'descripcion_falla' => 'Limpieza de lente',
        ]);

        // Inventario
        Livewire::test(ListInventarios::class)
            ->assertSee('sigem-cell-wrap-2', false)
            ->assertSee('sigem-cell-primary sigem-cell-truncate', false)
            ->assertSee('sigem-badge-pill', false);

        // Solicitudes
        Livewire::test(ListSolicituds::class)
            ->assertSee('sigem-cell-id', false)
            ->assertSee('sigem-cell-folio', false)
            ->assertSee('sigem-cell-date', false)
            ->assertSee('sigem-badge-pill--blue', false)
            ->assertSee('sigem-badge-pill--green', false);

        // Mantenimiento (registro de prueba en estado Completado → tab 'todos')
        Livewire::test(ListMantenimientos::class)
            ->set('activeTab', 'todos')
            ->assertSee('sigem-cell-id', false)
            ->assertSee('sigem-cell-primary sigem-cell-equipo', false)
            ->assertSee('sigem-cell-equipo-id', false)
            ->assertSee('sigem-cell-date', false)
            ->assertSee('sigem-badge-pill--green', false);

        // Usuarios
        Livewire::test(ListUsers::class)
            ->assertSee('sigem-cell-primary sigem-cell-truncate', false)
            ->assertSee('sigem-badge-pill--red', false)
            ->assertSee('sigem-badge-pill--green', false);
    }

    public function test_fix_visual_4_acciones_100_filtros_breadcrumb_lupa_guardando_y_paginacion_catalogos(): void
    {
        $css = file_get_contents(public_path('css/sigem-theme.css'));
        $this->assertNotFalse($css);

        // Ajuste 1: acciones siempre al 100%
        $this->assertStringContainsString('.fi-ta-actions,.fi-ta-actions-cell,.sigem-actions-modern{opacity:1 !important}', $css);

        // Ajuste 2: placeholders y texto de filtros con mayor visibilidad (WCAG AA)
        $this->assertStringContainsString('font-weight:500 !important;opacity:1 !important', $css);

        // Ajuste 3: breadcrumb de Configuración oculto
        $this->assertStringContainsString('.sigem-config-page .sigem-config-header{display:none !important}', $css);

        // Ajuste 4: lupa con padding-left 36px y prefix flex sin solapamiento
        $this->assertStringContainsString('padding:8px 12px 8px 36px !important', $css);
        $this->assertStringContainsString('.fi-input-wrp-prefix{position:static !important', $css);

        // Ajuste 5: .sigem-btn-loading-content sin display:inline-flex !important (no rompe wire:loading)
        $this->assertStringNotContainsString('.sigem-btn-loading-content{display:inline-flex !important', $css);
        $this->assertStringContainsString('.sigem-btn-loading-content[style*="display: none"]', $css);

        // Ajuste 6: paginación funcional en Catálogos (Admin)
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        for ($i = 1; $i <= 12; $i++) {
            Departamento::create(['nombre' => "Departamento Prueba {$i}"]);
        }

        Livewire::test(ConfiguracionPage::class)
            ->set('tabActiva', 'catalogos')
            ->set('catalogoActivo', 'departamentos')
            ->assertSee('sigem-table-footer', false)
            ->assertSee('Se muestran de 1 a 10 de 12 registros', false)
            ->assertSee('por página', false)
            ->set('perPage', 20)
            ->assertSee('Se muestran de 1 a 12 de 12 registros', false);

        // Ajuste 5: Preferencias renderiza wire:loading.inline-flex
        Livewire::test(ConfiguracionPage::class)
            ->call('setTab', 'preferencias')
            ->assertSee('wire:loading.inline-flex', false)
            ->assertSee('Guardar', false);
    }
}
