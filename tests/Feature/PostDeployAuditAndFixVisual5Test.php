<?php

namespace Tests\Feature;

use App\Enums\EstadoInventario;
use App\Enums\RoleEnum;
use App\Filament\Pages\ConfiguracionPage;
use App\Filament\ServicioSocial\Pages\CatalogosPage;
use App\Filament\ServicioSocial\Pages\Dashboard as SSDashboard;
use App\Filament\ServicioSocial\Pages\ReportesPage as SSReportesPage;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\Inventario;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Receptor;
use App\Models\Solicitud;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\InventarioDashboardQuery;
use App\Support\IndividualSearchHelper;
use App\Support\SigemReportExporter;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServicioSocialUserSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

class PostDeployAuditAndFixVisual5Test extends TestCase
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

    public function test_sec_c1_servicio_social_no_puede_exportar_ni_consultar_reportes_solo_admin_ni_ocultos_via_livewire(): void
    {
        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        Cache::forever('sigem_reportes_visibilidad_ss', [
            'inventario_general' => false,
            'inventario_categoria' => false,
        ]);

        // Reporte solo-admin bloqueado en exportacion Livewire
        Livewire::test(SSReportesPage::class)
            ->call('exportarNuevoReporte', 'historico_actividad_usuario', 'csv')
            ->assertForbidden();

        // Reporte marcado como oculto bloqueado en exportacion Livewire
        Livewire::test(SSReportesPage::class)
            ->call('exportarNuevoReporte', 'inventario_general', 'csv')
            ->assertForbidden();

        Livewire::test(SSReportesPage::class)
            ->call('exportarReporte', 'inventario_categoria', 'csv')
            ->assertForbidden();

        // getDatosNuevoReporte y getDatosReporte devuelven null para reportes restringidos
        $page = new SSReportesPage();
        $this->assertNull($page->getDatosNuevoReporte('historico_actividad_usuario'));
        $this->assertNull($page->getDatosNuevoReporte('rentas_gasto_mensual'));
        $this->assertNull($page->getDatosNuevoReporte('inventario_general'));
        $this->assertNull($page->getDatosReporte('inventario_categoria'));
    }

    public function test_sec_c3_admin_secundario_no_puede_autoeliminarse_en_configuracion(): void
    {
        $admin2 = User::create([
            'name' => 'Admin Secundario',
            'email' => 'admin2@tecnm.edu.mx',
            'password' => bcrypt('Secret1234!'),
            'tipo_usuario' => RoleEnum::ADMIN->value,
            'activo' => true,
        ]);
        $admin2->assignRole(RoleEnum::ADMIN->value);

        $this->actingAs($admin2);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // No debe aparecer el boton de eliminar para si mismo en el listado
        $datos = \App\Services\ConfigCatalogosService::getDatosCatalogoActivo('usuarios');
        $filaAdmin2 = collect($datos['rows'])->first(fn ($row) => str_contains((string) ($row[2] ?? ''), 'admin2@tecnm.edu.mx'));
        $this->assertNotNull($filaAdmin2);
        $this->assertStringNotContainsString('eliminarUsuario', (string) ($filaAdmin2[6] ?? ''));

        // Y el usuario debe seguir existiendo aun si se intenta montar la accion directamente
        Livewire::test(ConfiguracionPage::class)
            ->mountAction('eliminarUsuario', ['record' => $admin2->id]);

        $this->assertDatabaseHas('users', ['id' => $admin2->id]);
    }

    public function test_func_c1_paginacion_catalogos_supera_25_registros_en_admin_y_ss(): void
    {
        for ($i = 1; $i <= 32; $i++) {
            Departamento::create(['nombre' => sprintf('Depto Paginacion %02d', $i)]);
        }

        // Admin: perPage = 50 muestra los 32 registros (antes topeaba en 25)
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ConfiguracionPage::class)
            ->set('tabActiva', 'catalogos')
            ->set('catalogoActivo', 'departamentos')
            ->set('perPage', 50)
            ->assertSee('Se muestran de 1 a 32 de 32 registros', false)
            ->assertSee('Depto Paginacion 32', false);

        // Servicio Social: perPage = 50 muestra los 32 registros
        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        Livewire::test(CatalogosPage::class)
            ->set('catalogoActivo', 'departamentos')
            ->set('perPage', 50)
            ->assertSee('Se muestran de 1 a 32 de 32 registros', false)
            ->assertSee('Depto Paginacion 32', false);
    }

    public function test_func_c2_dashboard_query_no_genera_ambiguedad_sql_al_ordenar_y_buscar_modelo(): void
    {
        $depto = Departamento::create(['nombre' => 'Sistemas']);
        $area = Area::create(['nombre' => 'Lab Redes', 'id_departamento' => $depto->id_departamento]);
        $tipo = TipoMaterial::create(['nombre' => 'Switch']);
        $marca = MarcaMaterial::create(['nombre' => 'Cisco']);
        $unidad = UnidadMedida::create(['nombre' => 'Pieza', 'abreviatura' => 'pza']);
        $material = Material::create([
            'nombre' => 'Catalyst 2960',
            'modelo' => 'WS-C2960',
            'id_tipodematerial' => $tipo->id_tipodematerial,
            'id_marca' => $marca->id_marca,
            'id_unidad' => $unidad->id_unidad,
        ]);

        Inventario::create([
            'id_producto' => $material->id_producto,
            'id_usuario' => $this->admin->id,
            'departamento_id' => $depto->id_departamento,
            'area_id' => $area->id_area,
            'codigo' => 'SW-001',
            'modelo' => 'WS-C2960X',
            'estado' => EstadoInventario::Disponible->value,
            'aprobado' => true,
            'estado_registro' => 'Aprobado',
            'fecha_registro' => now(),
        ]);

        $resultados = InventarioDashboardQuery::obtenerQuery(
            ['equipo' => 'WS-C2960X', 'busqueda' => 'WS-C2960X'],
            'equipo',
            'asc'
        )->get();

        $this->assertCount(1, $resultados);
        $this->assertSame('SW-001', $resultados->first()->codigo);
    }

    public function test_func_c3_kpi_solicitudes_autorizadas_en_dashboard_ss_cuenta_estado_autorizado(): void
    {
        $depto = Departamento::create(['nombre' => 'Electrónica']);
        $area = Area::create(['nombre' => 'Lab Control', 'id_departamento' => $depto->id_departamento]);
        $receptor = Receptor::create([
            'nombre' => 'Carlos',
            'apellido_paterno' => 'Pérez',
            'apellido_materno' => 'López',
            'id_area' => $area->id_area,
        ]);

        Solicitud::create([
            'id_usuario' => $this->ssUser->id,
            'id_receptor' => $receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Temporal',
            'estado' => 'Autorizado',
            'fecha_solicitud' => now(),
        ]);

        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        $dashboard = new SSDashboard();
        $reflection = new \ReflectionMethod($dashboard, 'obtenerEstadisticasServicioSocial');
        $reflection->setAccessible(true);
        $stats = $reflection->invoke($dashboard);

        $this->assertSame(1, $stats['solicitudesAutorizadas']);
    }

    public function test_func_c4_individual_search_helper_carga_categorias_desde_tipo_material(): void
    {
        TipoMaterial::create(['nombre' => 'Proyector']);
        TipoMaterial::create(['nombre' => 'Laptop']);

        $options = IndividualSearchHelper::getOptionsForColumn('categoria', Inventario::class);

        $this->assertIsArray($options);
        $this->assertArrayHasKey('Proyector', $options);
        $this->assertArrayHasKey('Laptop', $options);
    }

    public function test_csv_sanitizer_bloquea_espacios_iniciales_y_saltos_de_linea(): void
    {
        $this->assertSame("' =SUM(A1:A2)", SigemReportExporter::sanitizeCsvCell(' =SUM(A1:A2)'));
        $this->assertSame("'\n=CMD|'/C calc'!A0", SigemReportExporter::sanitizeCsvCell("\n=CMD|'/C calc'!A0"));
        $this->assertSame('Valor normal', SigemReportExporter::sanitizeCsvCell('Valor normal'));
    }

    public function test_css_wcag_tablet_scroll_y_fix_visual_5_bordes_sidebar_topbar(): void
    {
        $css = file_get_contents(public_path('css/sigem-theme.css'));
        $this->assertNotFalse($css);

        // WCAG AA: encabezados de tabla con #475569 y IDs con #64748b (sin #94a3b8 en thead)
        $this->assertStringContainsString('color:#475569 !important', $css);
        $this->assertStringContainsString('color:#64748b !important', $css);

        // WCAG AA: placeholders del Dashboard incluidos con opacity 1
        $this->assertStringContainsString('.sigem-dash-filter-input::placeholder', $css);
        $this->assertStringContainsString('font-weight:500 !important;opacity:1 !important', $css);

        // CSS-C3: overflow:visible de sidebar restringido a desktop (>=1024px) para no romper scroll en tablet
        $this->assertStringContainsString('@media(min-width: 1024px){.fi-sidebar,aside.fi-sidebar', $css);

        // Fix Visual 5 (Opción C): Sidebar y Topbar con borde 1px sutil teñido del módulo y sin doble border-bottom en nav
        $this->assertStringContainsString('.fi-topbar nav{height:50px !important;min-height:50px !important;border-bottom:none !important;box-shadow:none !important}', $css);
        $this->assertStringContainsString('border-right:1px solid var(--sm-border-row, var(--sc-border-row, #f0f0f0)) !important', $css);
        $this->assertStringContainsString('border-bottom:1px solid var(--sm-border-row, var(--sc-border-row, #f0f0f0)) !important', $css);
    }
}
