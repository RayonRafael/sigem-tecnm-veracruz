<?php

namespace Tests\Feature;

use App\Enums\RoleEnum;
use App\Filament\Pages\ConfiguracionPage;
use App\Filament\Pages\ReportesPage;
use App\Filament\ServicioSocial\Pages\CatalogosPage;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\Inventario;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Support\SigemLegacyReportBuilder;
use App\Support\SigemReportExporter;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FixCatalogosPrincipalesPestanasTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $ssUser;

    protected function setUp(): void
    {
        parent::setUp();

        $permAdmin = Permission::firstOrCreate(['name' => RoleEnum::PERM_ACCESS_ADMIN, 'guard_name' => 'web']);
        $roleAdmin = Role::firstOrCreate(['name' => RoleEnum::ADMIN->value, 'guard_name' => 'web']);
        $roleAdmin->givePermissionTo($permAdmin);

        $permSs = Permission::firstOrCreate(['name' => RoleEnum::PERM_ACCESS_SERVICIO, 'guard_name' => 'web']);
        $roleSs = Role::firstOrCreate(['name' => RoleEnum::SERVICIO_SOCIAL->value, 'guard_name' => 'web']);
        $roleSs->givePermissionTo($permSs);

        $this->admin = User::factory()->create([
            'name' => 'Admin FixUI',
            'tipo_usuario' => RoleEnum::ADMIN->value,
            'activo' => true,
        ]);
        $this->admin->assignRole($roleAdmin);

        $this->ssUser = User::factory()->create([
            'name' => 'SS FixUI',
            'activo' => true,
        ]);
        $this->ssUser->assignRole($roleSs);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        SigemReportExporter::clearCache();
    }

    public function test_catalogos_admin_y_ss_muestran_ids_secuenciales_sin_saltos_tidb_y_mantienen_acciones_con_id_real(): void
    {
        // Insertar departamentos con IDs TiDB con saltos grandes
        DB::table('departamento')->insert([
            ['id_departamento' => 150002, 'nombre' => 'Arquitectura', 'created_at' => now(), 'updated_at' => now()],
            ['id_departamento' => 30002, 'nombre' => 'Bioquímica', 'created_at' => now(), 'updated_at' => now()],
            ['id_departamento' => 150012, 'nombre' => 'Sistemas', 'created_at' => now(), 'updated_at' => now()],
        ]);

        // 1. Panel Admin -> ConfiguracionPage (catálogo departamentos)
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $htmlAdmin = Livewire::test(ConfiguracionPage::class)
            ->set('tabActiva', 'catalogos')
            ->set('catalogoActivo', 'departamentos')
            ->html();

        // Debe mostrar #1, #2, #3 secuenciales en la columna ID
        $this->assertStringContainsString('<span class="sigem-td-folio">#1</span>', $htmlAdmin);
        $this->assertStringContainsString('<span class="sigem-td-folio">#2</span>', $htmlAdmin);
        $this->assertStringContainsString('<span class="sigem-td-folio">#3</span>', $htmlAdmin);

        // NO debe mostrar IDs TiDB en la celda visible
        $this->assertStringNotContainsString('>#150002<', $htmlAdmin);
        $this->assertStringNotContainsString('>#30002<', $htmlAdmin);
        $this->assertStringNotContainsString('>#150012<', $htmlAdmin);

        // Las acciones de editar/eliminar SÍ conservan el ID real de BD
        $this->assertStringContainsString('150002', $htmlAdmin);
        $this->assertStringContainsString('30002', $htmlAdmin);

        // Al buscar/filtrar se renumera desde #1
        $htmlAdminFiltrado = Livewire::test(ConfiguracionPage::class)
            ->set('tabActiva', 'catalogos')
            ->set('catalogoActivo', 'departamentos')
            ->set('catalogoSearch', 'Sistemas')
            ->html();

        $this->assertStringContainsString('<span class="sigem-td-folio">#1</span>', $htmlAdminFiltrado);
        $this->assertStringNotContainsString('<span class="sigem-td-folio">#2</span>', $htmlAdminFiltrado);
        $this->assertStringNotContainsString('>#150012<', $htmlAdminFiltrado);

        // 2. Panel Servicio Social -> CatalogosPage (solo lectura)
        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        $htmlSs = Livewire::test(CatalogosPage::class)
            ->set('catalogoActivo', 'departamentos')
            ->html();

        $this->assertStringContainsString('<span class="sigem-td-folio">#1</span>', $htmlSs);
        $this->assertStringContainsString('<span class="sigem-td-folio">#2</span>', $htmlSs);
        $this->assertStringContainsString('<span class="sigem-td-folio">#3</span>', $htmlSs);
        $this->assertStringNotContainsString('>#150002<', $htmlSs);
        $this->assertStringNotContainsString('>#30002<', $htmlSs);
        $this->assertStringNotContainsString('>#150012<', $htmlSs);
    }

    public function test_reportes_principales_muestran_resumen_inline_y_descripcion_en_los_6_acordeones(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $depto = Departamento::create(['nombre' => 'Sistemas Principales']);
        $area = Area::create(['nombre' => 'Centro de Cómputo', 'id_departamento' => $depto->id_departamento]);
        $unidad = UnidadMedida::create(['nombre' => 'Pieza']);
        $marca = MarcaMaterial::create(['nombre' => 'Dell']);
        $tipo1 = TipoMaterial::create(['nombre' => 'CPU']);
        $tipo2 = TipoMaterial::create(['nombre' => 'Monitor']);
        $mat1 = Material::create([
            'nombre' => 'OptiPlex',
            'id_unidad' => $unidad->id_unidad,
            'id_marca' => $marca->id_marca,
            'id_tipodematerial' => $tipo1->id_tipodematerial,
            'requiere_control_individual' => true,
        ]);
        $mat2 = Material::create([
            'nombre' => 'Dell P2422H',
            'id_unidad' => $unidad->id_unidad,
            'id_marca' => $marca->id_marca,
            'id_tipodematerial' => $tipo2->id_tipodematerial,
            'requiere_control_individual' => true,
        ]);

        for ($i = 1; $i <= 3; $i++) {
            Inventario::create([
                'num_serie' => "SN-PRIN-{$i}",
                'codigo' => "COD-PRIN-{$i}",
                'id_producto' => $i <= 2 ? $mat1->id_producto : $mat2->id_producto,
                'id_usuario' => $this->admin->id,
                'departamento_id' => $depto->id_departamento,
                'area_id' => $area->id_area,
                'estado' => 'Disponible',
                'estado_registro' => 'Aprobado',
                'tipo_propiedad' => 'Propio',
                'fecha_registro' => now(),
            ]);
        }

        // Verificar metadata en SigemLegacyReportBuilder
        $repCat = SigemLegacyReportBuilder::generar('inventario_categoria');
        $this->assertSame('· 2 categorías · 3 equipos', $repCat['resumen_inline']);
        $this->assertSame('Concentrado de equipos agrupados por categoría (CPU, Monitores, RAM, etc.)', $repCat['descripcion_corta']);

        $component = Livewire::test(ReportesPage::class)
            ->assertSet('pestanaPrincipal', 'principales')
            ->assertSet('reportePrincipalActivo', 'inventario_categoria');

        $html = $component->html();

        // Barra horizontal de 6 pestañas con nombres descriptivos y badges (sin acordeón vertical)
        $this->assertStringContainsString('sigem-principales-tabs', $html);
        $this->assertStringContainsString('sigem-subtab-btn', $html);
        $this->assertStringContainsString('sigem-principal-panel', $html);
        $this->assertStringNotContainsString('sigem-rep-accordion', $html);

        // Los 6 nombres descriptivos + badges en las pestañas
        $this->assertStringContainsString('📦 Inventario por categoría', $html);
        $this->assertStringContainsString('🏢 Distribución por área', $html);
        $this->assertStringContainsString('🔧 Equipos en mantenimiento', $html);
        $this->assertStringContainsString('⚠️ Solicitudes de baja', $html);
        $this->assertStringContainsString('📋 Solicitudes de material', $html);
        $this->assertStringContainsString('📊 Movimientos Servicio Social', $html);
        $this->assertStringContainsString('(2)', $html);
        $this->assertStringContainsString('(1)', $html);

        // Pestaña inicial (Inventario por categoría): título + resumen inline + descripción + controles + tabla
        $this->assertStringContainsString('· 2 categorías · 3 equipos', $html);
        $this->assertStringContainsString('Concentrado de equipos agrupados por categoría (CPU, Monitores, RAM, etc.)', $html);
        // Solo 1 reporte visible a la vez
        $this->assertStringNotContainsString('Distribución física de activos por área y estatus de operación', $html);

        // Verificar cambio a cada una de las demás 5 pestañas horizontales
        $verificaciones = [
            'equipos_area' => ['· 1 áreas · 3 equipos', 'Distribución física de activos por área y estatus de operación'],
            'equipos_mantenimiento' => ['· 0 equipos', 'Equipos actualmente en proceso de reparación o revisión técnica'],
            'equipos_baja_danados' => ['· 0 equipos', 'Equipos con solicitud de baja pendiente de autorización'],
            'solicitudes_tipo_estado' => ['· 0 solicitudes', 'Solicitudes de material y autorizaciones de mantenimiento del Centro'],
            'movimientos_recientes' => ['movimientos', 'Registro de movimientos realizados por Servicio Social (cambios de área, asignaciones, etc.)'],
        ];

        foreach ($verificaciones as $repId => [$resumenEsperado, $descEsperada]) {
            $htmlTab = $component
                ->call('cambiarReportePrincipal', $repId)
                ->assertSet('reportePrincipalActivo', $repId)
                ->html();

            $this->assertStringContainsString($resumenEsperado, $htmlTab);
            $this->assertStringContainsString($descEsperada, $htmlTab);
            if (in_array($repId, \App\Services\ConfigPreferenciasService::REPORTES_SOLO_ADMIN, true)) {
                $this->assertStringContainsString('Solo Administrador', $htmlTab);
            } else {
                $this->assertStringContainsString('Visible para Servicio Social', $htmlTab);
            }
            $this->assertStringContainsString('↓ Excel', $htmlTab);
            $this->assertStringContainsString('↓ CSV', $htmlTab);
        }
    }

    public function test_subpestanas_nuevos_reportes_tienen_graficas_al_final_inventario_inicial_y_deeplink_activo(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $page = new ReportesPage();
        $tabs = $page->getSubpestanasUi();

        // Orden exacto: Inventario -> Estadísticas -> Mantenimiento -> Rentas -> Histórico -> Gráficas
        $this->assertSame(
            ['inventario', 'estadisticas', 'mantenimiento', 'rentas', 'historico', 'graficas'],
            array_keys($tabs)
        );

        // Badges / conteos exactos: (3) (3) (4) (4) (3) (12)
        $this->assertSame(3, $tabs['inventario']['count']);
        $this->assertSame(3, $tabs['estadisticas']['count']);
        $this->assertSame(4, $tabs['mantenimiento']['count']);
        $this->assertSame(4, $tabs['rentas']['count']);
        $this->assertSame(3, $tabs['historico']['count']);
        $this->assertSame(12, $tabs['graficas']['count']);

        // Pestaña inicial de secciones al usar alias legacy 'nuevos' = inventario
        $component = Livewire::test(ReportesPage::class)
            ->call('cambiarPestanaPrincipal', 'nuevos')
            ->assertSet('pestanaPrincipal', 'inventario')
            ->assertSet('subpestanaReportes', 'inventario');

        $html = $component->html();

        // Orden visual en el DOM de la barra de 8 pestañas Nivel 1
        $posInv = strpos($html, 'sigem-main-tab-inventario');
        $posEst = strpos($html, 'sigem-main-tab-estadisticas');
        $posMant = strpos($html, 'sigem-main-tab-mantenimiento');
        $posRent = strpos($html, 'sigem-main-tab-rentas');
        $posHist = strpos($html, 'sigem-main-tab-historico');
        $posGraf = strpos($html, 'sigem-main-tab-graficas');

        $this->assertNotFalse($posInv);
        $this->assertNotFalse($posGraf);
        $this->assertTrue($posInv < $posEst && $posEst < $posMant && $posMant < $posRent && $posRent < $posHist && $posHist < $posGraf);

        // Deep-link ?pestana=nuevos&subpestana=graficas sigue funcionando
        $response = $this->get('/admin/reportes?pestana=nuevos&subpestana=graficas');
        $response->assertOk();
        $response->assertSee('Equipos por departamento');
    }
}
