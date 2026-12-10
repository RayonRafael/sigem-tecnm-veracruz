<?php

namespace Tests\Feature;

use App\Filament\Pages\ConfiguracionPage;
use App\Filament\Pages\ReportesPage;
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
use App\Support\SigemLegacyReportBuilder;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServicioSocialUserSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class ReportesUiFixesTest extends TestCase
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

    public function test_error_1_inventario_por_categoria_muestra_numeracion_secuencial(): void
    {
        $depto = Departamento::create(['nombre' => 'Sistemas UI']);
        $area = Area::create(['nombre' => 'Lab UI', 'id_departamento' => $depto->id_departamento]);
        $marca = MarcaMaterial::create(['nombre' => 'HP']);
        $unidad = UnidadMedida::create(['nombre' => 'Pieza', 'abreviatura' => 'pza']);

        foreach (['All in One', 'CPU', 'Monitor'] as $idx => $nombreTipo) {
            $tipo = TipoMaterial::create(['nombre' => $nombreTipo]);
            $mat = Material::create([
                'nombre' => "Equipo {$nombreTipo}",
                'id_tipodematerial' => $tipo->id_tipodematerial,
                'id_marca' => $marca->id_marca,
                'id_unidad' => $unidad->id_unidad,
            ]);
            Inventario::create([
                'id_producto' => $mat->id_producto,
                'id_usuario' => $this->admin->id,
                'departamento_id' => $depto->id_departamento,
                'area_id' => $area->id_area,
                'codigo' => sprintf('CAT-%03d', $idx + 1),
                'estado' => 'Disponible',
                'tipo_propiedad' => 'Propio',
                'aprobado' => true,
                'estado_registro' => 'Aprobado',
                'fecha_registro' => now(),
            ]);
        }

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $html = Livewire::test(ReportesPage::class)
            ->call('cambiarReportePrincipal', 'inventario_categoria')
            ->html();

        $this->assertStringContainsString('<th class="sigem-col-id">#</th>', $html);
        $this->assertStringContainsString('<td class="sigem-col-id"><span class="sigem-td-folio">#1</span></td>', $html);
        $this->assertStringContainsString('<td class="sigem-col-id"><span class="sigem-td-folio">#2</span></td>', $html);
        $this->assertStringContainsString('<td class="sigem-col-id"><span class="sigem-td-folio">#3</span></td>', $html);
    }

    public function test_error_2_movimientos_ss_muestra_numeracion_secuencial_y_paginada(): void
    {
        DB::table('activity_log')->delete();

        for ($i = 1; $i <= 12; $i++) {
            activity()
                ->causedBy($this->admin)
                ->event('created')
                ->log("Movimiento de prueba {$i}");
        }

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $component = Livewire::test(ReportesPage::class)
            ->call('cambiarReportePrincipal', 'movimientos_recientes');

        $htmlPag1 = $component->html();
        $this->assertStringContainsString('<th class="sigem-col-id">#</th>', $htmlPag1);
        $this->assertStringContainsString('<td class="sigem-col-id"><span class="sigem-td-folio">#1</span></td>', $htmlPag1);
        $this->assertStringContainsString('<td class="sigem-col-id"><span class="sigem-td-folio">#10</span></td>', $htmlPag1);

        $htmlPag2 = $component
            ->call('cambiarPaginaReportePrincipal', 'movimientos_recientes', 2)
            ->html();

        $this->assertStringContainsString('<td class="sigem-col-id"><span class="sigem-td-folio">#11</span></td>', $htmlPag2);
        $this->assertStringContainsString('<td class="sigem-col-id"><span class="sigem-td-folio">#12</span></td>', $htmlPag2);
    }

    public function test_error_3_movimientos_ss_traduce_acciones_de_spatie_a_espanol(): void
    {
        $this->assertSame('Creado', SigemLegacyReportBuilder::traducirEvento('created'));
        $this->assertSame('Editado', SigemLegacyReportBuilder::traducirEvento('updated'));
        $this->assertSame('Eliminado', SigemLegacyReportBuilder::traducirEvento('deleted'));
        $this->assertSame('Restaurado', SigemLegacyReportBuilder::traducirEvento('restored'));
        $this->assertSame('Eliminado definitivamente', SigemLegacyReportBuilder::traducirEvento('force_deleted'));

        DB::table('activity_log')->delete();

        foreach (['created', 'updated', 'deleted', 'restored', 'force_deleted'] as $evt) {
            activity()
                ->causedBy($this->admin)
                ->event($evt)
                ->log($evt);
        }

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $html = Livewire::test(ReportesPage::class)
            ->call('cambiarReportePrincipal', 'movimientos_recientes')
            ->html();

        $this->assertStringContainsString('>Creado</span>', $html);
        $this->assertStringContainsString('>Editado</span>', $html);
        $this->assertStringContainsString('>Eliminado</span>', $html);
        $this->assertStringContainsString('>Restaurado</span>', $html);
        $this->assertStringContainsString('>Eliminado definitivamente</span>', $html);
        $this->assertStringNotContainsString('>Created</span>', $html);
        $this->assertStringNotContainsString('>Updated</span>', $html);
        $this->assertStringNotContainsString('>Deleted</span>', $html);
        $this->assertStringNotContainsString('>Restored</span>', $html);
    }

    public function test_error_4_pestanas_nivel_1_sin_numeros_nivel_2_y_catalogos_con_numeros(): void
    {
        // Admin Reportes: Nivel 1 sin span sigem-subtab-count, Nivel 2 y pill de Principales sí conservan conteos
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $htmlAdmin = Livewire::test(ReportesPage::class)->html();

        $this->assertMatchesRegularExpression('/<div class="sigem-subtabs-bar sigem-level1-tabs"[^>]*>.*?<\/div>/s', $htmlAdmin);
        preg_match('/<div class="sigem-subtabs-bar sigem-level1-tabs"[^>]*>(.*?)<\/div>/s', $htmlAdmin, $mLevel1Admin);
        $this->assertNotEmpty($mLevel1Admin[1] ?? '');
        $this->assertStringNotContainsString('sigem-subtab-count', $mLevel1Admin[1]);
        $this->assertStringContainsString('Reportes Principales', $mLevel1Admin[1]);
        $this->assertStringContainsString('Formatos PDF', $mLevel1Admin[1]);
        $this->assertStringContainsString('Inventario', $mLevel1Admin[1]);
        $this->assertStringContainsString('Gráficas', $mLevel1Admin[1]);

        // Nivel 2 de Principales conserva contadores y pill "(5 de 6 visibles SS)" (movimientos_recientes solo Admin por SF-01)
        $this->assertStringContainsString('(5 de 6 visibles SS)', $htmlAdmin);
        preg_match('/<div class="sigem-subtabs-bar sigem-level2-tabs[^"]*"[^>]*>(.*?)<\/div>/s', $htmlAdmin, $mLevel2Admin);
        $this->assertNotEmpty($mLevel2Admin[1] ?? '');
        $this->assertStringContainsString('sigem-subtab-count', $mLevel2Admin[1]);

        // Servicio Social Reportes: Nivel 1 tampoco muestra números
        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        $htmlSs = Livewire::test(SSReportesPage::class)->html();
        preg_match('/<div class="sigem-subtabs-bar sigem-level1-tabs"[^>]*>(.*?)<\/div>/s', $htmlSs, $mLevel1Ss);
        $this->assertNotEmpty($mLevel1Ss[1] ?? '');
        $this->assertStringNotContainsString('sigem-subtab-count', $mLevel1Ss[1]);

        // Catálogos en Configuración conserva intactos sus contadores (<b>N</b>)
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Departamento::create(['nombre' => 'Depto Conteo Intacto']);

        $htmlConfig = Livewire::test(ConfiguracionPage::class)->html();
        $this->assertStringContainsString('sigem-cat-tab', $htmlConfig);
        $this->assertStringContainsString('<b>1</b>', $htmlConfig);
    }

    public function test_solicitudes_material_cero_registros_muestra_conteo_cero_y_estado_vacio(): void
    {
        DB::table('solicitud')->delete();

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $datos = SigemLegacyReportBuilder::generar('solicitudes_tipo_estado');
        $this->assertIsArray($datos);
        $this->assertCount(0, $datos['rows']);

        $html = Livewire::test(ReportesPage::class)
            ->call('cambiarReportePrincipal', 'solicitudes_tipo_estado')
            ->html();

        $this->assertStringContainsString('title="Solicitudes de material (0)"', $html);
        $this->assertStringNotContainsString('title="Solicitudes de material (3)"', $html);
        $this->assertStringContainsString('· 0 solicitudes', $html);
        $this->assertStringContainsString('No hay solicitudes de material', $html);
        $this->assertStringContainsString('Mostrando 0 de 0 registros', $html);
    }

    public function test_solicitudes_material_conteo_pestana_coincide_exactamente_con_filas_del_reporte(): void
    {
        DB::table('solicitud')->delete();

        $depto = Departamento::create(['nombre' => 'Depto Solic']);
        $area = Area::create(['nombre' => 'Area Solic', 'id_departamento' => $depto->id_departamento]);
        $receptor = Receptor::create([
            'nombre' => 'Ana',
            'apellido_paterno' => 'Gómez',
            'apellido_materno' => 'Ruiz',
            'id_area' => $area->id_area,
        ]);

        // 1 registro (1 tipo): pestaña dice (1) y tabla muestra 1 fila
        Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Permanente',
            'estado' => 'Pendiente',
            'fecha_solicitud' => now(),
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $html1 = Livewire::test(ReportesPage::class)
            ->call('cambiarReportePrincipal', 'solicitudes_tipo_estado')
            ->html();

        $this->assertStringContainsString('title="Solicitudes de material (1)"', $html1);
        $this->assertStringContainsString('· 1 solicitudes', $html1);
        $this->assertStringContainsString('Mostrando 1 de 1 registro', $html1);
        $this->assertStringContainsString('<strong>Asignación Permanente</strong>', $html1);
        $this->assertStringNotContainsString('<strong>Asignación Temporal</strong>', $html1);

        // Agregar otros 2 tipos -> 3 registros en 3 filas: pestaña dice (3) y reporte muestra 3 filas
        Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Temporal',
            'estado' => 'Autorizado',
            'fecha_solicitud' => now(),
        ]);
        Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $receptor->id_receptor,
            'tipo_movimiento' => 'Renta Externa',
            'estado' => 'Rechazado',
            'fecha_solicitud' => now(),
        ]);

        $datos3 = SigemLegacyReportBuilder::generar('solicitudes_tipo_estado');
        $this->assertCount(3, $datos3['rows']);

        $html3 = Livewire::test(ReportesPage::class)
            ->call('cambiarReportePrincipal', 'solicitudes_tipo_estado')
            ->html();

        $this->assertStringContainsString('title="Solicitudes de material (3)"', $html3);
        $this->assertStringContainsString('· 3 solicitudes', $html3);
        $this->assertStringContainsString('Mostrando 3 de 3 registros', $html3);
        $this->assertStringContainsString('<strong>Asignación Permanente</strong>', $html3);
        $this->assertStringContainsString('<strong>Asignación Temporal</strong>', $html3);
        $this->assertStringContainsString('<strong>Renta Externa</strong>', $html3);
    }
}
