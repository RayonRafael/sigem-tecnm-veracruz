<?php

namespace Tests\Feature;

use App\Enums\EstadoInventario;
use App\Filament\Pages\Dashboard as AdminDashboard;
use App\Filament\Resources\InventarioResource\Actions\EditarEquipoAction;
use App\Filament\Resources\InventarioResource\Schemas\EditFormTabs;
use App\Filament\ServicioSocial\Pages\Dashboard as ServicioSocialDashboard;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\Inventario;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Salon;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\Cambio\CambioAsignacionService;
use App\Support\SigemReportExporter;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServicioSocialUserSeeder;
use Filament\Facades\Filament;
use Filament\Forms\ComponentContainer;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class Fase1DashboardFixTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $ssUser;

    protected Departamento $deptoA;

    protected Departamento $deptoB;

    protected Area $areaA;

    protected Area $areaB;

    protected Material $material;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AdminUserSeeder::class);
        $this->seed(ServicioSocialUserSeeder::class);

        $this->admin = User::where('email', 'admin@tecnm.edu.mx')->firstOrFail();
        $this->ssUser = User::where('email', 'servicio@tecnm.edu.mx')->firstOrFail();

        $this->deptoA = Departamento::create(['nombre' => 'Depto. Sistemas Fase1']);
        $this->deptoB = Departamento::create(['nombre' => 'Depto. Industrial Fase1']);
        $this->areaA = Area::create(['nombre' => 'Lab A Fase1', 'id_departamento' => $this->deptoA->id_departamento]);
        $this->areaB = Area::create(['nombre' => 'Lab B Fase1', 'id_departamento' => $this->deptoB->id_departamento]);

        $unidad = UnidadMedida::create(['nombre' => 'Pieza F1', 'abreviatura' => 'pz1']);
        $tipo = TipoMaterial::create(['nombre' => 'Computadora F1']);
        $marca = MarcaMaterial::create(['nombre' => 'Dell F1']);

        $this->material = Material::create([
            'nombre' => 'PC OptiPlex F1',
            'id_tipodematerial' => $tipo->id_tipodematerial,
            'id_marca' => $marca->id_marca,
            'id_unidad' => $unidad->id_unidad,
        ]);
    }

    protected function crearEquipo(array $overrides = []): Inventario
    {
        static $seq = 1;
        $n = $seq++;

        return Inventario::create(array_merge([
            'id_producto' => $this->material->id_producto,
            'id_usuario' => $this->admin->id,
            'departamento_id' => $this->deptoA->id_departamento,
            'area_id' => $this->areaA->id_area,
            'codigo' => "F1-EQ-{$n}",
            'num_serie' => "SN-F1-{$n}",
            'estado' => EstadoInventario::Disponible->value,
            'aprobado' => true,
            'estado_registro' => 'Aprobado',
            'tipo_propiedad' => 'Propio',
            'fecha_registro' => now(),
        ], $overrides));
    }

    protected function encontrarCampoFormulario(array $schema, string $name, ?Inventario $record = null)
    {
        $container = ComponentContainer::make(new AdminDashboard())
            ->components($schema)
            ->model($record ?? Inventario::class)
            ->statePath('data')
            ->fill([]);

        return collect($container->getFlatComponents(withHidden: true))
            ->first(fn ($comp) => method_exists($comp, 'getName') && $comp->getName() === $name);
    }

    // =========================================================================
    // BLOQUE 1: KPI "Requieren atención" — diseño simple + número correcto
    // =========================================================================

    public function test_kpi_requieren_atencion_suma_altas_pendientes_con_numero_correcto(): void
    {
        $this->crearEquipo(['estado' => EstadoInventario::SolicitudDeBaja->value]);
        $this->crearEquipo(['estado' => EstadoInventario::CambioDeArea->value]);
        $this->crearEquipo(['estado' => EstadoInventario::Danado->value]);
        $this->crearEquipo(['estado_registro' => 'Pendiente', 'aprobado' => false, 'id_usuario' => $this->ssUser->id]);
        $this->crearEquipo(['estado_registro' => 'Pendiente', 'aprobado' => false, 'id_usuario' => $this->ssUser->id]);
        // Rechazado NO debe sumarse
        $this->crearEquipo(['estado_registro' => 'Rechazado', 'aprobado' => false, 'id_usuario' => $this->ssUser->id]);

        SigemReportExporter::clearCache();
        Cache::flush();

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $comp = Livewire::test(AdminDashboard::class);
        $viewData = $comp->instance()->getViewData();

        // 1 baja + 1 cambio + 1 dañado + 2 altas pendientes = 5 (excluye el rechazado)
        $this->assertSame(5, $viewData['requierenAtencion']);
        $this->assertSame(2, $viewData['inventarioPendientesAprobacion']);
    }

    public function test_kpi_requieren_atencion_mantiene_diseno_simple_sin_pills(): void
    {
        $this->crearEquipo(['estado' => EstadoInventario::SolicitudDeBaja->value]);
        $this->crearEquipo(['estado_registro' => 'Pendiente', 'aprobado' => false, 'id_usuario' => $this->ssUser->id]);

        SigemReportExporter::clearCache();
        Cache::flush();

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $html = Livewire::test(AdminDashboard::class)->html();

        $this->assertStringNotContainsString('sigem-kpi-desglose', $html);
        $this->assertStringNotContainsString('sigem-kpi-pill', $html);
        $this->assertStringContainsString('cambios de área, solicitudes de baja y altas pendientes', $html);
    }

    public function test_aprobar_alta_guarda_aprobado_por_y_fecha_aprobacion(): void
    {
        $eq = $this->crearEquipo([
            'estado_registro' => 'Pendiente',
            'aprobado' => false,
            'aprobado_por' => null,
            'fecha_aprobacion' => null,
            'id_usuario' => $this->ssUser->id,
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(AdminDashboard::class)
            ->call('aprobarAltaFila', $eq->id_inventario)
            ->callMountedAction();

        $eq->refresh();
        $this->assertTrue((bool) $eq->aprobado);
        $this->assertSame('Aprobado', $eq->estado_registro);
        $this->assertSame($this->admin->id, (int) $eq->aprobado_por);
        $this->assertNotNull($eq->fecha_aprobacion);
    }

    // =========================================================================
    // BLOQUE 2: Altas rechazadas visibles como "Rechazado" + motivo en infolist
    // =========================================================================

    public function test_alta_rechazada_muestra_badge_rechazado_y_no_pendiente(): void
    {
        $this->crearEquipo([
            'codigo' => 'RECH-001',
            'estado_registro' => 'Rechazado',
            'aprobado' => false,
            'id_usuario' => $this->ssUser->id,
            'especificaciones' => ['motivo_rechazo_alta' => 'Número de serie ilegible'],
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $html = Livewire::test(AdminDashboard::class)->html();

        $this->assertStringContainsString('RECH-001', $html);
        $this->assertStringContainsString('sigem-badge--danger', $html);
        $this->assertStringContainsString('>Rechazado<', $html);
        $this->assertStringNotContainsString('Pendiente de aprobación', $html);
    }

    public function test_alta_rechazada_no_cuenta_en_kpi_ni_filtro_de_pendientes(): void
    {
        $eqPendiente = $this->crearEquipo([
            'estado_registro' => 'Pendiente',
            'aprobado' => false,
            'id_usuario' => $this->ssUser->id,
        ]);
        $eqRechazado = $this->crearEquipo([
            'estado_registro' => 'Rechazado',
            'aprobado' => false,
            'id_usuario' => $this->ssUser->id,
        ]);

        SigemReportExporter::clearCache();
        Cache::flush();

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $comp = Livewire::test(AdminDashboard::class);
        $viewData = $comp->instance()->getViewData();

        $this->assertSame(1, $viewData['inventarioPendientesAprobacion']);
        $this->assertSame(1, $viewData['requierenAtencion']);

        $comp->call('filtrarKPI', '__pendientes_aprobacion__');
        $ids = $comp->instance()->getFilteredTableQuery()->pluck('id_inventario')->all();

        $this->assertContains($eqPendiente->id_inventario, $ids);
        $this->assertNotContains($eqRechazado->id_inventario, $ids);
    }

    public function test_motivo_de_rechazo_de_alta_es_visible_en_infolist(): void
    {
        $eq = $this->crearEquipo([
            'estado_registro' => 'Pendiente',
            'aprobado' => false,
            'id_usuario' => $this->ssUser->id,
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(AdminDashboard::class)
            ->call('rechazarAltaFila', $eq->id_inventario)
            ->setActionData(['motivo_rechazo' => 'Falta factura de respaldo'])
            ->callMountedAction();

        $eq->refresh();
        $this->assertSame('Rechazado', $eq->estado_registro);
        $this->assertSame($this->admin->id, (int) $eq->aprobado_por);

        // Abrir Ver detalle muestra la sección Alta rechazada con motivo y quién rechazó
        Livewire::test(AdminDashboard::class)
            ->mountAction('verEquipo', ['id' => $eq->id_inventario, 'record' => $eq->id_inventario])
            ->assertSee('Alta rechazada')
            ->assertSee('Falta factura de respaldo')
            ->assertSee($this->admin->name);
    }

    // =========================================================================
    // BLOQUE 3: Banner cambio de área + solicitado_por + contexto en modal
    // =========================================================================

    public function test_ubicacion_solicitada_incluye_solicitado_por_y_solicitado_at(): void
    {
        $eq = $this->crearEquipo();

        $eq->solicitarCambioArea(
            $this->deptoB->id_departamento,
            $this->areaB->id_area,
            'E-301',
            null,
            'Reubicación al laboratorio nuevo',
            $this->ssUser->id
        );

        $eq->refresh();
        $this->assertSame(EstadoInventario::CambioDeArea->value, $eq->estado);
        $this->assertSame($this->ssUser->id, $eq->ubicacion_solicitada['solicitado_por'] ?? null);
        $this->assertNotEmpty($eq->ubicacion_solicitada['solicitado_at'] ?? null);
        $this->assertSame('E-301', $eq->ubicacion_solicitada['aula'] ?? null);
    }

    public function test_banner_cambio_de_area_muestra_destino_solicitante_y_motivo_en_infolist(): void
    {
        $eq = $this->crearEquipo();
        $eq->solicitarCambioArea(
            $this->deptoB->id_departamento,
            $this->areaB->id_area,
            'AULA-Z9',
            null,
            'Traslado para prácticas',
            $this->ssUser->id
        );

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(AdminDashboard::class)
            ->mountAction('verEquipo', ['id' => $eq->id_inventario, 'record' => $eq->id_inventario])
            ->assertSee('Solicitud de cambio de área pendiente')
            ->assertSee($this->ssUser->name)
            ->assertSee('Depto. Industrial Fase1 > Lab B Fase1 > AULA-Z9')
            ->assertSee('Traslado para prácticas');
    }

    public function test_modal_confirmacion_cambio_muestra_contexto_completo(): void
    {
        $eq = $this->crearEquipo(['codigo' => 'CTX-CMB-01']);
        $eq->solicitarCambioArea(
            $this->deptoB->id_departamento,
            $this->areaB->id_area,
            'E-404',
            null,
            'Cambio por remodelación',
            $this->ssUser->id
        );

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(AdminDashboard::class)
            ->call('aprobarCambioFila', $eq->id_inventario)
            ->assertSee('CTX-CMB-01')
            ->assertSee('Depto. Sistemas Fase1')
            ->assertSee('Depto. Industrial Fase1')
            ->assertSee('Lab B Fase1')
            ->assertSee('Cambio por remodelación')
            ->assertSee($this->ssUser->name);
    }

    // =========================================================================
    // BLOQUE 4: Bug cambio masivo (no sobrescribir aula antes de aprobar)
    // =========================================================================

    public function test_cambio_masivo_ss_no_sobrescribe_aula_antes_de_aprobar_y_la_aplica_al_aprobar(): void
    {
        $salonOrig = Salon::create(['nombre' => 'AULA-ORIG', 'area_id' => $this->areaA->id_area]);
        $eq = $this->crearEquipo([
            'salon_id' => $salonOrig->id,
            'aula' => 'AULA-ORIG',
            'especificaciones' => ['aula' => 'AULA-ORIG'],
        ]);

        CambioAsignacionService::aplicarCambioArea($eq, [
            'depto_destino_id' => $this->deptoB->id_departamento,
            'nueva_area_id' => $this->areaB->id_area,
            'nueva_aula' => 'AULA-DEST',
            'depto_model' => $this->deptoB,
            'area_model' => $this->areaB,
            'motivo' => 'Cambio en lote SS',
        ], false, $this->ssUser->id);

        $eq->refresh();

        // ANTES de aprobar: el aula y salon_id originales permanecen intactos
        $this->assertSame(EstadoInventario::CambioDeArea->value, $eq->estado);
        $this->assertSame('AULA-ORIG', $eq->aula);
        $this->assertSame($salonOrig->id, (int) $eq->salon_id);
        $this->assertSame('AULA-ORIG', $eq->especificaciones['aula'] ?? null);
        $this->assertSame('AULA-DEST', $eq->ubicacion_solicitada['aula'] ?? null);

        // AL APROBAR: el aula cambia al destino correcto (no se borra)
        $eq->aprobarCambioArea($this->admin->id);
        $eq->refresh();

        $this->assertSame($this->areaB->id_area, (int) $eq->area_id);
        $this->assertSame('AULA-DEST', $eq->aula);
        $this->assertSame('AULA-DEST', $eq->especificaciones['aula'] ?? null);
    }

    // =========================================================================
    // BLOQUE 5: Botones ✓/✗ en fila del Dashboard + Columna RESPONSABLE
    // =========================================================================

    public function test_fila_con_pendiente_muestra_botones_aprobar_rechazar_y_responsable(): void
    {
        $eqAlta = $this->crearEquipo([
            'codigo' => 'FILA-ALTA-1',
            'estado_registro' => 'Pendiente',
            'aprobado' => false,
            'id_usuario' => $this->ssUser->id,
        ]);

        $eqBaja = $this->crearEquipo(['codigo' => 'FILA-BAJA-1']);
        $eqBaja->solicitarBaja('Obsolescencia', 'Equipo obsoleto para laboratorio', $this->ssUser->id);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $html = Livewire::test(AdminDashboard::class)->html();

        $this->assertStringContainsString('RESPONSABLE', $html);
        $this->assertStringContainsString($this->ssUser->name, $html);
        $this->assertStringContainsString('(Servicio Social)', $html);
        $this->assertStringContainsString("aprobarAltaFila({$eqAlta->id_inventario})", $html);
        $this->assertStringContainsString("rechazarAltaFila({$eqAlta->id_inventario})", $html);
        $this->assertStringContainsString("aprobarBajaFila({$eqBaja->id_inventario})", $html);
        $this->assertStringContainsString("rechazarBajaFila({$eqBaja->id_inventario})", $html);
    }

    public function test_fila_sin_pendiente_no_muestra_botones_aprobar_rechazar(): void
    {
        $eqNormal = $this->crearEquipo(['codigo' => 'NORMAL-001']);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $html = Livewire::test(AdminDashboard::class)->html();

        $this->assertStringContainsString('NORMAL-001', $html);
        $this->assertStringNotContainsString("aprobarAltaFila({$eqNormal->id_inventario})", $html);
        $this->assertStringNotContainsString("aprobarCambioFila({$eqNormal->id_inventario})", $html);
        $this->assertStringNotContainsString("aprobarBajaFila({$eqNormal->id_inventario})", $html);
    }

    public function test_servicio_social_no_ve_botones_aprobar_rechazar_en_fila(): void
    {
        $eqAlta = $this->crearEquipo([
            'codigo' => 'SS-NO-BTN-1',
            'estado_registro' => 'Pendiente',
            'aprobado' => false,
            'id_usuario' => $this->ssUser->id,
        ]);

        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        $html = Livewire::test(ServicioSocialDashboard::class)->html();

        $this->assertStringContainsString('SS-NO-BTN-1', $html);
        $this->assertStringNotContainsString("aprobarAltaFila({$eqAlta->id_inventario})", $html);
        $this->assertStringNotContainsString("rechazarAltaFila({$eqAlta->id_inventario})", $html);
    }

    public function test_modal_confirmacion_baja_en_fila_muestra_contexto_y_aprueba(): void
    {
        $eq = $this->crearEquipo(['codigo' => 'BAJA-CTX-01']);
        $eq->solicitarBaja('Daño irreparable', 'Tarjeta madre quemada', $this->ssUser->id);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(AdminDashboard::class)
            ->call('aprobarBajaFila', $eq->id_inventario)
            ->assertSee('BAJA-CTX-01')
            ->assertSee($this->ssUser->name)
            ->assertSee('Daño irreparable')
            ->callMountedAction();

        $eq->refresh();
        $this->assertSame(EstadoInventario::DadoDeBaja->value, $eq->estado);
    }

    // =========================================================================
    // BLOQUE 6: Bloquear edición directa de Departamento/Área
    // =========================================================================

    public function test_editar_equipo_con_area_muestra_departamento_y_area_disabled_con_helper(): void
    {
        $this->actingAs($this->admin);
        $eqConArea = $this->crearEquipo();
        $eqSinArea = $this->crearEquipo(['departamento_id' => null, 'area_id' => null]);

        /** @var Select $deptoDisabled */
        $deptoDisabled = $this->encontrarCampoFormulario(EditFormTabs::make(), 'departamento_id', $eqConArea);
        /** @var Select $areaDisabled */
        $areaDisabled = $this->encontrarCampoFormulario(EditFormTabs::make(), 'area_id', $eqConArea);

        $this->assertTrue($deptoDisabled->isDisabled());
        $this->assertTrue($areaDisabled->isDisabled());
        $this->assertStringContainsString('Cambio de área', (string) $areaDisabled->getHelperText());

        // Equipo sin área sí permite editarlos
        /** @var Select $deptoEnabled */
        $deptoEnabled = $this->encontrarCampoFormulario(EditFormTabs::make(), 'departamento_id', $eqSinArea);
        /** @var Select $areaEnabled */
        $areaEnabled = $this->encontrarCampoFormulario(EditFormTabs::make(), 'area_id', $eqSinArea);

        $this->assertFalse($deptoEnabled->isDisabled());
        $this->assertFalse($areaEnabled->isDisabled());
    }

    public function test_guardar_cambios_bloquea_cambio_directo_de_area_en_servidor(): void
    {
        $this->actingAs($this->admin);
        $eq = $this->crearEquipo();

        try {
            EditarEquipoAction::guardarCambiosEquipo($eq, [
                'area_id' => $this->areaB->id_area,
            ]);
            $this->fail('Debió rechazar el cambio directo de área en servidor.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('area_id', $e->errors());
        }

        $eq->refresh();
        $this->assertSame($this->areaA->id_area, (int) $eq->area_id);
    }
}
