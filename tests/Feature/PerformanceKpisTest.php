<?php

namespace Tests\Feature;

use App\Enums\EstadoInventario;
use App\Enums\EstadoMantenimiento;
use App\Enums\RoleEnum;
use App\Filament\Pages\Dashboard as AdminDashboard;
use App\Filament\Pages\ReportesPage;
use App\Filament\ServicioSocial\Pages\Dashboard as ServicioSocialDashboard;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\DetalleSolicitud;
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
use App\Services\ConfigBitacoraService;
use App\Services\ConfigPreferenciasService;
use App\Support\SigemExcelExporter;
use App\Support\SigemLegacyReportBuilder;
use App\Support\SigemReportExporter;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use ZipArchive;

class PerformanceKpisTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $ssUser;

    private User $ssUser2;

    private Departamento $depto;

    private Area $area;

    private Salon $salon;

    private Material $material;

    private Proveedor $proveedor;

    private Receptor $receptor;

    protected function setUp(): void
    {
        parent::setUp();

        $roleAdmin = Role::firstOrCreate(['name' => RoleEnum::ADMIN->value, 'guard_name' => 'web']);
        $roleSS = Role::firstOrCreate(['name' => RoleEnum::SERVICIO_SOCIAL->value, 'guard_name' => 'web']);

        $this->admin = User::factory()->create([
            'name' => 'Admin PK',
            'email' => 'admin.pk@tecnm.edu.mx',
            'activo' => true,
            'tipo_usuario' => RoleEnum::ADMIN->value,
        ]);
        $this->admin->assignRole($roleAdmin);

        $this->ssUser = User::factory()->create([
            'name' => 'SS Uno PK',
            'email' => 'ss1.pk@tecnm.edu.mx',
            'activo' => true,
            'tipo_usuario' => RoleEnum::SERVICIO_TIPO->value,
        ]);
        $this->ssUser->assignRole($roleSS);

        $this->ssUser2 = User::factory()->create([
            'name' => 'SS Dos PK',
            'email' => 'ss2.pk@tecnm.edu.mx',
            'activo' => true,
            'tipo_usuario' => RoleEnum::SERVICIO_TIPO->value,
        ]);
        $this->ssUser2->assignRole($roleSS);

        $this->depto = Departamento::create(['nombre' => 'Sistemas PK']);
        $this->area = Area::create([
            'nombre' => 'Lab Redes PK',
            'id_departamento' => $this->depto->id_departamento,
        ]);
        $this->salon = Salon::create([
            'nombre' => 'A-101',
            'area_id' => $this->area->id_area,
        ]);

        $marca = MarcaMaterial::firstOrCreate(['nombre' => 'Dell PK']);
        $tipo = TipoMaterial::firstOrCreate(['nombre' => 'Computadora PK']);
        $unidad = UnidadMedida::firstOrCreate(['nombre' => 'Pieza PK']);

        $this->material = Material::create([
            'nombre' => 'OptiPlex PK',
            'id_marca' => $marca->id_marca,
            'id_tipodematerial' => $tipo->id_tipodematerial,
            'id_unidad' => $unidad->id_unidad,
            'stock_minimo' => 2,
        ]);

        $this->proveedor = Proveedor::create([
            'nombre_empresa' => 'Proveedor Rentas PK',
            'rfc' => 'PRK260101AB1',
            'activo' => true,
        ]);

        $this->receptor = Receptor::create([
            'nombre' => 'Laura',
            'apellido_paterno' => 'Méndez',
            'apellido_materno' => 'Cruz',
            'id_area' => $this->area->id_area,
            'email' => 'laura.pk@tecnm.edu.mx',
            'num_control' => 'E20020001',
        ]);

        SigemReportExporter::clearCache();
    }

    private function crearEquipo(array $overrides = []): Inventario
    {
        $seq = strtoupper(substr(md5(uniqid((string) mt_rand(), true)), 0, 6));

        return Inventario::create(array_merge([
            'id_producto' => $this->material->id_producto,
            'id_usuario' => $this->admin->id,
            'codigo' => "PK-EQ-{$seq}",
            'num_serie' => "SN-PK-{$seq}",
            'estado' => EstadoInventario::Disponible->value,
            'estado_registro' => 'Aprobado',
            'aprobado' => true,
            'tipo_propiedad' => 'Propio',
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
            'salon_id' => $this->salon->id,
            'fecha_registro' => now(),
        ], $overrides));
    }

    // =========================================================================
    // GRUPO 1: N+1 y Caché (PK-01, PK-02, PK-07)
    // =========================================================================

    public function test_pk01_receptor_nombre_usa_mapa_cacheado_no_receptor_find_por_equipo(): void
    {
        $equipos = [];
        for ($i = 0; $i < 10; $i++) {
            $equipos[] = $this->crearEquipo([
                'especificaciones' => ['id_receptor' => $this->receptor->id_receptor],
            ]);
        }

        SigemReportExporter::clearCache();
        DB::flushQueryLog();
        DB::enableQueryLog();

        foreach ($equipos as $eq) {
            $this->assertSame('Laura Méndez Cruz', $eq->receptor_nombre);
        }

        $queriesReceptor = collect(DB::getQueryLog())
            ->filter(fn (array $q) => str_contains(strtolower($q['query']), 'from `receptor`') || str_contains(strtolower($q['query']), 'from "receptor"'))
            ->count();
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(1, $queriesReceptor, 'receptor_nombre debe usar mapa cacheado (máx 1 query en vez de N).');
    }

    public function test_pk01_reporte_con_50_equipos_ejecuta_menos_de_5_queries_de_receptor(): void
    {
        SigemReportExporter::$deferCacheInvalidation = true;
        try {
            for ($i = 0; $i < 50; $i++) {
                $this->crearEquipo([
                    'especificaciones' => ['id_receptor' => $this->receptor->id_receptor],
                ]);
            }
        } finally {
            SigemReportExporter::$deferCacheInvalidation = false;
            SigemReportExporter::clearCache();
        }

        $this->actingAs($this->admin);
        DB::flushQueryLog();
        DB::enableQueryLog();

        $rep = SigemReportExporter::getReportData('inventario_general');

        $queriesReceptor = collect(DB::getQueryLog())
            ->filter(fn (array $q) => str_contains(strtolower($q['query']), 'from `receptor`') || str_contains(strtolower($q['query']), 'from "receptor"'))
            ->count();
        DB::disableQueryLog();

        $this->assertCount(50, $rep['rows']);
        $this->assertSame('Laura Méndez Cruz', $rep['rows'][0][9]);
        $this->assertLessThan(5, $queriesReceptor, 'El reporte con 50 equipos NO debe disparar N+1 sobre receptor.');
    }

    public function test_pk02_cache_expirado_se_limpia_con_schedule_y_clear_cache(): void
    {
        $events = collect(app(Schedule::class)->events());
        $pruneEvent = $events->first(fn ($ev) => str_contains((string) $ev->description, 'sigem-cache-prune'));
        $this->assertNotNull($pruneEvent, 'Debe existir la tarea programada sigem-cache-prune en routes/console.php.');

        $cacheTable = config('cache.stores.database.table', 'cache');
        if (Schema::hasTable($cacheTable)) {
            DB::table($cacheTable)->insert([
                'key' => 'sigem_test_expired_entry_' . uniqid(),
                'value' => serialize('stale'),
                'expiration' => time() - 120,
            ]);

            $prevDriver = config('cache.default');
            config(['cache.default' => 'database']);
            try {
                SigemReportExporter::clearCache();
            } finally {
                config(['cache.default' => $prevDriver]);
            }

            $restantes = DB::table($cacheTable)->where('expiration', '<=', time())->count();
            $this->assertSame(0, $restantes, 'clearCache() debe depurar entradas expiradas en tabla cache.');
        }
    }

    public function test_pk07_cache_key_incluye_scope_rol_usuario_y_fecha(): void
    {
        $hoy = now()->toDateString();

        $this->actingAs($this->admin);
        $keyAdmin = SigemReportExporter::buildReportCacheKey('inventario_general');
        $this->assertStringContainsString('_admin_', $keyAdmin);
        $this->assertStringContainsString("_{$hoy}_", $keyAdmin);

        $this->actingAs($this->ssUser);
        $keySS1 = SigemReportExporter::buildReportCacheKey('inventario_general');
        $this->assertStringContainsString("_ss_{$this->ssUser->id}_", $keySS1);
        $this->assertStringContainsString("_{$hoy}_", $keySS1);
        $this->assertNotSame($keyAdmin, $keySS1);
    }

    public function test_pk07_historico_entregas_filtra_por_usuario_para_ss(): void
    {
        $solSS1 = Solicitud::create([
            'id_usuario' => $this->ssUser->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Permanente',
            'estado' => 'Autorizado',
            'fecha_solicitud' => now(),
            'observaciones' => 'Entrega SS1',
        ]);
        $solSS2 = Solicitud::create([
            'id_usuario' => $this->ssUser2->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Permanente',
            'estado' => 'Autorizado',
            'fecha_solicitud' => now(),
            'observaciones' => 'Entrega SS2',
        ]);
        SigemReportExporter::clearCache();

        $this->actingAs($this->admin);
        $repAdmin = SigemReportExporter::getReportData('historico_entregas');
        $this->assertCount(2, $repAdmin['rows']);

        $this->actingAs($this->ssUser);
        $repSS1 = SigemReportExporter::getReportData('historico_entregas');
        $this->assertCount(1, $repSS1['rows']);
        $this->assertStringContainsString('#' . $solSS1->id_solicitud, $repSS1['rows'][0][2]);

        $this->actingAs($this->ssUser2);
        $repSS2 = SigemReportExporter::getReportData('historico_entregas');
        $this->assertCount(1, $repSS2['rows']);
        $this->assertStringContainsString('#' . $solSS2->id_solicitud, $repSS2['rows'][0][2]);
    }

    // =========================================================================
    // GRUPO 2: Exactitud KPI (PK-03, PK-04, PK-05, PK-09, PK-16)
    // =========================================================================

    public function test_pk03_dashboard_parciales_suman_total_incluyendo_reasignado_devuelto_y_no_aprobados(): void
    {
        $this->crearEquipo(['estado' => EstadoInventario::Disponible->value, 'estado_registro' => 'Aprobado']);
        $this->crearEquipo(['estado' => EstadoInventario::Asignado->value, 'estado_registro' => 'Aprobado']);
        $this->crearEquipo(['estado' => EstadoInventario::EnMantenimiento->value, 'estado_registro' => 'Aprobado']);
        $this->crearEquipo(['estado' => EstadoInventario::Danado->value, 'estado_registro' => 'Aprobado']);
        $this->crearEquipo(['estado' => EstadoInventario::SolicitudDeBaja->value, 'estado_registro' => 'Aprobado']);
        $this->crearEquipo(['estado' => EstadoInventario::CambioDeArea->value, 'estado_registro' => 'Aprobado']);
        $this->crearEquipo(['estado' => EstadoInventario::DadoDeBaja->value, 'estado_registro' => 'Aprobado']);
        $this->crearEquipo(['estado' => EstadoInventario::Reasignado->value, 'estado_registro' => 'Aprobado']);
        $this->crearEquipo(['estado' => EstadoInventario::DevueltoAProveedor->value, 'estado_registro' => 'Aprobado']);
        $this->crearEquipo(['estado' => EstadoInventario::Disponible->value, 'estado_registro' => 'Pendiente', 'aprobado' => false]);
        $this->crearEquipo(['estado' => EstadoInventario::Disponible->value, 'estado_registro' => 'Rechazado', 'aprobado' => false]);

        SigemReportExporter::clearCache();
        $this->actingAs($this->admin);

        $dash = new class extends AdminDashboard
        {
            public function exposeAdminStats(): array
            {
                return $this->obtenerEstadisticasAdmin();
            }
        };
        $stats = $dash->exposeAdminStats();

        $this->assertSame(11, $stats['totalActivos']);
        $this->assertSame(1, $stats['inventarioDisponibles']);
        $this->assertSame(2, $stats['inventarioOtrosEstados']); // Reasignado + Devuelto a Proveedor
        $this->assertSame(2, $stats['inventarioNoAprobados']); // Pendiente + Rechazado

        $sumaParciales = $stats['inventarioDisponibles']
            + $stats['inventarioAsignados']
            + $stats['inventarioEnMantenimiento']
            + $stats['inventarioDanados']
            + $stats['inventarioSolicitudesBaja']
            + $stats['inventarioSolicitudesCambioArea']
            + $stats['inventarioDadosDeBaja']
            + $stats['inventarioOtrosEstados']
            + $stats['inventarioNoAprobados'];

        $this->assertSame($stats['totalActivos'], $sumaParciales);
    }

    public function test_pk03_admin_y_ss_usan_mismo_criterio_estado_registro_aprobado(): void
    {
        $this->crearEquipo(['estado' => EstadoInventario::Disponible->value, 'estado_registro' => 'Aprobado']);
        $this->crearEquipo(['estado' => EstadoInventario::Disponible->value, 'estado_registro' => 'Pendiente', 'aprobado' => false]);
        $this->crearEquipo(['estado' => EstadoInventario::Asignado->value, 'estado_registro' => 'Aprobado']);
        SigemReportExporter::clearCache();

        $this->actingAs($this->admin);
        $adminDash = new class extends AdminDashboard
        {
            public function expose(): array
            {
                return $this->obtenerEstadisticasAdmin();
            }
        };
        $adminStats = $adminDash->expose();

        $this->actingAs($this->ssUser);
        $ssDash = new class extends ServicioSocialDashboard
        {
            public function expose(): array
            {
                return $this->obtenerEstadisticasServicioSocial();
            }
        };
        $ssStats = $ssDash->expose();

        foreach ([
            'totalActivos',
            'inventarioDisponibles',
            'inventarioAsignados',
            'inventarioEnMantenimiento',
            'inventarioDanados',
            'inventarioSolicitudesBaja',
            'inventarioSolicitudesCambioArea',
            'inventarioDadosDeBaja',
            'inventarioOtrosEstados',
            'inventarioNoAprobados',
        ] as $metrica) {
            $this->assertSame($adminStats[$metrica], $ssStats[$metrica], "Métrica {$metrica} debe coincidir entre Admin y SS.");
        }
    }

    public function test_pk04_equipos_mantenimiento_solo_muestra_activos_por_defecto(): void
    {
        $eqActivo = $this->crearEquipo(['codigo' => 'MANT-ACT-01', 'estado' => EstadoInventario::EnMantenimiento->value]);
        $eqHist = $this->crearEquipo(['codigo' => 'MANT-COMP-02', 'estado' => EstadoInventario::Disponible->value]);

        Mantenimiento::create([
            'id_inventario' => $eqActivo->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_servicio' => 'Personal Técnico',
            'tipo_mantenimiento' => 'Correctivo',
            'nombre_tecnico' => 'Técnico 1',
            'descripcion_falla' => 'Falla activa',
            'fecha_solicitud' => now(),
            'estado' => EstadoMantenimiento::EnProceso->value,
        ]);
        Mantenimiento::create([
            'id_inventario' => $eqHist->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_servicio' => 'Personal Técnico',
            'tipo_mantenimiento' => 'Preventivo',
            'nombre_tecnico' => 'Técnico 2',
            'descripcion_falla' => 'Ya completado',
            'fecha_solicitud' => now()->subDays(5),
            'estado' => EstadoMantenimiento::Completado->value,
        ]);
        SigemReportExporter::clearCache();

        $this->actingAs($this->admin);
        $rep = SigemLegacyReportBuilder::generar('equipos_mantenimiento', 'xlsx');

        $this->assertCount(1, $rep['rows']);
        $this->assertSame('MANT-ACT-01', $rep['rows'][0]['codigo']);
    }

    public function test_pk05_cambio_area_cuenta_estado_cambio_de_area_no_reasignado(): void
    {
        $this->crearEquipo(['estado' => EstadoInventario::CambioDeArea->value]);
        $this->crearEquipo(['estado' => EstadoInventario::CambioDeArea->value]);
        $this->crearEquipo(['estado' => EstadoInventario::Reasignado->value]);
        SigemReportExporter::clearCache();

        $this->actingAs($this->admin);
        $catRep = SigemLegacyReportBuilder::generar('inventario_categoria', 'xlsx');
        $areaRep = SigemLegacyReportBuilder::generar('equipos_area', 'xlsx');

        $this->assertSame(2, $catRep['rows'][0]['cambio_area']);
        $this->assertSame(2, $areaRep['rows'][0]['cambio_area']);
    }

    public function test_pk05_solicitud_baja_solo_cuenta_solicitud_de_baja_sin_mezclar_danado_o_dado_baja(): void
    {
        $this->crearEquipo(['codigo' => 'SOL-BAJA-1', 'estado' => EstadoInventario::SolicitudDeBaja->value]);
        $this->crearEquipo(['codigo' => 'EQ-DANADO-2', 'estado' => EstadoInventario::Danado->value]);
        $this->crearEquipo(['codigo' => 'EQ-DADO-BAJA-3', 'estado' => EstadoInventario::DadoDeBaja->value]);
        $this->crearEquipo(['codigo' => 'EQ-RECH-4', 'estado' => EstadoInventario::Disponible->value, 'estado_registro' => 'Rechazado', 'aprobado' => false]);
        SigemReportExporter::clearCache();

        $this->actingAs($this->admin);
        $repBajas = SigemLegacyReportBuilder::generar('equipos_baja_danados', 'xlsx');
        $repCat = SigemLegacyReportBuilder::generar('inventario_categoria', 'xlsx');
        $repArea = SigemLegacyReportBuilder::generar('equipos_area', 'xlsx');

        $this->assertCount(1, $repBajas['rows']);
        $this->assertSame('SOL-BAJA-1', $repBajas['rows'][0]['codigo']);
        $this->assertSame(1, $repCat['rows'][0]['solicitud_baja']);
        $this->assertSame(1, $repArea['rows'][0]['solicitud_baja']);
    }

    public function test_pk09_estadisticas_excluyen_dados_de_baja_y_devueltos_en_rentados_y_cuentan_usuarios_activos(): void
    {
        $this->crearEquipo(['tipo_propiedad' => 'Propio', 'estado' => EstadoInventario::Disponible->value]);
        $this->crearEquipo(['tipo_propiedad' => 'Rentado', 'id_proveedor' => $this->proveedor->id_proveedor, 'estado' => EstadoInventario::Asignado->value]);
        $this->crearEquipo(['tipo_propiedad' => 'Rentado', 'id_proveedor' => $this->proveedor->id_proveedor, 'estado' => EstadoInventario::DadoDeBaja->value]);
        $this->crearEquipo(['tipo_propiedad' => 'Rentado', 'id_proveedor' => $this->proveedor->id_proveedor, 'estado' => EstadoInventario::DevueltoAProveedor->value]);
        $this->crearEquipo(['tipo_propiedad' => 'Propio', 'estado' => EstadoInventario::DadoDeBaja->value]);

        User::factory()->create(['activo' => false, 'email' => 'inactivo.pk@tecnm.edu.mx']);
        SigemReportExporter::clearCache();

        $this->actingAs($this->admin);
        $propVsRent = SigemReportExporter::getReportData('estadisticas_propio_vs_rentado');
        $resumen = SigemReportExporter::getReportData('estadisticas_resumen_general');
        $resumenRentas = Inventario::resumenRentas();

        // Activos: 1 Propio + 1 Rentado = 2 (cuadra con resumenRentas['total'] = 1)
        $this->assertSame(1, $propVsRent['rows'][0][1]);
        $this->assertSame(1, $propVsRent['rows'][1][1]);
        $this->assertSame($resumenRentas['total'], $propVsRent['rows'][1][1]);

        // Resumen general: [totalEquipos=2, deptos, areas, usuariosActivos=3, propios=1, rentados=1]
        $this->assertSame(2, $resumen['rows'][0][0]);
        $this->assertSame(User::where('activo', true)->count(), $resumen['rows'][0][3]);
        $this->assertSame(1, $resumen['rows'][0][4]);
        $this->assertSame(1, $resumen['rows'][0][5]);
    }

    public function test_pk16_solicitudes_tipo_estado_usa_tipo_solicitud_no_salida_entrada(): void
    {
        foreach (['Asignacion Permanente', 'Asignacion Temporal', 'Renta Externa'] as $tipo) {
            Solicitud::create([
                'id_usuario' => $this->admin->id,
                'id_receptor' => $this->receptor->id_receptor,
                'tipo_movimiento' => $tipo,
                'estado' => 'Pendiente',
                'fecha_solicitud' => now(),
            ]);
        }
        SigemReportExporter::clearCache();

        $this->actingAs($this->admin);
        $rep = SigemLegacyReportBuilder::generar('solicitudes_tipo_estado', 'xlsx');
        $tipos = array_column($rep['rows'], 'tipo');

        $this->assertSame(['Asignación Permanente', 'Asignación Temporal', 'Renta Externa'], $tipos);
        $this->assertNotContains('Salida', $tipos);
        $this->assertNotContains('Entrada', $tipos);
        $this->assertNotContains('Traslado', $tipos);
    }

    public function test_pk16_scope_stock_bajo_usa_greatest_cero(): void
    {
        // Material con stock_minimo = 0 y sobre-compromiso (stock derivado = -2):
        // Con GREATEST(0, -2) = 0, 0 < 0 es FALSO (consistente con stock_actual = 0).
        $matCero = Material::create([
            'nombre' => 'Cable HDMI PK',
            'id_marca' => $this->material->id_marca,
            'id_tipodematerial' => $this->material->id_tipodematerial,
            'id_unidad' => $this->material->id_unidad,
            'stock_minimo' => 0,
        ]);

        $sol = Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Permanente',
            'estado' => 'Autorizado',
            'fecha_solicitud' => now(),
        ]);
        DetalleSolicitud::create([
            'id_solicitud' => $sol->id_solicitud,
            'id_producto' => $matCero->id_producto,
            'cantidad' => 2,
        ]);

        $idsStockBajo = Material::stockBajo()->pluck('material.id_producto')->all();
        $this->assertNotContains($matCero->id_producto, $idsStockBajo);
        $this->assertContains($this->material->id_producto, $idsStockBajo); // stock_minimo=2, stock=0 -> 0 < 2
    }

    public function test_pk10_extraer_receptor_en_legacy_operacion_usa_mapa_vivo_sin_json_stale(): void
    {
        $eq = $this->crearEquipo([
            'estado' => EstadoInventario::SolicitudDeBaja->value,
            'especificaciones' => ['id_receptor' => $this->receptor->id_receptor],
        ]);
        $this->receptor->update(['nombre' => 'Laura Actualizada']);
        SigemReportExporter::clearCache();

        $this->actingAs($this->admin);
        $rep = SigemLegacyReportBuilder::generar('equipos_baja_danados', 'xlsx');

        $this->assertCount(1, $rep['rows']);
        $this->assertSame('Laura Actualizada Méndez Cruz', $rep['rows'][0]['receptor']);
        $this->assertNotNull($eq->id_inventario);
    }

    // =========================================================================
    // GRUPO 3: Escalabilidad (PK-06, PK-08, PK-10, PK-12, PK-13)
    // =========================================================================

    public function test_pk06_graficas_retorna_data_loaded_false_inicialmente_y_carga_bajo_demanda(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $page = new ReportesPage();
        $page->mount();
        $page->cambiarPestanaPrincipal('graficas');

        $graficas = $page->getReportesSubpestanaActual();
        $this->assertCount(12, $graficas);

        foreach ($graficas as $g) {
            $this->assertFalse($g['data_loaded'], "La gráfica {$g['id']} debe iniciar con data_loaded=false.");
            $this->assertNull($g['chart']);
        }

        // Cargar 1 gráfica bajo demanda
        $primeraId = $graficas[0]['id'];
        $page->cargarGrafica($primeraId);

        $despues = collect($page->getReportesSubpestanaActual())->keyBy('id');
        $this->assertTrue($despues[$primeraId]['data_loaded']);
        $this->assertFalse($despues[$graficas[1]['id']]['data_loaded']);
    }

    public function test_pk08_export_excel_usa_streaming_sin_acumular_filas_y_genera_xlsx_valido(): void
    {
        for ($i = 0; $i < 15; $i++) {
            $this->crearEquipo(['codigo' => sprintf('STRM-%03d', $i + 1)]);
        }

        $source = file_get_contents(app_path('Support/SigemExcelExporter.php'));
        $this->assertStringContainsString('->lazy(500)', (string) $source);
        $this->assertStringContainsString('yield [', (string) $source);

        $this->actingAs($this->admin);
        $response = SigemExcelExporter::exportarInventario();
        $path = $response->getFile()->getPathname();

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path) === true);
        $sheetXml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($path);

        $this->assertStringContainsString('STRM-001', $sheetXml);
        $this->assertStringContainsString('STRM-015', $sheetXml);
    }

    public function test_pk10_equipos_area_usa_group_by_sql_y_no_carga_todos_los_equipos(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->crearEquipo();
        }
        SigemReportExporter::clearCache();

        $this->actingAs($this->admin);
        DB::flushQueryLog();
        DB::enableQueryLog();

        $rep = SigemLegacyReportBuilder::generar('equipos_area', 'xlsx');

        $queries = collect(DB::getQueryLog())->pluck('query')->implode("\n");
        DB::disableQueryLog();

        $this->assertCount(1, $rep['rows']);
        $this->assertSame(12, $rep['rows'][0]['total']);
        $this->assertStringContainsString('group by', strtolower($queries));
    }

    public function test_pk12_get_total_sin_filtros_usa_conteo_sql_ligero_sin_hidratar_filas(): void
    {
        for ($i = 0; $i < 8; $i++) {
            $this->crearEquipo(['estado' => EstadoInventario::SolicitudDeBaja->value]);
        }
        SigemReportExporter::clearCache();

        $this->actingAs($this->admin);
        $page = new ReportesPage();
        $page->mount();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $totalInv = $page->getTotalSinFiltrosNuevoReporte('inventario_general');
        $totalBaja = $page->getTotalSinFiltrosReportePrincipal('equipos_baja_danados');

        $queries = collect(DB::getQueryLog())
            ->filter(fn (array $q) => str_contains(strtolower($q['query']), 'from `inventario`'))
            ->pluck('query');
        DB::disableQueryLog();

        $this->assertSame(8, $totalInv);
        $this->assertSame(8, $totalBaja);
        foreach ($queries as $sql) {
            $this->assertStringContainsString('count(*)', strtolower($sql));
        }
    }

    public function test_pk13_rentas_gasto_mensual_y_mantenimiento_por_mes_usan_group_by_sql(): void
    {
        $eqRent = $this->crearEquipo([
            'tipo_propiedad' => 'Rentado',
            'id_proveedor' => $this->proveedor->id_proveedor,
            'fecha_inicio_renta' => '2026-05-10',
            'especificaciones' => ['costo_renta' => 1500.50],
        ]);
        Mantenimiento::create([
            'id_inventario' => $eqRent->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_servicio' => 'Personal Técnico',
            'tipo_mantenimiento' => 'Preventivo',
            'nombre_tecnico' => 'Téc. SQL',
            'descripcion_falla' => 'Revisión',
            'fecha_solicitud' => '2026-05-15',
            'estado' => EstadoMantenimiento::PendienteRevisionAdmin->value,
        ]);
        SigemReportExporter::clearCache();

        $this->actingAs($this->admin);
        DB::flushQueryLog();
        DB::enableQueryLog();

        $rentMes = SigemReportExporter::getReportData('rentas_gasto_mensual');
        $mantMes = SigemReportExporter::getReportData('mantenimiento_por_mes');

        $sqlAll = strtolower(collect(DB::getQueryLog())->pluck('query')->implode("\n"));
        DB::disableQueryLog();

        $this->assertCount(1, $rentMes['rows']);
        $this->assertSame('Mayo 2026', $rentMes['rows'][0][0]);
        $this->assertSame('$1,500.50 MXN', $rentMes['rows'][0][2]);
        $this->assertCount(1, $mantMes['rows']);
        $this->assertSame(['Mayo', '2026', 1], $mantMes['rows'][0]);
        $this->assertStringContainsString('group by', $sqlAll);
    }

    public function test_pk13_resumen_rentas_clasifica_en_sql_e_incluye_sin_fecha_cuadrando_total(): void
    {
        // 1 vencida
        $this->crearEquipo([
            'tipo_propiedad' => 'Rentado',
            'id_proveedor' => $this->proveedor->id_proveedor,
            'fecha_fin_renta' => now()->subDays(10),
        ]);
        // 1 por vencer
        $this->crearEquipo([
            'tipo_propiedad' => 'Rentado',
            'id_proveedor' => $this->proveedor->id_proveedor,
            'fecha_fin_renta' => now()->addDays(30),
        ]);
        // 1 vigente
        $this->crearEquipo([
            'tipo_propiedad' => 'Rentado',
            'id_proveedor' => $this->proveedor->id_proveedor,
            'fecha_fin_renta' => now()->addMonths(12),
        ]);
        // 1 vigente vía fallback fecha_registro + 3 años (sin fecha_fin_renta ni JSON)
        $this->crearEquipo([
            'tipo_propiedad' => 'Rentado',
            'id_proveedor' => $this->proveedor->id_proveedor,
            'fecha_fin_renta' => null,
            'fecha_registro' => now(),
            'especificaciones' => [],
        ]);
        SigemReportExporter::clearCache();

        $resumen = Inventario::resumenRentas();

        $this->assertSame(4, $resumen['total']);
        $this->assertSame(1, $resumen['vencidas']);
        $this->assertSame(1, $resumen['por_vencer']);
        $this->assertSame(2, $resumen['vigentes']);
        $this->assertArrayHasKey('sin_fecha', $resumen);
        $this->assertSame(0, $resumen['sin_fecha']);
        $this->assertSame(
            $resumen['total'],
            $resumen['vencidas'] + $resumen['por_vencer'] + $resumen['vigentes'] + $resumen['sin_fecha']
        );
    }

    // =========================================================================
    // GRUPO 4: Índices BD (PK-11)
    // =========================================================================

    public function test_pk11_indices_creados_en_inventario(): void
    {
        $this->assertTrue(Schema::hasIndex('inventario', 'inv_producto_estado_reg_del_idx'));
        $this->assertTrue(Schema::hasIndex('inventario', 'inv_ip_address_idx'));
        $this->assertTrue(Schema::hasIndex('inventario', 'inv_mac_address_idx'));
        $this->assertTrue(Schema::hasIndex('inventario', 'inv_del_prop_estado_idx'));
    }

    public function test_pk11_indices_creados_en_solicitud_y_detalle_solicitud(): void
    {
        $this->assertTrue(Schema::hasIndex('solicitud', 'sol_fecha_autorizacion_idx'));
        $this->assertTrue(Schema::hasIndex('solicitud', 'sol_tipo_estado_idx'));
        $this->assertTrue(Schema::hasIndex('detalle_solicitud', 'det_sol_producto_solicitud_inv_idx'));
    }

    public function test_pk11_indices_creados_en_mantenimiento(): void
    {
        $this->assertTrue(Schema::hasIndex('mantenimiento', 'mant_inventario_estado_idx'));
    }

    public function test_pk11_indices_creados_en_receptor(): void
    {
        $this->assertTrue(Schema::hasIndex('receptor', 'receptor_email_idx'));
        $this->assertTrue(Schema::hasIndex('receptor', 'receptor_num_control_idx'));
    }

    public function test_pk11_indice_creado_en_activity_log(): void
    {
        $this->assertTrue(Schema::hasIndex('activity_log', 'activity_subject_event_idx'));
    }

    // =========================================================================
    // GRUPO 5: Pulido caché y queries (PK-14, PK-15, PK-17, PK-18)
    // =========================================================================

    public function test_pk14_get_setting_cachea_ausencia_y_no_ejecuta_schema_has_table_repetidamente(): void
    {
        ConfigPreferenciasService::resetTableExistsCache();
        $key = 'pk14_inexistente_' . uniqid();

        // Primera llamada: consulta app_settings y cachea ausencia
        $v1 = ConfigPreferenciasService::getSetting($key, 'valor_default');
        $this->assertSame('valor_default', $v1);

        // Segunda llamada: 0 queries a app_settings y 0 queries a information_schema
        DB::flushQueryLog();
        DB::enableQueryLog();

        $v2 = ConfigPreferenciasService::getSetting($key, 'valor_default');
        $v3 = ConfigPreferenciasService::getSetting('otra_clave_' . uniqid(), 99);

        $log = collect(DB::getQueryLog())->pluck('query')->map(fn ($q) => strtolower($q));
        DB::disableQueryLog();

        $this->assertSame('valor_default', $v2);
        $this->assertSame(99, $v3);
        $this->assertSame(0, $log->filter(fn ($q) => str_contains($q, 'information_schema') || str_contains($q, 'show tables'))->count());
        $this->assertSame(0, $log->filter(fn ($q) => str_contains($q, 'app_settings') && str_contains($q, $key))->count());
    }

    public function test_pk15_get_bitacora_modelos_y_acciones_usan_cache(): void
    {
        $this->crearEquipo();
        SigemReportExporter::clearCache();

        // Primera invocación: puebla caché
        $modelos1 = ConfigBitacoraService::getBitacoraModelos();
        $acciones1 = ConfigBitacoraService::getBitacoraAcciones();
        $this->assertNotEmpty($acciones1);

        // Segunda invocación: 0 queries sobre activity_log
        DB::flushQueryLog();
        DB::enableQueryLog();

        $modelos2 = ConfigBitacoraService::getBitacoraModelos();
        $acciones2 = ConfigBitacoraService::getBitacoraAcciones();

        $actQueries = collect(DB::getQueryLog())
            ->filter(fn (array $q) => str_contains(strtolower($q['query']), 'activity_log'))
            ->count();
        DB::disableQueryLog();

        $this->assertSame($modelos1, $modelos2);
        $this->assertSame($acciones1, $acciones2);
        $this->assertSame(0, $actQueries);
    }

    public function test_pk15_buscar_inventario_ids_respeta_limite_defensivo(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->crearEquipo(['codigo' => sprintf('LIM-PK-%03d', $i + 1)]);
        }

        $ids = ConfigBitacoraService::buscarInventarioIds('LIM-PK-', 5);
        $this->assertCount(5, $ids);
    }

    public function test_pk17_bitacora_ultimo_evento_calcula_diff_for_humans_en_render_y_activity_invalida_cache(): void
    {
        $verAntes = SigemReportExporter::cacheVersion();

        activity()
            ->causedBy($this->admin)
            ->event('login')
            ->log('Inicio de sesión PK-17');

        $verDespues = SigemReportExporter::cacheVersion();
        $this->assertGreaterThan($verAntes, $verDespues, 'Activity::created debe invalidar el caché de reportes/dashboard.');

        $this->actingAs($this->admin);
        $dash = new class extends AdminDashboard
        {
            public function expose(): array
            {
                return $this->obtenerEstadisticasAdmin();
            }
        };

        $stats1 = $dash->expose();
        $this->assertArrayHasKey('bitacoraUltimoTimestamp', $stats1);
        $this->assertNotNull($stats1['bitacoraUltimoEvento']);

        // Avanzar el reloj 2 minutos SIN invalidar caché -> diffForHumans debe reflejar el nuevo tiempo
        $this->travel(2)->minutes();
        $stats2 = $dash->expose();
        $this->assertNotSame($stats1['bitacoraUltimoEvento'], $stats2['bitacoraUltimoEvento']);
        $this->travelBack();
    }

    public function test_pk18_resumen_rentas_no_se_ejecuta_para_ss_y_areas_filtradas_usa_cache(): void
    {
        $this->crearEquipo([
            'tipo_propiedad' => 'Rentado',
            'id_proveedor' => $this->proveedor->id_proveedor,
            'fecha_fin_renta' => now()->addDays(20),
        ]);
        SigemReportExporter::clearCache();

        $this->actingAs($this->ssUser);
        $ssDash = new class extends ServicioSocialDashboard
        {
            public function exposeComun(): array
            {
                return $this->obtenerDatosTablaYEstadoComun();
            }
        };
        $comunSS = $ssDash->exposeComun();
        $this->assertNull($comunSS['resumenRentas'], 'Servicio Social no debe recibir ni calcular resumenRentas.');

        // getAreasFiltradasProperty usa caché (2da llamada = 0 queries sobre area)
        $areas1 = $ssDash->areasFiltradas;
        $this->assertArrayHasKey('Lab Redes PK', $areas1);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $areas2 = $ssDash->areasFiltradas;
        $areaQueries = collect(DB::getQueryLog())
            ->filter(fn (array $q) => str_contains(strtolower($q['query']), 'from `area`'))
            ->count();
        DB::disableQueryLog();

        $this->assertSame($areas1, $areas2);
        $this->assertSame(0, $areaQueries);
    }
}
