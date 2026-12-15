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
use App\Filament\Resources\InventarioResource\Schemas\InfolistSchema;
use App\Filament\Resources\InventarioResource\Schemas\InventarioTableSchema;
use App\Filament\Resources\MantenimientoResource;
use App\Filament\Resources\MantenimientoResource\Pages\ListMantenimientos;
use App\Filament\Resources\SolicitudResource;
use App\Filament\Resources\SolicitudResource\Pages\ListSolicituds;
use App\Filament\ServicioSocial\Pages\CatalogosPage;
use App\Filament\ServicioSocial\Pages\Dashboard as SSDashboard;
use App\Filament\ServicioSocial\Resources\MantenimientoResource as SSMantenimientoResource;
use App\Filament\ServicioSocial\Resources\MantenimientoResource\Pages\ListMantenimientos as SSListMantenimientos;
use App\Filament\ServicioSocial\Resources\SolicitudResource as SSSolicitudResource;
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
use App\Models\TipoReceptor;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\ConfigCatalogosService;
use App\Services\PapeleraService;
use App\Services\SafeDeleteService;
use App\Support\SigemReportExporter;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CorreccionesClienteTecNMTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $ssUser;

    private Departamento $depto;

    private Area $area;

    private Material $material;

    private Receptor $receptor;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['name' => RoleEnum::ADMIN->value, 'guard_name' => 'web']);
        $ssRole = Role::firstOrCreate(['name' => RoleEnum::SERVICIO_SOCIAL->value, 'guard_name' => 'web']);
        $permAdmin = Permission::firstOrCreate(['name' => RoleEnum::PERM_ACCESS_ADMIN, 'guard_name' => 'web']);
        $permSS = Permission::firstOrCreate(['name' => RoleEnum::PERM_ACCESS_SERVICIO, 'guard_name' => 'web']);
        foreach ([
            'mantenimiento.ver',
            'mantenimiento.crear',
            'mantenimiento.editar',
            'mantenimiento.autorizar',
            'mantenimiento.completar',
            'solicitudes.ver',
            'solicitudes.crear',
            'solicitudes.editar',
            'solicitudes.autorizar',
            'inventario.ver',
        ] as $permName) {
            $p = Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
            $adminRole->givePermissionTo($p);
            if (in_array($permName, ['mantenimiento.ver', 'mantenimiento.crear', 'mantenimiento.editar', 'solicitudes.ver', 'solicitudes.crear', 'inventario.ver'], true)) {
                $ssRole->givePermissionTo($p);
            }
        }
        $adminRole->givePermissionTo([$permAdmin, $permSS]);
        $ssRole->givePermissionTo([$permSS]);

        $this->admin = User::factory()->create([
            'name' => 'Admin Cliente',
            'tipo_usuario' => RoleEnum::ADMIN->value,
            'activo' => true,
        ]);
        $this->admin->assignRole($adminRole);

        $this->ssUser = User::factory()->create([
            'name' => 'Alumno Cliente',
            'tipo_usuario' => RoleEnum::SERVICIO_TIPO,
            'activo' => true,
        ]);
        $this->ssUser->assignRole($ssRole);

        $this->depto = Departamento::create(['nombre' => 'Sistemas Cliente', 'encargado' => 'Ing. Titular']);
        $this->area = Area::create(['nombre' => 'Lab Cliente', 'id_departamento' => $this->depto->id_departamento]);
        $tipo = TipoMaterial::create(['nombre' => 'Equipo Cliente']);
        $marca = MarcaMaterial::create(['nombre' => 'HP Cliente']);
        $unidad = UnidadMedida::create(['nombre' => 'Pieza Cliente', 'abreviatura' => 'pza']);

        $this->material = Material::create([
            'nombre' => 'PC Cliente',
            'id_tipodematerial' => $tipo->id_tipodematerial,
            'id_marca' => $marca->id_marca,
            'id_unidad' => $unidad->id_unidad,
            'stock_actual' => 10,
            'stock_minimo' => 1,
        ]);

        $this->receptor = Receptor::create([
            'nombre' => 'Carlos',
            'apellido_paterno' => 'Mendoza',
            'tipo' => 'Docente',
            'id_area' => $this->area->id_area,
        ]);
    }

    private function crearEquipo(array $overrides = []): Inventario
    {
        static $seq = 1;
        $n = $seq++;

        return Inventario::create(array_merge([
            'id_producto' => $this->material->id_producto,
            'id_usuario' => $this->admin->id,
            'fecha_registro' => now()->toDateString(),
            'codigo' => sprintf('CLI-%04d', $n),
            'num_serie' => sprintf('SN-CLI-%04d', $n),
            'estado' => EstadoInventario::Disponible->value,
            'estado_registro' => 'Aprobado',
            'aprobado' => true,
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
            'aula' => 'E204',
            'tipo_propiedad' => 'Propio',
        ], $overrides));
    }

    // =========================================================================
    // BLOQUE 2: Quitar columna AULA de tabla de Inventario
    // =========================================================================

    public function test_b2_dashboard_admin_y_ss_no_muestran_columna_aula(): void
    {
        $this->crearEquipo(['aula' => 'E204']);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $htmlAdmin = Livewire::test(AdminDashboard::class)->html();
        $this->assertStringNotContainsString("sortBy('aula')", $htmlAdmin);
        $this->assertStringNotContainsString('tableColumnSearches.aula', $htmlAdmin);

        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));
        $htmlSS = Livewire::test(SSDashboard::class)->html();
        $this->assertStringNotContainsString("sortBy('aula')", $htmlSS);
        $this->assertStringNotContainsString('tableColumnSearches.aula', $htmlSS);
    }

    public function test_b2_inventario_table_schema_no_incluye_aula_pero_infolist_si(): void
    {
        $colNames = array_map(fn ($col) => $col->getName(), InventarioTableSchema::getColumns());
        $this->assertNotContains('aula', $colNames);

        $infolistSource = file_get_contents(app_path('Filament/Resources/InventarioResource/Schemas/InfolistSchema.php'));
        $this->assertNotFalse($infolistSource);
        $this->assertStringContainsString('aula_display', $infolistSource);
    }

    public function test_b2_busqueda_global_dashboard_encuentra_equipos_por_aula(): void
    {
        $eqBuscado = $this->crearEquipo(['codigo' => 'CLI-AULA-1', 'aula' => 'Z999']);
        $this->crearEquipo(['codigo' => 'CLI-AULA-2', 'aula' => 'B101']);

        $ids = InventarioResource::obtenerInventariosDashboardQuery(['busqueda' => 'Z999'])
            ->pluck('id_inventario')
            ->all();

        $this->assertSame([$eqBuscado->id_inventario], $ids);
    }

    // =========================================================================
    // BLOQUE 3: Pestañas Activas / Completadas / Todas en Solicitudes y Mantto
    // =========================================================================

    public function test_b3_solicitudes_separa_activas_incluyendo_autorizado_y_completadas(): void
    {
        $solPendiente = Solicitud::create([
            'id_usuario' => $this->ssUser->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoSolicitud::Pendiente->value,
        ]);
        $solAutorizada = Solicitud::create([
            'id_usuario' => $this->ssUser->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::AsignacionTemporal->value,
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoSolicitud::Autorizado->value,
        ]);
        $solCompletada = Solicitud::create([
            'id_usuario' => $this->ssUser->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoSolicitud::Completado->value,
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Default = 'activas': muestra Pendiente + Autorizado, oculta Completado
        $comp = Livewire::test(ListSolicituds::class)
            ->assertSet('activeTab', 'activas')
            ->assertCanSeeTableRecords([$solPendiente, $solAutorizada])
            ->assertCanNotSeeTableRecords([$solCompletada]);

        // Tab 'completadas': muestra solo Completado
        $comp->set('activeTab', 'completadas')
            ->assertCanSeeTableRecords([$solCompletada])
            ->assertCanNotSeeTableRecords([$solPendiente, $solAutorizada]);

        // Tab 'todas': muestra las 3
        $comp->set('activeTab', 'todas')
            ->assertCanSeeTableRecords([$solPendiente, $solAutorizada, $solCompletada]);
    }

    public function test_b3_mantenimiento_separa_activos_y_completados_y_ss_hereda_tabs(): void
    {
        $eq1 = $this->crearEquipo();
        $eq2 = $this->crearEquipo();

        $mantActivo = Mantenimiento::create([
            'id_inventario' => $eq1->id_inventario,
            'id_usuario_solicita' => $this->ssUser->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Servicio Social',
            'nombre_tecnico' => 'Alumno Cliente',
            'descripcion_falla' => 'Falla activa',
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoMantenimiento::EnProceso->value,
        ]);
        $mantCerrado = Mantenimiento::create([
            'id_inventario' => $eq2->id_inventario,
            'id_usuario_solicita' => $this->ssUser->id,
            'tipo_mantenimiento' => 'Preventivo',
            'tipo_servicio' => 'Servicio Social',
            'nombre_tecnico' => 'Alumno Cliente',
            'descripcion_falla' => 'Falla cerrada',
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoMantenimiento::Completado->value,
        ]);

        // Admin
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ListMantenimientos::class)
            ->assertSet('activeTab', 'activos')
            ->assertCanSeeTableRecords([$mantActivo])
            ->assertCanNotSeeTableRecords([$mantCerrado])
            ->set('activeTab', 'completados')
            ->assertCanSeeTableRecords([$mantCerrado])
            ->assertCanNotSeeTableRecords([$mantActivo]);

        // SS hereda tabs automáticamente respetando su scope
        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));
        Livewire::test(SSListMantenimientos::class)
            ->assertSet('activeTab', 'activos')
            ->assertCanSeeTableRecords([$mantActivo])
            ->assertCanNotSeeTableRecords([$mantCerrado]);
    }

    public function test_b3_table_search_en_url_abre_en_tab_todas_para_encontrar_registros_cerrados(): void
    {
        $solCerrada = Solicitud::create([
            'id_usuario' => $this->ssUser->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoSolicitud::Completado->value,
        ]);
        $folio = 'FOLIO-' . str_pad((string) $solCerrada->id_solicitud, 5, '0', STR_PAD_LEFT);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams(['tableSearch' => $folio])
            ->test(ListSolicituds::class)
            ->assertSet('activeTab', 'todas')
            ->assertCanSeeTableRecords([$solCerrada]);
    }

    public function test_b3_filtrar_estado_cerrado_en_columna_cambia_automaticamente_a_todas(): void
    {
        $solCerrada = Solicitud::create([
            'id_usuario' => $this->ssUser->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoSolicitud::Completado->value,
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ListSolicituds::class)
            ->assertSet('activeTab', 'activas')
            ->set('tableColumnSearches.estado', EstadoSolicitud::Completado->value)
            ->assertSet('activeTab', 'todas')
            ->assertCanSeeTableRecords([$solCerrada]);
    }

    // =========================================================================
    // BLOQUE 4: "Requieren atención" accionable + Botones Dashboard + Badges
    // =========================================================================

    public function test_b4_kpi_requieren_atencion_muestra_total_correcto_sin_pills_y_select_sincronizado(): void
    {
        $eqBaja = $this->crearEquipo(['estado' => EstadoInventario::SolicitudDeBaja->value]);
        $eqCambio = $this->crearEquipo(['estado' => EstadoInventario::CambioDeArea->value]);
        $eqDanado = $this->crearEquipo(['estado' => EstadoInventario::Danado->value]);
        $eqAltaSS = $this->crearEquipo(['estado_registro' => 'Pendiente', 'aprobado' => false]);

        SigemReportExporter::clearCache();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $comp = Livewire::test(AdminDashboard::class);
        $html = $comp->html();

        // Diseño simple sin pills + texto descriptivo + conteo total (4 = 1 baja + 1 cambio + 1 dañado + 1 alta SS)
        $this->assertStringNotContainsString('sigem-kpi-desglose', $html);
        $this->assertStringNotContainsString('sigem-kpi-pill', $html);
        $this->assertStringContainsString('cambios de área, solicitudes de baja y altas pendientes', $html);
        $this->assertStringContainsString('value="__requieren_atencion__"', $html);
        $this->assertStringContainsString('value="__pendientes_aprobacion__"', $html);

        // Filtrar altas por aprobar retorna solo el equipo de SS pendiente
        $comp->call('filtrarKPI', '__pendientes_aprobacion__');
        $idsPendientes = $comp->instance()->getFilteredTableQuery()->pluck('id_inventario')->all();
        $this->assertSame([$eqAltaSS->id_inventario], $idsPendientes);

        // Clic directo en KPI filtra los 4 equipos que requieren atención (incluyendo alta SS pendiente)
        $comp->call('filtrarRequierenAtencionDirecto');
        $idsAtencion = $comp->instance()->getFilteredTableQuery()->pluck('id_inventario')->all();
        $this->assertContains($eqBaja->id_inventario, $idsAtencion);
        $this->assertContains($eqCambio->id_inventario, $idsAtencion);
        $this->assertContains($eqDanado->id_inventario, $idsAtencion);
        $this->assertContains($eqAltaSS->id_inventario, $idsAtencion);
    }

    public function test_b4_dashboard_incluye_acciones_aprobar_alta_cambio_y_baja_en_slide_over(): void
    {
        $eqAlta = $this->crearEquipo(['estado_registro' => 'Pendiente', 'aprobado' => false]);
        $eqBaja = $this->crearEquipo(['estado' => EstadoInventario::SolicitudDeBaja->value]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Slide-over de alta pendiente muestra Aprobar alta y Rechazar alta
        Livewire::test(AdminDashboard::class)
            ->mountAction('verEquipo', ['id' => $eqAlta->id_inventario, 'record' => $eqAlta->id_inventario])
            ->assertSee('Aprobar alta')
            ->assertSee('Rechazar alta');

        // Slide-over de solicitud de baja muestra Aprobar baja y Rechazar baja
        Livewire::test(AdminDashboard::class)
            ->mountAction('verEquipo', ['id' => $eqBaja->id_inventario, 'record' => $eqBaja->id_inventario])
            ->assertSee('Aprobar baja')
            ->assertSee('Rechazar baja');
    }

    public function test_b4_badges_de_sidebar_solo_se_muestran_en_admin_y_no_en_ss(): void
    {
        $eq = $this->crearEquipo();
        Solicitud::create([
            'id_usuario' => $this->ssUser->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoSolicitud::Pendiente->value,
        ]);
        Mantenimiento::create([
            'id_inventario' => $eq->id_inventario,
            'id_usuario_solicita' => $this->ssUser->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Servicio Social',
            'nombre_tecnico' => 'Alumno Cliente',
            'descripcion_falla' => 'Pendiente badge',
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoMantenimiento::PendienteRevisionAdmin->value,
        ]);

        SigemReportExporter::clearCache();
        Cache::flush();

        $this->assertSame('1', SolicitudResource::getNavigationBadge());
        $this->assertSame('1', MantenimientoResource::getNavigationBadge());

        // Servicio Social NO hereda badges globales de Admin
        $this->assertNull(SSSolicitudResource::getNavigationBadge());
        $this->assertNull(SSMantenimientoResource::getNavigationBadge());
    }

    // =========================================================================
    // BLOQUE 5: Catálogo Tipo de Receptor + botón "+" inline
    // =========================================================================

    public function test_b5_migracion_siembra_6_tipos_iniciales_y_permite_guardar_coordinador_sin_error_enum(): void
    {
        foreach (['Docente', 'Administrativo', 'Auxiliar', 'Alumno', 'Externo', 'Coordinador'] as $nombre) {
            $this->assertDatabaseHas('tipo_receptor', ['nombre' => $nombre]);
        }

        $coordinador = TipoReceptor::where('nombre', 'Coordinador')->firstOrFail();

        $rec = Receptor::create([
            'nombre' => 'Laura',
            'apellido_paterno' => 'Gomez',
            'id_tipo_receptor' => $coordinador->id_tipo_receptor,
            'id_area' => $this->area->id_area,
        ]);

        $this->assertSame('Coordinador', $rec->fresh()->tipo);
        $this->assertSame($coordinador->id_tipo_receptor, $rec->fresh()->id_tipo_receptor);
    }

    public function test_b5_sincronizacion_bidireccional_y_cascada_de_renombre_tipo_receptor(): void
    {
        // Crear tipo personalizado nuevo (antes fallaba por ENUM)
        $investigador = TipoReceptor::create(['nombre' => 'Investigador Titular', 'activo' => true]);

        $rec1 = Receptor::create([
            'nombre' => 'Dr. Ernesto',
            'apellido_paterno' => 'Ruiz',
            'id_tipo_receptor' => $investigador->id_tipo_receptor,
            'id_area' => $this->area->id_area,
        ]);
        $this->assertSame('Investigador Titular', $rec1->fresh()->tipo);

        // Renombrar en catálogo propaga automáticamente a receptor.tipo
        $investigador->update(['nombre' => 'Investigador SNI']);
        $this->assertSame('Investigador SNI', $rec1->fresh()->tipo);

        // Ruta legacy: crear pasando solo string 'tipo' sincroniza id_tipo_receptor
        $recLegacy = Receptor::create([
            'nombre' => 'Ana',
            'apellido_paterno' => 'Torres',
            'tipo' => 'Jefe de Laboratorio',
            'id_area' => $this->area->id_area,
        ]);
        $this->assertNotNull($recLegacy->fresh()->id_tipo_receptor);
        $this->assertDatabaseHas('tipo_receptor', ['nombre' => 'Jefe de Laboratorio']);
    }

    public function test_b5_permisos_tipo_receptor_admin_crea_y_ss_solo_lectura(): void
    {
        $tipo = TipoReceptor::firstOrFail();

        $this->assertTrue($this->admin->can('viewAny', TipoReceptor::class));
        $this->assertTrue($this->admin->can('create', TipoReceptor::class));
        $this->assertTrue($this->admin->can('update', $tipo));
        $this->assertTrue($this->admin->can('delete', $tipo));

        $this->assertTrue($this->ssUser->can('viewAny', TipoReceptor::class));
        $this->assertTrue($this->ssUser->can('view', $tipo));
        $this->assertFalse($this->ssUser->can('create', TipoReceptor::class));
        $this->assertFalse($this->ssUser->can('update', $tipo));
        $this->assertFalse($this->ssUser->can('delete', $tipo));
    }

    public function test_b5_safe_delete_papelera_y_catalogos_integran_tipo_receptor(): void
    {
        $this->assertArrayHasKey('tipo_receptor', PapeleraService::MODELOS);
        $this->assertCount(11, PapeleraService::MODELOS);

        $tipoUsado = TipoReceptor::create(['nombre' => 'Tipo En Uso', 'activo' => true]);
        Receptor::create([
            'nombre' => 'Pedro',
            'apellido_paterno' => 'Cruz',
            'id_tipo_receptor' => $tipoUsado->id_tipo_receptor,
            'id_area' => $this->area->id_area,
        ]);

        // SafeDelete bloquea eliminar si tiene receptores asociados
        $motivo = SafeDeleteService::verificar($tipoUsado);
        $this->assertNotNull($motivo);
        $this->assertStringContainsString('1 receptores', $motivo);

        // Tipo sin uso sí puede eliminarse y restaurarse desde Papelera
        $tipoLibre = TipoReceptor::create(['nombre' => 'Tipo Libre Temporal', 'activo' => true]);
        $this->assertNull(SafeDeleteService::verificar($tipoLibre));
        $tipoLibre->delete();

        $enPapelera = PapeleraService::obtenerEliminados('tipo_receptor');
        $this->assertSame(1, $enPapelera['total']);
        $this->assertTrue(PapeleraService::restaurar('tipo_receptor', $tipoLibre->id_tipo_receptor));
        $this->assertNull($tipoLibre->fresh()->deleted_at);

        // ConfiguracionPage (Admin) y CatalogosPage (SS) exponen tipos_receptor
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ConfiguracionPage::class)
            ->call('setCatalogo', 'tipos_receptor')
            ->assertSee('Coordinador')
            ->assertSee('Tipos de receptor');

        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));
        Livewire::test(CatalogosPage::class)
            ->call('setCatalogo', 'tipos_receptor')
            ->assertSee('Coordinador');

        $conteos = ConfigCatalogosService::getConteosCatalogos();
        $this->assertArrayHasKey('tipos_receptor', $conteos);
        $this->assertGreaterThanOrEqual(6, $conteos['tipos_receptor']);
    }

    public function test_b2_excel_export_conserva_columna_aula_para_auditorias(): void
    {
        $exporterSource = file_get_contents(app_path('Support/SigemExcelExporter.php'));
        $this->assertNotFalse($exporterSource);
        $this->assertStringContainsString("'Aula'", $exporterSource);
    }

    public function test_b3_mantenimiento_table_search_en_url_abre_en_tab_todos(): void
    {
        $eq = $this->crearEquipo(['codigo' => 'CLI-MANT-CERR']);
        $mantCerrado = Mantenimiento::create([
            'id_inventario' => $eq->id_inventario,
            'id_usuario_solicita' => $this->ssUser->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Servicio Social',
            'nombre_tecnico' => 'Alumno Cliente',
            'descripcion_falla' => 'Falla histórica',
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoMantenimiento::Completado->value,
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::withQueryParams(['tableSearch' => 'CLI-MANT-CERR'])
            ->test(ListMantenimientos::class)
            ->assertSet('activeTab', 'todos')
            ->assertCanSeeTableRecords([$mantCerrado]);
    }

    public function test_b3_solicitudes_ss_hereda_tabs_y_aisla_conteos_a_registros_propios(): void
    {
        $solPropia = Solicitud::create([
            'id_usuario' => $this->ssUser->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoSolicitud::Pendiente->value,
        ]);
        $solAdmin = Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoSolicitud::Pendiente->value,
        ]);

        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        Livewire::test(SSListSolicituds::class)
            ->assertSet('activeTab', 'activas')
            ->assertCanSeeTableRecords([$solPropia])
            ->assertCanNotSeeTableRecords([$solAdmin]);
    }

    public function test_b4_aprobar_alta_ss_desde_dashboard_actualiza_estado_registro(): void
    {
        $eqAlta = $this->crearEquipo(['estado_registro' => 'Pendiente', 'aprobado' => false]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(AdminDashboard::class)
            ->mountAction('verEquipo', ['id' => $eqAlta->id_inventario, 'record' => $eqAlta->id_inventario])
            ->call('mountAction', 'aprobar_alta_dash')
            ->call('callMountedAction');

        $eqAlta->refresh();
        $this->assertTrue((bool) $eqAlta->aprobado);
        $this->assertSame('Aprobado', $eqAlta->estado_registro);
    }

    public function test_b4_aprobar_baja_y_reactivar_desde_dashboard_funcionan(): void
    {
        $eqBaja = $this->crearEquipo([
            'estado' => EstadoInventario::SolicitudDeBaja->value,
            'motivo_baja' => 'Obsolescencia',
            'observaciones_baja' => 'Prueba dashboard',
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(AdminDashboard::class)
            ->mountAction('verEquipo', ['id' => $eqBaja->id_inventario, 'record' => $eqBaja->id_inventario])
            ->call('mountAction', 'aprobar_baja_dash')
            ->call('callMountedAction');

        $this->assertSame(EstadoInventario::DadoDeBaja->value, $eqBaja->fresh()->estado);

        Livewire::test(AdminDashboard::class)
            ->mountAction('verEquipo', ['id' => $eqBaja->id_inventario, 'record' => $eqBaja->id_inventario])
            ->call('mountAction', 'reactivar_equipo_dash')
            ->call('callMountedAction');

        $this->assertSame(EstadoInventario::Disponible->value, $eqBaja->fresh()->estado);
    }

    public function test_b5_receptor_schema_define_select_id_tipo_receptor_con_creacion_inline_solo_admin(): void
    {
        $schemaSource = file_get_contents(app_path('Filament/Resources/ReceptorResource/Schemas/ReceptorSchema.php'));
        $this->assertNotFalse($schemaSource);
        $this->assertStringContainsString("Select::make('id_tipo_receptor')", $schemaSource);
        $this->assertStringContainsString('->createOptionForm([', $schemaSource);
        $this->assertStringContainsString("can('create', TipoReceptor::class)", $schemaSource);
    }

    public function test_b5_create_option_tipo_receptor_crea_tipo_rechaza_papelera_y_bloquea_ss(): void
    {
        $sections = \App\Filament\Resources\ReceptorResource\Schemas\ReceptorSchema::getFormSchema();
        $selectTipo = null;
        foreach ($sections[0]->getChildComponents() as $comp) {
            if (method_exists($comp, 'getName') && $comp->getName() === 'id_tipo_receptor') {
                $selectTipo = $comp;
                break;
            }
        }
        $this->assertNotNull($selectTipo);

        $createClosure = (new \ReflectionProperty($selectTipo, 'createOptionUsing'))->getValue($selectTipo);
        $this->assertIsCallable($createClosure);

        // Admin crea tipo nuevo
        $this->actingAs($this->admin);
        $nuevoId = $createClosure(['nombre' => 'Coordinador Académico']);
        $this->assertGreaterThan(0, $nuevoId);
        $this->assertDatabaseHas('tipo_receptor', ['id_tipo_receptor' => $nuevoId, 'nombre' => 'Coordinador Académico']);

        // Duplicado en Papelera lanza ValidationException
        TipoReceptor::find($nuevoId)?->delete();
        try {
            $createClosure(['nombre' => 'Coordinador Académico']);
            $this->fail('Debió rechazar tipo existente en Papelera.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertStringContainsString('Papelera', collect($e->errors())->flatten()->first());
        }

        // SS recibe 403 al intentar crear inline
        $this->actingAs($this->ssUser);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $createClosure(['nombre' => 'Tipo No Autorizado SS']);
    }

    public function test_b5_filtro_dinamico_receptores_incluye_tipos_personalizados(): void
    {
        TipoReceptor::create(['nombre' => 'Subdirector', 'activo' => true]);
        $opciones = ConfigCatalogosService::getOpcionesFiltros('receptores');

        $this->assertArrayHasKey('Subdirector', $opciones['tipos_receptor']);
        $this->assertArrayHasKey('Coordinador', $opciones['tipos_receptor']);
    }
}
