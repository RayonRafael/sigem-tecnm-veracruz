<?php

namespace Tests\Feature;

use App\Enums\EstadoInventario;
use App\Enums\EstadoMantenimiento;
use App\Enums\EstadoSolicitud;
use App\Enums\RoleEnum;
use App\Enums\TipoSolicitud;
use App\Filament\Pages\ConfiguracionPage;
use App\Filament\Pages\Dashboard as AdminDashboard;
use App\Filament\Resources\InventarioResource;
use App\Filament\Resources\InventarioResource\Actions\VerDetalleAction;
use App\Filament\Resources\InventarioResource\Schemas\CreateFormSchema;
use App\Filament\Resources\InventarioResource\Schemas\InfolistSchema;
use App\Filament\Resources\InventarioResource\Schemas\InventarioTableSchema;
use App\Filament\Resources\MantenimientoResource\Actions\MantenimientoAcciones;
use App\Filament\Resources\SolicitudResource\Actions\SolicitudAcciones;
use App\Filament\ServicioSocial\Pages\CatalogosPage;
use App\Filament\ServicioSocial\Pages\Dashboard as SSDashboard;
use App\Filament\ServicioSocial\Pages\ReportesPage as SSReportesPage;
use App\Livewire\CommandPalette;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\Inventario;
use App\Models\Mantenimiento;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Proveedor;
use App\Models\Receptor;
use App\Models\Salon;
use App\Models\Solicitud;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\ConfigPreferenciasService;
use App\Services\PapeleraService;
use App\Services\SafeDeleteService;
use App\Support\SigemExcelExporter;
use App\Support\SigemLegacyReportBuilder;
use App\Support\SigemReportExporter;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServicioSocialUserSeeder;
use Filament\Facades\Filament;
use Filament\Forms\ComponentContainer;
use Filament\Forms\Components\Select;
use Filament\Infolists\Infolist;
use Filament\Tables\Table;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SeguridadFinaPoliciesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $ss;

    private User $otroSS;

    private Departamento $depto;

    private Area $area;

    private Salon $salon;

    private TipoMaterial $tipo;

    private MarcaMaterial $marca;

    private UnidadMedida $unidad;

    private Material $material;

    private Proveedor $proveedor;

    private Receptor $receptor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AdminUserSeeder::class);
        $this->seed(ServicioSocialUserSeeder::class);

        $this->admin = User::where('email', 'admin@tecnm.edu.mx')->firstOrFail();
        $this->ss = User::where('email', 'servicio@tecnm.edu.mx')->firstOrFail();

        $this->otroSS = User::create([
            'name' => 'Otro Servicio Social',
            'email' => 'servicio2@tecnm.edu.mx',
            'password' => Hash::make('Servicio2026!'),
            'tipo_usuario' => RoleEnum::SERVICIO_TIPO->value,
            'activo' => true,
        ]);
        $this->otroSS->assignRole(RoleEnum::SERVICIO_SOCIAL->value);

        $this->depto = Departamento::create(['nombre' => 'Depto Seguridad Fina']);
        $this->area = Area::create(['nombre' => 'Lab Seguridad Fina', 'id_departamento' => $this->depto->id_departamento]);
        $this->salon = Salon::create(['nombre' => 'S-401', 'area_id' => $this->area->id_area]);
        $this->tipo = TipoMaterial::create(['nombre' => 'Equipo SF', 'familia' => 'Equipo']);
        $this->marca = MarcaMaterial::create(['nombre' => 'Marca SF']);
        $this->unidad = UnidadMedida::create(['nombre' => 'Pieza SF', 'abreviatura' => 'pza']);
        $this->material = Material::create([
            'nombre' => 'PC Seguridad Fina',
            'id_tipodematerial' => $this->tipo->id_tipodematerial,
            'id_marca' => $this->marca->id_marca,
            'id_unidad' => $this->unidad->id_unidad,
            'modelo' => 'SF-100',
            'requiere_control_individual' => true,
            'stock_minimo' => 1,
        ]);
        $this->proveedor = Proveedor::create([
            'nombre_empresa' => 'Proveedor Confidencial SA',
            'rfc' => 'PCO200101AAA',
            'activo' => true,
        ]);
        $this->receptor = Receptor::create([
            'nombre' => 'Mario',
            'apellido_paterno' => 'Luna',
            'apellido_materno' => 'Cruz',
            'tipo' => 'Docente',
            'id_area' => $this->area->id_area,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        SigemReportExporter::clearCache();
    }

    private function crearEquipo(array $overrides = []): Inventario
    {
        return Inventario::create(array_merge([
            'id_producto' => $this->material->id_producto,
            'id_usuario' => $this->admin->id,
            'num_serie' => 'SN-SF-' . strtoupper(uniqid()),
            'estado' => EstadoInventario::Disponible->value,
            'tipo_propiedad' => 'Propio',
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
            'fecha_registro' => now()->toDateString(),
        ], $overrides));
    }

    // =========================================================================
    // GRUPO 1: DATA LEAKAGE SERVICIO SOCIAL (SF-01, SF-02)
    // =========================================================================

    public function test_sf01_ss_no_ve_movimientos_recientes_de_otros_usuarios(): void
    {
        Activity::query()->delete();

        // Evento causado por Admin y evento causado por SS
        activity()->causedBy($this->admin)->event('updated')->log('Accion secreta de Admin');
        activity()->causedBy($this->ss)->event('created')->log('Accion propia de SS');

        // 1. movimientos_recientes está bloqueado para SS en ConfigPreferenciasService
        $this->assertFalse(ConfigPreferenciasService::esReporteVisibleParaSS('movimientos_recientes'));

        // 2. Incluso si se invoca el builder directo como SS, solo devuelve sus propios eventos
        $this->actingAs($this->ss);
        SigemReportExporter::clearCache();
        $repSS = SigemLegacyReportBuilder::generar('movimientos_recientes', 'csv');
        $descripciones = array_column($repSS['rows'] ?? [], 'descripcion');
        $this->assertContains('Accion propia de SS', $descripciones);
        $this->assertNotContains('Accion secreta de Admin', $descripciones);

        // 3. En SSReportesPage, exportar movimientos_recientes retorna 403
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));
        Livewire::test(SSReportesPage::class)
            ->call('exportarReporte', 'movimientos_recientes', 'csv')
            ->assertForbidden();
    }

    public function test_sf01_ss_solo_ve_sus_solicitudes_en_csv_y_pantalla_de_reportes(): void
    {
        $solAdmin = Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
            'estado' => EstadoSolicitud::Pendiente->value,
            'fecha_solicitud' => now()->toDateString(),
        ]);
        $solSS = Solicitud::create([
            'id_usuario' => $this->ss->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::AsignacionTemporal->value,
            'estado' => EstadoSolicitud::Pendiente->value,
            'fecha_solicitud' => now()->toDateString(),
        ]);

        // Admin ve ambas solicitudes en CSV
        $this->actingAs($this->admin);
        SigemReportExporter::clearCache();
        $csvAdmin = SigemLegacyReportBuilder::generar('solicitudes_tipo_estado', 'csv');
        $foliosAdmin = array_column($csvAdmin['rows'] ?? [], 'folio');
        $this->assertContains('FOLIO-' . str_pad((string) $solAdmin->id_solicitud, 5, '0', STR_PAD_LEFT), $foliosAdmin);
        $this->assertContains('FOLIO-' . str_pad((string) $solSS->id_solicitud, 5, '0', STR_PAD_LEFT), $foliosAdmin);

        // SS solo ve la suya (NUNCA la de Admin)
        $this->actingAs($this->ss);
        $csvSS = SigemLegacyReportBuilder::generar('solicitudes_tipo_estado', 'csv');
        $foliosSS = array_column($csvSS['rows'] ?? [], 'folio');
        $this->assertContains('FOLIO-' . str_pad((string) $solSS->id_solicitud, 5, '0', STR_PAD_LEFT), $foliosSS);
        $this->assertNotContains('FOLIO-' . str_pad((string) $solAdmin->id_solicitud, 5, '0', STR_PAD_LEFT), $foliosSS);
    }

    public function test_sf01_cache_de_reportes_separada_por_rol_y_usuario(): void
    {
        Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
            'estado' => EstadoSolicitud::Pendiente->value,
            'fecha_solicitud' => now()->toDateString(),
        ]);
        Solicitud::create([
            'id_usuario' => $this->ss->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::AsignacionTemporal->value,
            'estado' => EstadoSolicitud::Pendiente->value,
            'fecha_solicitud' => now()->toDateString(),
        ]);

        // Calentar caché primero como Admin (2 filas)
        $this->actingAs($this->admin);
        SigemReportExporter::clearCache();
        $resAdmin = SigemLegacyReportBuilder::generar('solicitudes_tipo_estado', 'csv');
        $this->assertCount(2, $resAdmin['rows']);

        // SIN limpiar caché, SS debe obtener solo 1 fila (su propia caché ss_{id})
        $this->actingAs($this->ss);
        $resSS = SigemLegacyReportBuilder::generar('solicitudes_tipo_estado', 'csv');
        $this->assertCount(1, $resSS['rows']);

        // Y otro SS sin solicitudes obtiene 0 filas (no la caché del primer SS)
        $this->actingAs($this->otroSS);
        $resOtroSS = SigemLegacyReportBuilder::generar('solicitudes_tipo_estado', 'csv');
        $this->assertCount(0, $resOtroSS['rows']);
    }

    public function test_sf02_ss_no_ve_ni_exporta_reportes_de_rentas_ni_proveedores(): void
    {
        $reportesRentas = [
            'rentas_equipos',
            'rentas_proximas_vencer',
            'rentas_vencidas',
            'rentas_por_proveedor',
            'rent_seguimiento',
            'rentas_gasto_mensual',
        ];

        $this->actingAs($this->ss);
        foreach ($reportesRentas as $rep) {
            $this->assertFalse(
                ConfigPreferenciasService::esReporteVisibleParaSS($rep),
                "El reporte {$rep} NO debe ser visible para Servicio Social."
            );

            $this->get(route('reportes.export', ['tipo' => $rep]))
                ->assertForbidden();
        }
    }

    public function test_sf02_ss_no_ve_factura_ni_proveedor_en_infolist_de_inventario(): void
    {
        $equipo = $this->crearEquipo([
            'tipo_propiedad' => 'Rentado',
            'id_proveedor' => $this->proveedor->id_proveedor,
            'num_factura' => 'FAC-CONF-999',
        ]);

        // Para SS la sección Factura y proveedor está oculta
        $this->actingAs($this->ss);
        $infolistSS = InfolistSchema::make(Infolist::make()->record($equipo));
        $secSS = collect($infolistSS->getFlatComponents(withHidden: true))
            ->first(fn ($c) => method_exists($c, 'getHeading') && $c->getHeading() === 'Factura y proveedor');
        $this->assertNotNull($secSS);
        $this->assertFalse($secSS->isVisible());

        // Para Admin sí es visible
        $this->actingAs($this->admin);
        $infolistAdmin = InfolistSchema::make(Infolist::make()->record($equipo));
        $secAdmin = collect($infolistAdmin->getFlatComponents(withHidden: true))
            ->first(fn ($c) => method_exists($c, 'getHeading') && $c->getHeading() === 'Factura y proveedor');
        $this->assertNotNull($secAdmin);
        $this->assertTrue($secAdmin->isVisible());
    }

    public function test_sf02_ss_no_ve_select_de_proveedor_en_cambio_masivo_ni_filtros_reportes(): void
    {
        $this->actingAs($this->ss);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        // En SSDashboard cambioMasivoAction -> proveedor_id retorna opciones vacías para SS
        $dashSS = new SSDashboard();
        $action = $dashSS->cambioMasivoAction();
        $form = $action->getForm(\Filament\Forms\Form::make($dashSS));
        /** @var Select|null $provSelect */
        $provSelect = collect($form->getFlatComponents(withHidden: true))
            ->first(fn ($c) => $c instanceof Select && $c->getName() === 'proveedor_id');
        $this->assertNotNull($provSelect);
        $this->assertSame([], $provSelect->getOptions());

        // En ReportesPage SS -> proveedoresParaFiltros retorna []
        $repSS = new SSReportesPage();
        $this->assertSame([], $repSS->proveedoresParaFiltros());
    }

    // =========================================================================
    // GRUPO 2: BULK ACTIONS Y GATE::BEFORE (SF-03, SF-04)
    // =========================================================================

    public function test_sf03_delete_bulk_action_verifica_can_delete_por_registro(): void
    {
        $eqLibre = $this->crearEquipo(['area_id' => null, 'departamento_id' => null]);

        // Servicio Social no tiene permiso delete sobre Inventario
        $this->actingAs($this->ss);
        $resSS = SafeDeleteService::eliminarLote(collect([$eqLibre]));
        $this->assertSame(0, $resSS['eliminados']);
        $this->assertSame(1, $resSS['protegidos']);
        $this->assertStringContainsString('Sin permisos', $resSS['motivos'][0] ?? '');
        $this->assertNotSoftDeleted('inventario', ['id_inventario' => $eqLibre->id_inventario]);

        // Admin sí puede eliminarlo
        $this->actingAs($this->admin);
        $resAdmin = SafeDeleteService::eliminarLote(collect([$eqLibre]));
        $this->assertSame(1, $resAdmin['eliminados']);
        $this->assertSoftDeleted('inventario', ['id_inventario' => $eqLibre->id_inventario]);
    }

    public function test_sf03_ss_e_invitado_no_pueden_eliminar_en_lote_via_safe_delete_service(): void
    {
        $marcaLibre = MarcaMaterial::create(['nombre' => 'Marca Libre Bulk SF03']);

        // Sin usuario autenticado (invitado) -> bloqueado
        auth()->logout();
        $resGuest = SafeDeleteService::eliminarLote(collect([$marcaLibre]));
        $this->assertSame(0, $resGuest['eliminados']);
        $this->assertSame(1, $resGuest['protegidos']);
        $this->assertNotSoftDeleted('marca_material', ['id_marca' => $marcaLibre->id_marca]);

        // Como SS -> bloqueado
        $this->actingAs($this->ss);
        $resSS = SafeDeleteService::eliminarLote(collect([$marcaLibre]));
        $this->assertSame(0, $resSS['eliminados']);
        $this->assertSame(1, $resSS['protegidos']);
        $this->assertNotSoftDeleted('marca_material', ['id_marca' => $marcaLibre->id_marca]);
    }

    public function test_sf04_admin_no_puede_force_delete_mantenimiento_via_gate(): void
    {
        $equipo = $this->crearEquipo();
        $mant = Mantenimiento::create([
            'id_inventario' => $equipo->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'nombre_tecnico' => 'Técnico SF',
            'tipo_mantenimiento' => 'Correctivo',
            'descripcion_falla' => 'No enciende',
            'estado' => EstadoMantenimiento::PendienteRevisionAdmin->value,
            'fecha_solicitud' => now()->toDateString(),
        ]);

        $this->assertFalse($this->admin->can('forceDelete', $mant));
        $this->assertFalse($this->admin->can('restore', $mant));
        $this->assertFalse($this->admin->can('delete', $mant));
    }

    public function test_sf04_admin_no_puede_force_delete_catalogos_ni_inventario_directamente(): void
    {
        $equipo = $this->crearEquipo();

        $this->assertFalse($this->admin->can('forceDelete', $equipo));
        $this->assertFalse($this->admin->can('forceDelete', $this->area));
        $this->assertFalse($this->admin->can('forceDelete', $this->depto));
        $this->assertFalse($this->admin->can('forceDelete', $this->material));
        $this->assertFalse($this->admin->can('forceDelete', $this->proveedor));
        $this->assertFalse($this->admin->can('forceDelete', $this->otroSS));
    }

    public function test_sf04_papelera_service_si_puede_purgar_con_force_delete_autorizado(): void
    {
        $this->actingAs($this->admin);
        $marcaTemporal = MarcaMaterial::create(['nombre' => 'Marca Purgable SF04']);
        $marcaTemporal->delete();

        $purgado = PapeleraService::purgar('marca_material', $marcaTemporal->id_marca);
        $this->assertTrue($purgado);
        $this->assertDatabaseMissing('marca_material', ['id_marca' => $marcaTemporal->id_marca]);
    }

    public function test_sf04_gate_before_reconoce_rol_super_admin_y_delega_restore_a_policies(): void
    {
        Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $super = User::create([
            'name' => 'Super Admin SF04',
            'email' => 'super.sf04@tecnm.edu.mx',
            'password' => Hash::make('SuperClave2026!'),
            'tipo_usuario' => RoleEnum::SERVICIO_TIPO->value,
            'activo' => true,
        ]);
        $super->assignRole('Super Admin');

        $this->assertTrue($super->can('viewAny', Proveedor::class));
        $this->assertTrue($super->can('restore', $this->area));
        $this->assertFalse($super->can('forceDelete', $this->area));
        $this->assertFalse($this->ss->can('restore', $this->area));
    }

    // =========================================================================
    // GRUPO 3: ACTIONS Y LIVEWIRE (SF-05, SF-06)
    // =========================================================================

    public function test_sf05_aprobar_masivo_formatos_baja_lote_y_export_tienen_authorize(): void
    {
        $table = InventarioTableSchema::getTable(Table::make(new \App\Filament\Resources\InventarioResource\Pages\ListInventarios()));

        $exportAction = collect($table->getHeaderActions())->first(fn ($a) => $a->getName() === 'export');
        $bulkGroup = $table->getBulkActions()[0];
        $bulkMap = collect($bulkGroup->getActions())->keyBy(fn ($a) => $a->getName());

        // Como SS: no autorizado en aprobarMasivo, formatosBajaLote ni restore
        $this->actingAs($this->ss);
        $this->assertFalse($bulkMap['aprobarMasivo']->isAuthorized());
        $this->assertFalse($bulkMap['formatosBajaLote']->isAuthorized());
        $this->assertTrue($exportAction->isAuthorized());

        // Usuario sin reportes.inventario no autorizado en export
        $sinPerm = User::create([
            'name' => 'Usuario Sin Permisos',
            'email' => 'sinperm@tecnm.edu.mx',
            'password' => Hash::make('ClaveSinPerm2026'),
            'tipo_usuario' => 'Pendiente',
            'activo' => true,
        ]);
        $this->actingAs($sinPerm);
        $this->assertFalse($exportAction->isAuthorized());

        // Como Admin: autorizado en todas
        $this->actingAs($this->admin);
        $this->assertTrue($bulkMap['aprobarMasivo']->isAuthorized());
        $this->assertTrue($bulkMap['formatosBajaLote']->isAuthorized());
        $this->assertTrue($exportAction->isAuthorized());
    }

    public function test_sf05_autorizar_y_rechazar_solicitud_requieren_permisos_granulares(): void
    {
        $autorizar = SolicitudAcciones::autorizarAction();
        $rechazar = SolicitudAcciones::rechazarAction();

        $this->actingAs($this->ss);
        $this->assertFalse($autorizar->isAuthorized());
        $this->assertFalse($rechazar->isAuthorized());

        $this->actingAs($this->admin);
        $this->assertTrue($autorizar->isAuthorized());
        $this->assertTrue($rechazar->isAuthorized());
    }

    public function test_sf05_autorizar_y_completar_mantenimiento_requieren_permiso_completar(): void
    {
        $autorizar = MantenimientoAcciones::autorizarAction();
        $completar = MantenimientoAcciones::completarAction();

        $this->actingAs($this->ss);
        $this->assertFalse($autorizar->isAuthorized());
        $this->assertFalse($completar->isAuthorized());

        $this->actingAs($this->admin);
        $this->assertTrue($autorizar->isAuthorized());
        $this->assertTrue($completar->isAuthorized());
    }

    public function test_sf05_ver_detalle_acciones_admin_tienen_authorize_y_verifican_activo(): void
    {
        $table = InventarioTableSchema::getTable(Table::make(new \App\Filament\Resources\InventarioResource\Pages\ListInventarios()));
        $viewAction = collect($table->getActions())->first(fn ($a) => $a->getName() === 'view');
        $this->assertNotNull($viewAction);
        $footerMap = collect($viewAction->getExtraModalFooterActions())->keyBy(fn ($a) => $a->getName());

        $this->actingAs($this->ss);
        $this->assertFalse($footerMap['aprobar_cambio']->isAuthorized());
        $this->assertFalse($footerMap['aprobar_baja']->isAuthorized());
        $this->assertFalse($footerMap['reactivar_equipo']->isAuthorized());

        // Admin inactivo tampoco está autorizado
        $this->admin->update(['activo' => false]);
        $this->actingAs($this->admin->fresh());
        $this->assertFalse(InventarioResource::esAdmin());
        $this->assertFalse($footerMap['aprobar_baja']->isAuthorized());
    }

    public function test_sf06_guardar_preferencias_requiere_admin_activo(): void
    {
        $this->actingAs($this->ss);
        $page = new ConfiguracionPage();
        try {
            $page->guardarPreferencias();
            $this->fail('SS pudo invocar guardarPreferencias().');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Admin inactivo tampoco puede
        $this->admin->update(['activo' => false]);
        $this->actingAs($this->admin->fresh());
        try {
            $page->guardarPreferencias();
            $this->fail('Admin inactivo pudo invocar guardarPreferencias().');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_sf06_can_access_verifica_usuario_activo_en_configuracion_y_reportes_ss(): void
    {
        $this->actingAs($this->admin);
        $this->assertTrue(ConfiguracionPage::canAccess());

        $this->admin->update(['activo' => false]);
        $this->actingAs($this->admin->fresh());
        $this->assertFalse(ConfiguracionPage::canAccess());

        $this->actingAs($this->ss);
        $this->assertTrue(SSReportesPage::canAccess());

        $this->ss->update(['activo' => false]);
        $this->actingAs($this->ss->fresh());
        $this->assertFalse(SSReportesPage::canAccess());
    }

    public function test_sf06_catalogos_page_bloquea_opciones_de_filtros_para_catalogos_prohibidos(): void
    {
        $this->actingAs($this->ss);
        $page = new CatalogosPage();
        $page->catalogoActivo = 'proveedores';

        try {
            $page->getOpcionesFiltrosCatalogoActivo();
            $this->fail('SS pudo consultar opciones de filtros de proveedores en CatalogosPage.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $page->catalogoActivo = 'usuarios';
        try {
            $page->getOpcionesFiltrosCatalogoActivo();
            $this->fail('SS pudo consultar opciones de filtros de usuarios en CatalogosPage.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    // =========================================================================
    // GRUPO 4: POLICIES (SF-07)
    // =========================================================================

    public function test_sf07_inventario_policy_update_bloquea_equipo_dado_de_baja_y_solicitud_de_baja(): void
    {
        $eqActivo = $this->crearEquipo(['estado' => EstadoInventario::Disponible->value]);
        $eqBaja = $this->crearEquipo(['estado' => EstadoInventario::DadoDeBaja->value]);
        $eqSolBaja = $this->crearEquipo(['estado' => EstadoInventario::SolicitudDeBaja->value]);

        $this->assertTrue($this->admin->can('update', $eqActivo));
        $this->assertFalse($this->admin->can('update', $eqBaja));
        $this->assertFalse($this->admin->can('update', $eqSolBaja));
        $this->assertFalse($this->ss->can('update', $eqActivo));
    }

    public function test_sf07_mantenimiento_policy_delete_retorna_false_incluso_para_admin(): void
    {
        $equipo = $this->crearEquipo();
        $mant = Mantenimiento::create([
            'id_inventario' => $equipo->id_inventario,
            'id_usuario_solicita' => $this->ss->id,
            'nombre_tecnico' => 'Técnico SF',
            'tipo_mantenimiento' => 'Preventivo',
            'descripcion_falla' => 'Limpieza general',
            'estado' => EstadoMantenimiento::PendienteRevisionAdmin->value,
            'fecha_solicitud' => now()->toDateString(),
        ]);

        $this->assertFalse($this->admin->can('delete', $mant));
        $this->assertFalse($this->ss->can('delete', $mant));
    }

    public function test_sf07_solicitud_policy_view_y_update_comparan_con_cast_int(): void
    {
        $solSS = Solicitud::create([
            'id_usuario' => $this->ss->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
            'estado' => EstadoSolicitud::Pendiente->value,
            'fecha_solicitud' => now()->toDateString(),
        ]);
        // Simular valor string proveniente de PDO en atributo
        $solSS->setRawAttributes(array_merge($solSS->getAttributes(), ['id_usuario' => (string) $this->ss->id]));

        $this->assertTrue($this->ss->can('view', $solSS));
        $this->assertTrue($this->ss->can('update', $solSS));
        $this->assertFalse($this->otroSS->can('view', $solSS));
        $this->assertFalse($this->otroSS->can('update', $solSS));
    }

    public function test_sf07_user_policy_usa_es_super_admin_en_vez_de_email_hardcodeado(): void
    {
        Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $superPorRol = User::create([
            'name' => 'Super Por Rol SF07',
            'email' => 'otro.super@tecnm.edu.mx',
            'password' => Hash::make('SuperClave2026!'),
            'tipo_usuario' => RoleEnum::ADMIN->value,
            'activo' => true,
        ]);
        $superPorRol->assignRole('Super Admin');

        $otroAdmin = User::create([
            'name' => 'Admin Comun SF07',
            'email' => 'admin.comun@tecnm.edu.mx',
            'password' => Hash::make('AdminClave2026!'),
            'tipo_usuario' => RoleEnum::ADMIN->value,
            'activo' => true,
        ]);
        $otroAdmin->assignRole(RoleEnum::ADMIN->value);

        // Ningún admin puede eliminar a un usuario con rol Super Admin aunque su email no sea admin@tecnm.edu.mx
        $this->assertFalse($otroAdmin->can('delete', $superPorRol));
        $this->assertFalse($otroAdmin->can('forceDelete', $superPorRol));
        // Tampoco puede auto-eliminarse
        $this->assertFalse($otroAdmin->can('delete', $otroAdmin));
    }

    public function test_sf07_salon_policy_permite_lectura_ss_y_restringe_escritura_a_admin(): void
    {
        $this->assertTrue($this->ss->can('viewAny', Salon::class));
        $this->assertTrue($this->ss->can('view', $this->salon));
        $this->assertFalse($this->ss->can('create', Salon::class));
        $this->assertFalse($this->ss->can('update', $this->salon));
        $this->assertFalse($this->ss->can('delete', $this->salon));

        $this->assertTrue($this->admin->can('create', Salon::class));
        $this->assertTrue($this->admin->can('update', $this->salon));
        $this->assertTrue($this->admin->can('delete', $this->salon));
        $this->assertFalse($this->admin->can('forceDelete', $this->salon));
    }

    // =========================================================================
    // GRUPO 5: PDFs Y EXPORT (SF-08)
    // =========================================================================

    public function test_sf08_ss_no_puede_descargar_pdf_de_baja_de_equipo_ajeno_pero_si_propio(): void
    {
        $eqBajaAjeno = $this->crearEquipo([
            'id_usuario' => $this->admin->id,
            'id_usuario_baja' => $this->admin->id,
            'estado' => EstadoInventario::DadoDeBaja->value,
            'motivo_baja' => 'Obsolescencia',
        ]);
        $eqBajaPropio = $this->crearEquipo([
            'id_usuario' => $this->ss->id,
            'id_usuario_baja' => $this->ss->id,
            'estado' => EstadoInventario::SolicitudDeBaja->value,
            'motivo_baja' => 'Daño',
        ]);

        // SS bloqueado en equipo ajeno (ambas rutas)
        $this->actingAs($this->ss)
            ->get(route('sigem.pdf.baja', ['inventario' => $eqBajaAjeno]))
            ->assertForbidden();

        $this->actingAs($this->ss)
            ->get(route('reportes.pdf', ['tipo' => 'baja', 'id' => $eqBajaAjeno->id_inventario]))
            ->assertForbidden();

        // SS sí puede descargar su propio trámite de baja
        $this->actingAs($this->ss)
            ->get(route('sigem.pdf.baja', ['inventario' => $eqBajaPropio]))
            ->assertOk();

        // Admin puede descargar cualquiera
        $this->actingAs($this->admin)
            ->get(route('sigem.pdf.baja', ['inventario' => $eqBajaAjeno]))
            ->assertOk();
    }

    public function test_sf08_ss_no_puede_descargar_pdf_de_cambio_area_de_equipo_ajeno_pero_si_propio(): void
    {
        $eqAjeno = $this->crearEquipo(['id_usuario' => $this->admin->id]);
        $eqPropio = $this->crearEquipo(['id_usuario' => $this->ss->id]);

        // SS bloqueado en equipo ajeno (ambas rutas)
        $this->actingAs($this->ss)
            ->get(route('pdf.cambio.area', $eqAjeno))
            ->assertForbidden();

        $this->actingAs($this->ss)
            ->get(route('reportes.pdf', ['tipo' => 'cambio_area', 'id' => $eqAjeno->id_inventario]))
            ->assertForbidden();

        // SS sí puede descargar el de su equipo
        $this->actingAs($this->ss)
            ->get(route('pdf.cambio.area', $eqPropio))
            ->assertOk();
    }

    public function test_sf08_exportar_inventario_verifica_permisos_en_servidor(): void
    {
        // Invitado -> 403
        auth()->logout();
        try {
            SigemExcelExporter::exportarInventario();
            $this->fail('Invitado pudo exportar inventario.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Usuario inactivo -> 403
        $this->ss->update(['activo' => false]);
        $this->actingAs($this->ss->fresh());
        try {
            SigemExcelExporter::exportarInventario();
            $this->fail('Usuario inactivo pudo exportar inventario.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Admin activo -> OK
        $this->actingAs($this->admin);
        $resp = SigemExcelExporter::exportarInventario();
        $this->assertSame(200, $resp->getStatusCode());
    }

    // =========================================================================
    // GRUPO 6: HIGIENE (SF-09, SF-10, SF-11)
    // =========================================================================

    public function test_sf09_especificacion_texto_create_option_verifica_permisos(): void
    {
        $sinPerm = User::create([
            'name' => 'Sin Permiso Inv',
            'email' => 'sininv@tecnm.edu.mx',
            'password' => Hash::make('SinInvClave2026'),
            'tipo_usuario' => 'Pendiente',
            'activo' => true,
        ]);
        $this->actingAs($sinPerm);

        $container = ComponentContainer::make(new AdminDashboard())
            ->components(CreateFormSchema::make());
        /** @var Select $especSelect */
        $especSelect = collect($container->getFlatComponents(withHidden: true))
            ->first(fn ($c) => $c instanceof Select && $c->getName() === 'especificacion_texto');
        $this->assertNotNull($especSelect);

        $cb = $especSelect->getCreateOptionUsing();
        $this->assertNotNull($cb);

        try {
            $cb(['especificacion' => 'Spec Ilegal']);
            $this->fail('Usuario sin inventario.crear pudo invocar createOptionUsing de especificacion_texto.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_sf10_command_palette_no_incluye_proveedores_para_ss_y_verifica_can_view_any(): void
    {
        $this->actingAs($this->ss);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        // Buscar "proveedores" como SS no devuelve ningún resultado (ni sección Catálogos)
        $compSS = Livewire::test(CommandPalette::class)->set('q', 'proveedores');
        $gruposSS = $compSS->get('gruposResultados');
        $this->assertArrayNotHasKey('IR A', $gruposSS);

        // Usuario sin permiso inventario.ver no obtiene resultados en EQUIPOS
        $this->crearEquipo(['codigo' => 'CMD-SF10-999']);
        $sinInv = User::create([
            'name' => 'Sin Inv Command',
            'email' => 'sininv.cmd@tecnm.edu.mx',
            'password' => Hash::make('ClaveCmd2026'),
            'tipo_usuario' => 'Pendiente',
            'activo' => true,
        ]);
        $this->actingAs($sinInv);
        $compSinInv = Livewire::test(CommandPalette::class)->set('q', 'CMD-SF10');
        $this->assertArrayNotHasKey('EQUIPOS', $compSinInv->get('gruposResultados'));
    }

    public function test_sf11_security_headers_middleware_agrega_headers_y_hsts_solo_en_https(): void
    {
        // Petición HTTP normal: incluye los 4 headers, SIN HSTS
        $respHttp = $this->get('/health');
        $respHttp->assertOk();
        $respHttp->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $respHttp->assertHeader('X-Content-Type-Options', 'nosniff');
        $respHttp->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $respHttp->assertHeader('X-XSS-Protection', '1; mode=block');
        $this->assertFalse($respHttp->headers->has('Strict-Transport-Security'));

        // Petición HTTPS: SÍ incluye HSTS
        $respHttps = $this->get('https://localhost/health');
        $respHttps->assertOk();
        $respHttps->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }
}
