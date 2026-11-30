<?php

namespace Tests\Feature;

use App\Filament\Pages\ConfiguracionPage;
use App\Filament\ServicioSocial\Pages\CatalogosPage;
use App\Models\Departamento;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServicioSocialUserSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

class DisenoFase1ConfigCatalogosTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $ssUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AdminUserSeeder::class);
        $this->seed(ServicioSocialUserSeeder::class);

        $this->admin = User::where('email', 'admin@tecnm.edu.mx')->firstOrFail();
        $this->ssUser = User::where('email', 'servicio@tecnm.edu.mx')->firstOrFail();
    }

    public function test_tokens_y_clases_identidad_violeta_estan_compilados(): void
    {
        $css = File::get(public_path('css/sigem-theme.css'));

        // Sistema de tokens dinámicos por catálogo (--sigem-cat-*)
        $this->assertStringContainsString('--sigem-cat-bg:', $css);
        $this->assertStringContainsString('--sigem-cat-border:', $css);
        $this->assertStringContainsString('--sigem-cat-text:', $css);
        $this->assertStringContainsString('--sigem-cat-header:', $css);
        $this->assertStringContainsString('--sigem-cat-bg-zebra:', $css);

        // Las 9 paletas solicitadas + usuarios compiladas
        foreach ([
            'sigem-cat-departamentos' => '#eff6ff',
            'sigem-cat-areas' => '#f0fdf4',
            'sigem-cat-materiales' => '#fff7ed',
            'sigem-cat-tipos' => '#f5f3ff',
            'sigem-cat-marcas' => '#fdf2f8',
            'sigem-cat-proveedores' => '#fefce8',
            'sigem-cat-unidades' => '#f0f9ff',
            'sigem-cat-salones' => '#f0fdfa',
            'sigem-cat-receptores' => '#fff1f2',
            'sigem-cat-usuarios' => '#eef2ff',
        ] as $clase => $bgHex) {
            $this->assertStringContainsString('.' . $clase, $css);
            $this->assertStringContainsString($bgHex, $css);
        }

        // Componentes consumiendo las variables dinámicas
        $this->assertStringContainsString('.sigem-config-header', $css);
        $this->assertStringContainsString('.sigem-config-breadcrumb-pill', $css);
        $this->assertStringContainsString('.sigem-badge-estado--activo', $css);
        $this->assertStringContainsString('.sigem-badge-estado--inactivo', $css);
        $this->assertStringContainsString('.sigem-empty-state', $css);
        $this->assertStringContainsString('.sigem-slideover-header', $css);
        $this->assertStringContainsString('.sigem-config-search', $css);
        $this->assertStringContainsString('var(--sigem-cat-bg)', $css);
        $this->assertStringContainsString('var(--sigem-cat-header)', $css);
        $this->assertStringContainsString('var(--sigem-cat-border)', $css);
        $this->assertStringContainsString('var(--sigem-cat-text)', $css);
    }

    public function test_cambiar_pestana_de_catalogo_cambia_clase_de_color_en_admin_y_ss(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        foreach (['departamentos', 'areas', 'materiales', 'tipos', 'marcas', 'proveedores', 'unidades', 'receptores'] as $slug) {
            $html = Livewire::test(ConfiguracionPage::class)
                ->set('tabActiva', 'catalogos')
                ->call('setCatalogo', $slug)
                ->html();

            $this->assertStringContainsString("sigem-config-page sigem-cat-{$slug}", $html);
            $this->assertStringContainsString('is-active', $html);
        }

        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        foreach (['departamentos', 'areas', 'materiales'] as $slug) {
            $htmlSs = Livewire::test(CatalogosPage::class)
                ->call('setCatalogo', $slug)
                ->html();

            $this->assertStringContainsString("sigem-config-page sigem-cat-{$slug}", $htmlSs);
            $this->assertStringContainsString('is-active', $htmlSs);
        }
    }

    public function test_admin_configuracion_muestra_breadcrumb_pill_pestanas_buscador_y_estado_vacio(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Con catálogo de departamentos vacío -> estado vacío amigable
        $htmlVacio = Livewire::test(ConfiguracionPage::class)
            ->set('tabActiva', 'catalogos')
            ->set('catalogoActivo', 'departamentos')
            ->html();

        $this->assertStringContainsString('sigem-config-header', $htmlVacio);
        $this->assertStringContainsString('⚙️ Configuración', $htmlVacio);
        $this->assertStringContainsString('catálogos)', $htmlVacio);
        $this->assertStringContainsString('sigem-config-search', $htmlVacio);
        $this->assertStringContainsString('sigem-empty-state', $htmlVacio);
        $this->assertStringContainsString('No hay departamentos registrados', $htmlVacio);
        $this->assertStringContainsString('+ Nuevo departamento', $htmlVacio);

        // Con departamentos cargados -> contador + ID secuencial #1
        Departamento::create(['nombre' => 'Ing. Sistemas Computacionales']);

        $htmlConDatos = Livewire::test(ConfiguracionPage::class)
            ->set('tabActiva', 'catalogos')
            ->set('catalogoActivo', 'departamentos')
            ->html();

        $this->assertStringContainsString('Mostrando 1 de 1 registros', $htmlConDatos);
        $this->assertStringContainsString('<span class="sigem-td-folio">#1</span>', $htmlConDatos);
    }

    public function test_usuarios_catalogo_muestra_badges_estado_activo_e_inactivo(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        User::factory()->create([
            'name' => 'Usuario Inactivo UI',
            'email' => 'inactivo.ui@tecnm.edu.mx',
            'activo' => false,
        ]);

        $html = Livewire::test(ConfiguracionPage::class)
            ->set('tabActiva', 'catalogos')
            ->set('catalogoActivo', 'usuarios')
            ->html();

        $this->assertStringContainsString('sigem-badge-estado--activo', $html);
        $this->assertStringContainsString('🟢 Activo', $html);
        $this->assertStringContainsString('sigem-badge-estado--inactivo', $html);
        $this->assertStringContainsString('🔴 Inactivo', $html);
    }

    public function test_slideover_crear_departamento_tiene_header_rico_con_icono_y_descripcion(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ConfiguracionPage::class)
            ->mountAction('crearDepartamento')
            ->assertSee('🏢 Crear departamento')
            ->assertSee('Registra un nuevo departamento en el sistema');
    }

    public function test_servicio_social_catalogos_usa_mismo_patron_visual_y_conserva_solo_lectura(): void
    {
        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        $html = Livewire::test(CatalogosPage::class)
            ->set('catalogoActivo', 'departamentos')
            ->html();

        $this->assertStringContainsString('sigem-config-page', $html);
        $this->assertStringContainsString('sigem-config-header', $html);
        $this->assertStringContainsString('sigem-config-breadcrumb-pill', $html);
        $this->assertStringContainsString('sigem-empty-state', $html);
        $this->assertStringContainsString('No hay departamentos registrados', $html);
        $this->assertStringContainsString('Solo lectura', $html);
    }
}
