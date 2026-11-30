<?php

namespace Tests\Feature;

use App\Enums\RoleEnum;
use App\Filament\Pages\ConfiguracionPage;
use App\Filament\Pages\Dashboard as AdminDashboard;
use App\Filament\Resources\InventarioResource\Pages\ListInventarios;
use App\Filament\Resources\MantenimientoResource\Pages\ListMantenimientos;
use App\Filament\Resources\SolicitudResource\Pages\ListSolicituds;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Filament\ServicioSocial\Pages\Dashboard as SsDashboard;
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

class DisenoFase2IdentidadGlobalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $ss;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => RoleEnum::ADMIN->value, 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => RoleEnum::SERVICIO_SOCIAL->value, 'guard_name' => 'web']);

        $this->admin = User::factory()->create([
            'name' => 'Rafael Admin',
            'tipo_usuario' => RoleEnum::ADMIN->value,
            'activo' => true,
        ]);
        $this->admin->assignRole(RoleEnum::ADMIN->value);

        $this->ss = User::factory()->create([
            'name' => 'Alumno Prueba',
            'tipo_usuario' => RoleEnum::SERVICIO_TIPO->value,
            'activo' => true,
        ]);
        $this->ss->assignRole(RoleEnum::SERVICIO_SOCIAL->value);
    }

    public function test_css_compilado_contiene_paletas_sm_de_los_siete_modulos(): void
    {
        $css = file_get_contents(public_path('css/sigem-theme.css'));
        $this->assertNotFalse($css);

        $paletas = [
            'dashboard' => ['#f0f9ff', '#0ea5e9', '#0369a1', '#e0f2fe', '#f7fcff'],
            'inventario' => ['#eff6ff', '#3b82f6', '#1d4ed8', '#dbeafe', '#f8faff'],
            'solicitudes' => ['#fdf2f8', '#ec4899', '#be185d', '#fce7f3', '#fef7fb'],
            'mantenimiento' => ['#fff7ed', '#f97316', '#c2410c', '#ffedd5', '#fffaf5'],
            'rentas' => ['#fefce8', '#eab308', '#a16207', '#fef9c3', '#fffef5'],
            'bitacora' => ['#f5f3ff', '#8b5cf6', '#6d28d9', '#ede9fe', '#faf9ff'],
            'usuarios' => ['#eef2ff', '#6366f1', '#4338ca', '#e0e7ff', '#f5f7ff'],
        ];

        foreach ($paletas as $modulo => $colores) {
            $this->assertStringContainsString(".sigem-mod-{$modulo}", $css, "Falta clase .sigem-mod-{$modulo}");
            foreach ($colores as $hex) {
                $this->assertStringContainsString($hex, $css, "Falta color {$hex} para módulo {$modulo}");
            }
        }

        // Slide-over header y tablas por módulo consumen --sm-*
        $this->assertStringContainsString('var(--sm-bg', $css);
        $this->assertStringContainsString('var(--sm-border', $css);
        $this->assertStringContainsString('var(--sm-text', $css);
        $this->assertStringContainsString('var(--sm-header)', $css);
        $this->assertStringContainsString('var(--sm-zebra', $css);

        // Catálogos Fase 1b intacto
        $this->assertStringContainsString('--sigem-cat-bg', $css);
        $this->assertStringContainsString('.sigem-cat-departamentos', $css);
    }

    public function test_css_compilado_contiene_badges_wcag_por_modulo(): void
    {
        $css = file_get_contents(public_path('css/sigem-theme.css'));

        $badges = [
            '.sigem-badge-inv--disponible',
            '.sigem-badge-inv--asignado',
            '.sigem-badge-inv--mantenimiento',
            '.sigem-badge-inv--reasignado',
            '.sigem-badge-inv--baja',
            '.sigem-badge-inv--solicitud-baja',
            '.sigem-badge-inv--cambio-area',
            '.sigem-badge-sol--pendiente',
            '.sigem-badge-sol--autorizado',
            '.sigem-badge-sol--rechazado',
            '.sigem-badge-sol--cancelado',
            '.sigem-badge-tipo--entrada',
            '.sigem-badge-tipo--salida',
            '.sigem-badge-tipo--entrega',
            '.sigem-badge-tipo--baja',
            '.sigem-badge-mant--pendiente',
            '.sigem-badge-mant--autorizado',
            '.sigem-badge-mant--en-proceso',
            '.sigem-badge-mant--completado',
            '.sigem-badge-mant--rechazado',
            '.sigem-badge-mant--cancelado',
            '.sigem-badge-renta--en-renta',
            '.sigem-badge-renta--por-vencer',
            '.sigem-badge-renta--vencida',
            '.sigem-badge-renta--propio',
            '.sigem-badge-accion--crear',
            '.sigem-badge-accion--editar',
            '.sigem-badge-accion--eliminar',
            '.sigem-badge-accion--restaurar',
            '.sigem-badge-rol--admin',
            '.sigem-badge-rol--ss',
            '.sigem-badge-rol--activo',
            '.sigem-badge-rol--inactivo',
        ];

        foreach ($badges as $badgeClass) {
            $this->assertStringContainsString($badgeClass, $css, "Falta clase de badge {$badgeClass}");
        }
    }

    public function test_dashboard_admin_y_ss_renderizan_identidad_celeste_y_estado_vacio(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(AdminDashboard::class)
            ->assertSee('sigem-mod-dashboard', false)
            ->assertSee('sigem-dash-hero', false)
            ->assertDontSee('sigem-hero-crumb', false)
            ->assertDontSee('sigem-qbadge', false)
            ->assertDontSee('Revisar reportes pendientes', false)
            ->assertSee('sigem-quick-head', false)
            ->assertSee('sigem-empty-state', false)
            ->assertSee('No hay datos para mostrar', false);

        $this->actingAs($this->ss);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        Livewire::test(SsDashboard::class)
            ->assertSee('sigem-mod-dashboard', false)
            ->assertSee('sigem-dash-hero', false)
            ->assertDontSee('sigem-hero-crumb', false)
            ->assertSee('sigem-quick-head', false)
            ->assertSee('No hay datos para mostrar', false);
    }

    public function test_inventario_renderiza_identidad_azul_badges_y_estado_vacio(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ListInventarios::class)
            ->assertSee('sigem-mod-inventario', false)
            ->assertSee('📦 Inventario', false)
            ->assertSee('0 equipos registrados', false)
            ->assertSee('No hay equipos registrados', false);

        // Con un equipo, renderiza badge WCAG de estado
        $depto = Departamento::create(['nombre' => 'Sistemas']);
        $area = Area::create(['nombre' => 'Lab A', 'id_departamento' => $depto->id_departamento]);
        $tipo = TipoMaterial::create(['nombre' => 'Cómputo']);
        $marca = MarcaMaterial::create(['nombre' => 'Dell']);
        $unidad = UnidadMedida::create(['nombre' => 'Pieza', 'abreviatura' => 'pza']);
        $mat = Material::create([
            'nombre' => 'OptiPlex 7090',
            'id_tipodematerial' => $tipo->id_tipodematerial,
            'id_marca' => $marca->id_marca,
            'id_unidad' => $unidad->id_unidad,
        ]);

        Inventario::create([
            'id_producto' => $mat->id_producto,
            'id_usuario' => $this->admin->id,
            'departamento_id' => $depto->id_departamento,
            'area_id' => $area->id_area,
            'codigo' => 'EQ-F2-001',
            'estado' => 'Disponible',
            'fecha_registro' => now(),
            'aprobado' => true,
            'estado_registro' => 'Aprobado',
        ]);

        Livewire::test(ListInventarios::class)
            ->assertSee('1 equipos registrados', false)
            ->assertSee('sigem-badge-inv--disponible', false);
    }

    public function test_solicitudes_mantenimiento_y_usuarios_renderizan_badges_y_estados_vacios(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Estados vacíos Solicitudes y Mantenimiento
        Livewire::test(ListSolicituds::class)
            ->assertSee('fi-resource-solicituds', false)
            ->assertSee('No hay solicitudes', false);

        Livewire::test(ListMantenimientos::class)
            ->assertSee('fi-resource-mantenimientos', false)
            ->assertSee('No hay reportes de mantenimiento', false);

        // Usuarios (siempre existen admin y ss en setUp)
        Livewire::test(ListUsers::class)
            ->assertSee('fi-resource-users', false)
            ->assertSee('sigem-badge-rol--admin', false)
            ->assertSee('sigem-badge-rol--ss', false)
            ->assertSee('sigem-badge-rol--activo', false);

        // Con una solicitud y un mantenimiento
        $depto = Departamento::create(['nombre' => 'Electrónica']);
        $area = Area::create(['nombre' => 'Lab B', 'id_departamento' => $depto->id_departamento]);
        $receptor = Receptor::create([
            'nombre' => 'Juan',
            'apellido_paterno' => 'Pérez',
            'apellido_materno' => 'López',
            'cargo' => 'Jefe',
            'id_area' => $area->id_area,
        ]);
        $tipo = TipoMaterial::create(['nombre' => 'Impresión']);
        $marca = MarcaMaterial::create(['nombre' => 'HP']);
        $unidad = UnidadMedida::create(['nombre' => 'Pieza', 'abreviatura' => 'pza']);
        $mat = Material::create([
            'nombre' => 'LaserJet Pro',
            'id_tipodematerial' => $tipo->id_tipodematerial,
            'id_marca' => $marca->id_marca,
            'id_unidad' => $unidad->id_unidad,
        ]);
        $inv = Inventario::create([
            'id_producto' => $mat->id_producto,
            'id_usuario' => $this->admin->id,
            'departamento_id' => $depto->id_departamento,
            'area_id' => $area->id_area,
            'codigo' => 'EQ-F2-002',
            'estado' => 'En Mantenimiento',
            'fecha_registro' => now(),
            'aprobado' => true,
            'estado_registro' => 'Aprobado',
        ]);

        Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Permanente',
            'estado' => 'Pendiente',
            'fecha_solicitud' => now(),
        ]);

        Mantenimiento::create([
            'id_inventario' => $inv->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'nombre_tecnico' => 'Carlos Técnico',
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Servicio Social',
            'estado' => 'En proceso',
            'fecha_solicitud' => now(),
            'descripcion_falla' => 'No enciende',
        ]);

        Livewire::test(ListSolicituds::class)
            ->assertSee('sigem-badge-tipo--salida', false)
            ->assertSee('sigem-badge-sol--pendiente', false);

        Livewire::test(ListMantenimientos::class)
            ->assertSee('sigem-badge-mant--en-proceso', false);
    }

    public function test_bitacora_renderiza_identidad_violeta_badges_accion_y_estado_vacio(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Sin eventos coincidentes muestra estado vacío amigable
        Livewire::test(ConfiguracionPage::class)
            ->call('setTab', 'bitacora')
            ->set('bitacoraSearch', 'evento_inexistente_xyz_999')
            ->assertSee('sigem-mod-bitacora', false)
            ->assertSee('📉 Bitácora', false)
            ->assertSee('No hay movimientos registrados', false)
            ->assertSee('Los movimientos aparecerán cronológicamente', false);

        // Registrar un evento y verificar badge de acción Crear
        activity()
            ->causedBy($this->admin)
            ->event('created')
            ->log('Alta de prueba Fase 2');

        Livewire::test(ConfiguracionPage::class)
            ->call('setTab', 'bitacora')
            ->assertSee('sigem-mod-bitacora', false)
            ->assertSee('sigem-badge-accion--crear', false)
            ->assertSee('sigem-badge-rol--admin', false);
    }
}
