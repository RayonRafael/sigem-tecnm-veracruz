<?php

namespace Tests\Feature;

use App\Filament\Pages\ConfiguracionPage;
use App\Filament\Pages\Dashboard as AdminDashboard;
use App\Filament\Pages\ReportesPage;
use App\Filament\Resources\DepartamentoResource\Pages\ListDepartamentos;
use App\Filament\Resources\InventarioResource\Pages\ListInventarios;
use App\Filament\Resources\MantenimientoResource\Pages\ListMantenimientos;
use App\Filament\Resources\SolicitudResource\Pages\ListSolicituds;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Filament\ServicioSocial\Pages\Dashboard as SSDashboard;
use App\Filament\ServicioSocial\Resources\InventarioResource\Pages\ListInventarios as SSListInventarios;
use App\Filament\ServicioSocial\Resources\MantenimientoResource\Pages\ListMantenimientos as SSListMantenimientos;
use App\Filament\ServicioSocial\Resources\SolicitudResource\Pages\ListSolicituds as SSListSolicituds;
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
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServicioSocialUserSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class NumeracionUniversalTablasTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $ssUser;
    protected Departamento $depto;
    protected Area $area;
    protected Material $material;
    protected Receptor $receptor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AdminUserSeeder::class);
        $this->seed(ServicioSocialUserSeeder::class);

        $this->admin = User::where('email', 'admin@tecnm.edu.mx')->firstOrFail();
        $this->ssUser = User::where('email', 'servicio@tecnm.edu.mx')->firstOrFail();

        $this->depto = Departamento::create(['nombre' => 'Depto Numeración']);
        $this->area = Area::create([
            'nombre' => 'Lab Numeración',
            'id_departamento' => $this->depto->id_departamento,
        ]);
        $unidad = UnidadMedida::create(['nombre' => 'Pieza', 'abreviatura' => 'pza']);
        $tipo = TipoMaterial::create(['nombre' => 'CPU']);
        $marca = MarcaMaterial::create(['nombre' => 'Dell']);
        $this->material = Material::create([
            'nombre' => 'OptiPlex 7090',
            'id_tipodematerial' => $tipo->id_tipodematerial,
            'id_marca' => $marca->id_marca,
            'id_unidad' => $unidad->id_unidad,
        ]);
        $this->receptor = Receptor::create([
            'nombre' => 'Carlos',
            'apellido_paterno' => 'Mendoza',
            'apellido_materno' => 'Ruiz',
            'id_area' => $this->area->id_area,
        ]);
    }

    protected function crearEquipo(array $overrides = []): Inventario
    {
        static $seq = 1;
        $n = $seq++;

        return Inventario::create(array_merge([
            'id_producto' => $this->material->id_producto,
            'id_usuario' => $this->admin->id,
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
            'codigo' => sprintf('NUM-%04d', $n),
            'num_serie' => sprintf('SN-NUM-%04d', $n),
            'estado' => 'Disponible',
            'tipo_propiedad' => 'Propio',
            'aprobado' => true,
            'estado_registro' => 'Aprobado',
            'fecha_registro' => now(),
        ], $overrides));
    }

    public function test_dashboard_admin_y_ss_muestran_columna_numeral_y_continuan_en_pagina_2(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->crearEquipo();
        }

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $component = Livewire::test(AdminDashboard::class);
        $htmlP1 = $component->html();

        $this->assertStringContainsString('<th class="sigem-col-id"', $htmlP1);
        $this->assertStringContainsString('<span class="sigem-td-folio">#1</span>', $htmlP1);
        $this->assertStringContainsString('<span class="sigem-td-folio">#10</span>', $htmlP1);
        $this->assertStringNotContainsString('<span class="sigem-td-folio">#11</span>', $htmlP1);

        $htmlP2 = $component->call('nextPage')->html();
        $this->assertStringContainsString('<span class="sigem-td-folio">#11</span>', $htmlP2);
        $this->assertStringContainsString('<span class="sigem-td-folio">#12</span>', $htmlP2);

        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        $htmlSS = Livewire::test(SSDashboard::class)->html();
        $this->assertStringContainsString('<th class="sigem-col-id"', $htmlSS);
        $this->assertStringContainsString('<span class="sigem-td-folio">#1</span>', $htmlSS);
    }

    public function test_reportes_principales_los_6_reportes_muestran_columna_numeral_y_paginacion(): void
    {
        // Crear 12 áreas con equipos para probar paginación en equipos_area
        for ($i = 1; $i <= 12; $i++) {
            $areaExtra = Area::create([
                'nombre' => sprintf('Área Num %02d', $i),
                'id_departamento' => $this->depto->id_departamento,
            ]);
            $this->crearEquipo([
                'area_id' => $areaExtra->id_area,
                'estado' => $i === 1 ? 'En mantenimiento' : ($i === 2 ? 'Solicitud de baja' : 'Disponible'),
            ]);
        }

        // Equipo en mantenimiento y otro en solicitud de baja
        $eqMant = $this->crearEquipo(['estado' => 'En mantenimiento']);
        Mantenimiento::create([
            'id_inventario' => $eqMant->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_mantenimiento' => 'Correctivo',
            'estado' => 'En proceso',
            'nombre_tecnico' => 'Técnico Num',
            'fecha_solicitud' => now(),
            'descripcion_problema' => 'Falla de prueba',
        ]);

        // Solicitudes para solicitudes_tipo_estado
        Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Permanente',
            'estado' => 'Pendiente',
            'fecha_solicitud' => now(),
        ]);

        // Actividad reciente para movimientos_recientes
        Activity::create([
            'log_name' => 'default',
            'description' => 'created',
            'event' => 'created',
            'subject_type' => Inventario::class,
            'subject_id' => $eqMant->id_inventario,
            'causer_type' => User::class,
            'causer_id' => $this->admin->id,
            'properties' => ['attributes' => ['codigo' => $eqMant->codigo]],
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $reportes = [
            'inventario_categoria',
            'equipos_area',
            'equipos_mantenimiento',
            'equipos_baja_danados',
            'solicitudes_tipo_estado',
            'movimientos_recientes',
        ];

        foreach ($reportes as $repId) {
            $html = Livewire::test(ReportesPage::class)
                ->call('cambiarReportePrincipal', $repId)
                ->html();

            $this->assertStringContainsString('<th class="sigem-col-id">#</th>', $html, "Falta header # en {$repId}");
            $this->assertStringContainsString('<td class="sigem-col-id"><span class="sigem-td-folio">#1</span></td>', $html, "Falta #1 en {$repId}");
        }

        // Verificar continuidad en página 2 de equipos_area (#11, #12)
        $htmlP2 = Livewire::test(ReportesPage::class)
            ->call('cambiarReportePrincipal', 'equipos_area')
            ->call('cambiarPaginaReportePrincipal', 'equipos_area', 2)
            ->html();

        $this->assertStringContainsString('<td class="sigem-col-id"><span class="sigem-td-folio">#11</span></td>', $htmlP2);
        $this->assertStringContainsString('<td class="sigem-col-id"><span class="sigem-td-folio">#12</span></td>', $htmlP2);
    }

    public function test_reportes_formatos_pdf_las_6_tablas_muestran_columna_numeral(): void
    {
        $eq1 = $this->crearEquipo(['estado' => 'Asignado', 'receptor_id' => $this->receptor->id_receptor]);
        $eq2 = $this->crearEquipo(['estado' => 'Solicitud de baja']);
        $eq3 = $this->crearEquipo(['estado' => 'Cambio de área']);

        Mantenimiento::create([
            'id_inventario' => $eq1->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_mantenimiento' => 'Preventivo',
            'estado' => 'Completado',
            'nombre_tecnico' => 'Técnico PDF',
            'fecha_solicitud' => now(),
            'descripcion_problema' => 'Revisión periódica',
        ]);

        Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Permanente',
            'estado' => 'Autorizado',
            'fecha_solicitud' => now(),
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $pestanas = ['entrega', 'orden_trabajo', 'lista_verificacion', 'baja', 'cambio_area', 'filtrar'];

        foreach ($pestanas as $pestana) {
            $html = Livewire::test(ReportesPage::class)
                ->call('cambiarPestanaPrincipal', 'formatos')
                ->call('cambiarPestanaFormato', $pestana)
                ->html();

            $this->assertStringContainsString('<th class="sigem-col-id">#</th>', $html, "Falta header # en formato {$pestana}");
        }

        // En entrega, orden_trabajo, baja, cambio_area y filtrar debe renderizarse #1
        foreach (['entrega', 'orden_trabajo', 'baja', 'cambio_area', 'filtrar'] as $pestanaConDatos) {
            $html = Livewire::test(ReportesPage::class)
                ->call('cambiarPestanaPrincipal', 'formatos')
                ->call('cambiarPestanaFormato', $pestanaConDatos)
                ->html();

            $this->assertStringContainsString('<td class="sigem-col-id"><span class="sigem-td-folio">#1</span></td>', $html, "Falta #1 en formato {$pestanaConDatos}");
        }
    }

    public function test_configuracion_bitacora_muestra_columna_numeral(): void
    {
        DB::table('activity_log')->delete();

        for ($i = 1; $i <= 3; $i++) {
            Activity::create([
                'log_name' => 'default',
                'description' => "Evento prueba {$i}",
                'event' => 'updated',
                'causer_type' => User::class,
                'causer_id' => $this->admin->id,
                'properties' => [],
            ]);
        }

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $html = Livewire::test(ConfiguracionPage::class)
            ->set('tabActiva', 'bitacora')
            ->html();

        $this->assertStringContainsString('<th class="sigem-col-id">#</th>', $html);
        $this->assertStringContainsString('<td class="sigem-col-id"><span class="sigem-td-folio">#1</span></td>', $html);
        $this->assertStringContainsString('<td class="sigem-col-id"><span class="sigem-td-folio">#2</span></td>', $html);
        $this->assertStringContainsString('<td class="sigem-col-id"><span class="sigem-td-folio">#3</span></td>', $html);
    }

    public function test_filament_inventario_admin_y_ss_muestran_columna_numeral_y_paginacion(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->crearEquipo();
        }

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $component = Livewire::test(ListInventarios::class)
            ->assertTableColumnExists('sigem_row_num');

        $htmlP1 = $component->html();
        $this->assertStringContainsString('<span class="sigem-td-folio">#1</span>', $htmlP1);
        $this->assertStringContainsString('<span class="sigem-td-folio">#10</span>', $htmlP1);

        $htmlP2 = $component->call('gotoPage', 2)->html();
        $this->assertStringContainsString('<span class="sigem-td-folio">#11</span>', $htmlP2);
        $this->assertStringContainsString('<span class="sigem-td-folio">#12</span>', $htmlP2);

        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        $htmlSS = Livewire::test(SSListInventarios::class)
            ->assertTableColumnExists('sigem_row_num')
            ->html();
        $this->assertStringContainsString('<span class="sigem-td-folio">#1</span>', $htmlSS);
    }

    public function test_filament_solicitudes_y_mantenimientos_muestran_columna_numeral(): void
    {
        $eq = $this->crearEquipo();

        for ($i = 1; $i <= 3; $i++) {
            Solicitud::create([
                'id_usuario' => $this->ssUser->id,
                'id_receptor' => $this->receptor->id_receptor,
                'tipo_movimiento' => 'Asignacion Permanente',
                'estado' => 'Pendiente',
                'fecha_solicitud' => now(),
            ]);

            Mantenimiento::create([
                'id_inventario' => $eq->id_inventario,
                'id_usuario_solicita' => $this->ssUser->id,
                'tipo_mantenimiento' => 'Preventivo',
                'estado' => 'En proceso',
                'nombre_tecnico' => "Técnico {$i}",
                'fecha_solicitud' => now(),
                'descripcion_problema' => "Detalle {$i}",
            ]);
        }

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $htmlSol = Livewire::test(ListSolicituds::class)
            ->assertTableColumnExists('sigem_row_num')
            ->html();
        $this->assertStringContainsString('<span class="sigem-td-folio">#1</span>', $htmlSol);
        $this->assertStringContainsString('<span class="sigem-td-folio">#3</span>', $htmlSol);

        $htmlMant = Livewire::test(ListMantenimientos::class)
            ->assertTableColumnExists('sigem_row_num')
            ->html();
        $this->assertStringContainsString('<span class="sigem-td-folio">#1</span>', $htmlMant);
        $this->assertStringContainsString('<span class="sigem-td-folio">#3</span>', $htmlMant);

        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        $htmlSolSS = Livewire::test(SSListSolicituds::class)
            ->assertTableColumnExists('sigem_row_num')
            ->html();
        $this->assertStringContainsString('<span class="sigem-td-folio">#1</span>', $htmlSolSS);

        $htmlMantSS = Livewire::test(SSListMantenimientos::class)
            ->assertTableColumnExists('sigem_row_num')
            ->html();
        $this->assertStringContainsString('<span class="sigem-td-folio">#1</span>', $htmlMantSS);
    }

    public function test_filament_usuarios_y_catalogos_muestran_columna_numeral(): void
    {
        Departamento::create(['nombre' => 'Depto Extra A']);
        Departamento::create(['nombre' => 'Depto Extra B']);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $htmlUsers = Livewire::test(ListUsers::class)
            ->assertTableColumnExists('sigem_row_num')
            ->html();
        $this->assertStringContainsString('<span class="sigem-td-folio">#1</span>', $htmlUsers);
        $this->assertStringContainsString('<span class="sigem-td-folio">#2</span>', $htmlUsers);

        $htmlDeptos = Livewire::test(ListDepartamentos::class)
            ->assertTableColumnExists('sigem_row_num')
            ->html();
        $this->assertStringContainsString('<span class="sigem-td-folio">#1</span>', $htmlDeptos);
        $this->assertStringContainsString('<span class="sigem-td-folio">#3</span>', $htmlDeptos);
    }
}
