<?php

namespace Tests\Feature;

use App\Enums\RoleEnum;
use App\Http\Requests\CambioAreaPdfRequest;
use App\Http\Requests\ExportReporteRequest;
use App\Listeners\VerifyPanelAccessOnLogin;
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
use App\Services\ConfigCatalogosService;
use App\Support\SigemExcelExporter;
use App\Support\SigemLegacyReportBuilder;
use App\Support\SigemPdfGenerator;
use App\Support\SigemReportExporter;
use App\Support\UbicacionHelper;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use ZipArchive;

class Fase3IteracionMediaTest extends TestCase
{
    use RefreshDatabase;

    protected function crearCatalogosBase(): array
    {
        $depto = Departamento::create(['nombre' => 'Depto Fase 3', 'encargado' => 'Jefe Fase 3']);
        $area = Area::create(['nombre' => 'Area Fase 3', 'id_departamento' => $depto->id_departamento]);
        $salon = Salon::create(['nombre' => 'F301', 'area_id' => $area->id_area]);
        $marca = MarcaMaterial::create(['nombre' => 'MarcaF3']);
        $tipo = TipoMaterial::create(['nombre' => 'CPU F3', 'familia' => 'Cómputo']);
        $unidad = UnidadMedida::create(['nombre' => 'Pieza F3']);
        $proveedor = Proveedor::create(['nombre_empresa' => 'Proveedor F3', 'activo' => 1]);
        $material = Material::create([
            'nombre' => 'Equipo Fase 3',
            'modelo' => 'F3-100',
            'id_marca' => $marca->id_marca,
            'id_tipodematerial' => $tipo->id_tipodematerial,
            'id_unidad' => $unidad->id_unidad,
            'requiere_control_individual' => 1,
            'stock_minimo' => 1,
        ]);
        $receptor = Receptor::create([
            'nombre' => 'Laura',
            'apellido_paterno' => 'Gómez',
            'apellido_materno' => null,
            'id_area' => $area->id_area,
        ]);

        return compact('depto', 'area', 'salon', 'marca', 'tipo', 'unidad', 'proveedor', 'material', 'receptor');
    }

    public function test_bloque_1_dev_04_dev_06_healthcheck_entrypoint_logging_queue_y_scheduler(): void
    {
        $this->get('/health')
            ->assertOk()
            ->assertJson([
                'status' => 'ok',
                'db' => 'ok',
            ]);

        $renderYaml = File::get(base_path('render.yaml'));
        $this->assertStringContainsString('preDeployCommand: php artisan migrate --force', $renderYaml);
        $this->assertStringContainsString('healthCheckPath: /health', $renderYaml);
        $this->assertStringContainsString('LOG_LEVEL', $renderYaml);
        $this->assertStringContainsString('QUEUE_CONNECTION', $renderYaml);

        $dockerfile = File::get(base_path('Dockerfile'));
        $this->assertStringContainsString('docker/entrypoint.sh', $dockerfile);
        $this->assertStringNotContainsString('php artisan migrate --force', $dockerfile);

        $entrypoint = File::get(base_path('docker/entrypoint.sh'));
        $this->assertStringContainsString('Listen ${PORT}', $entrypoint);
        $this->assertStringContainsString('exec apache2-foreground', $entrypoint);

        $loggingConfig = File::get(config_path('logging.php'));
        $this->assertStringNotContainsString("env('LOG_LEVEL', 'debug')", $loggingConfig);
        $this->assertStringContainsString("env('LOG_LEVEL', 'warning')", $loggingConfig);

        $queueConfig = File::get(config_path('queue.php'));
        $this->assertStringContainsString("env('QUEUE_CONNECTION', 'sync')", $queueConfig);

        $dbConfig = File::get(config_path('database.php'));
        $this->assertStringContainsString('PDO::ATTR_TIMEOUT', $dbConfig);

        $consoleRoutes = File::get(base_path('routes/console.php'));
        $this->assertStringContainsString("activitylog:clean", $consoleRoutes);
    }

    public function test_bloque_2_per_04_a_07_conteos_consolidados_bitacora_excel_streaming_y_cache_legacy(): void
    {
        $this->crearCatalogosBase();

        $conteos = ConfigCatalogosService::getConteosCatalogos();
        $this->assertSame(Departamento::count(), $conteos['departamentos']);
        $this->assertSame(Area::count(), $conteos['areas']);
        $this->assertSame(Material::count(), $conteos['materiales']);
        $this->assertSame(MarcaMaterial::count(), $conteos['marcas']);
        $this->assertSame(TipoMaterial::count(), $conteos['tipos']);
        $this->assertSame(UnidadMedida::count(), $conteos['unidades']);
        $this->assertSame(Proveedor::count(), $conteos['proveedores']);
        $this->assertSame(Receptor::count(), $conteos['receptores']);
        $this->assertSame(User::count(), $conteos['usuarios']);

        $resumenBitacora = ConfigBitacoraService::getBitacoraResumen();
        $this->assertArrayHasKey('rows', $resumenBitacora);
        $this->assertArrayHasKey('total', $resumenBitacora);
        $this->assertSame(ConfigBitacoraService::getBitacoraTotal(), $resumenBitacora['total']);

        // SigemExcelExporter streaming a archivo temporal produce un .xlsx válido
        $response = SigemExcelExporter::export(
            'Prueba Fase 3',
            ['Código', 'Equipo'],
            [['F3-001', 'Monitor <LED> & Prueba']],
            'prueba-fase3.xlsx'
        );
        $filePath = $response->getFile()->getPathname();
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($filePath) === true);
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($filePath);
        $this->assertIsString($sheetXml);
        $this->assertStringContainsString('F3-001', $sheetXml);
        $this->assertStringContainsString('Monitor', $sheetXml);

        // SigemLegacyReportBuilder cacheado y filtros sin whereDate sobre DATE
        $rep = SigemLegacyReportBuilder::generar('inventario_categoria');
        $this->assertIsArray($rep);
        $this->assertArrayHasKey('rows', $rep);

        $searchHelper = File::get(app_path('Support/IndividualSearchHelper.php'));
        $this->assertStringNotContainsString('Schema::hasTable', $searchHelper);

        $dashQuery = File::get(app_path('Services/InventarioDashboardQuery.php'));
        $this->assertStringNotContainsString("whereDate('inventario.fecha_registro'", $dashQuery);

        $solTable = File::get(app_path('Filament/Resources/SolicitudResource/Schemas/SolicitudTableSchema.php'));
        $this->assertStringNotContainsString("whereDate('fecha_solicitud'", $solTable);
    }

    public function test_bloque_3_per_08_09_cache_ubicacion_invalidacion_y_assets_huerfanos(): void
    {
        $base = $this->crearCatalogosBase();

        UbicacionHelper::clearMemoryCache();
        $ubic1 = UbicacionHelper::construir($base['depto']->id_departamento, $base['area']->id_area, $base['salon']->id);
        $this->assertStringContainsString('Depto Fase 3', $ubic1);
        $this->assertStringContainsString('Area Fase 3', $ubic1);
        $this->assertStringContainsString('Aula F301', $ubic1);

        // Invalidación atómica y diferida
        $v0 = SigemReportExporter::cacheVersion();
        SigemReportExporter::$deferCacheInvalidation = true;
        SigemReportExporter::clearCache();
        $this->assertSame($v0, SigemReportExporter::cacheVersion());
        SigemReportExporter::$deferCacheInvalidation = false;

        // Guardar modelos que antes no invalidaban caché ahora sí incrementan versión
        MarcaMaterial::create(['nombre' => 'MarcaCacheCheck']);
        $v1 = SigemReportExporter::cacheVersion();
        $this->assertGreaterThan($v0, $v1);

        Salon::create(['nombre' => 'S999', 'area_id' => $base['area']->id_area]);
        $this->assertGreaterThan($v1, SigemReportExporter::cacheVersion());

        // Caché estático de logos en SigemPdfGenerator
        $uri1 = SigemPdfGenerator::logoDataUri('images/sigem-icon.svg');
        $uri2 = SigemPdfGenerator::logoDataUri('images/sigem-icon.svg');
        $this->assertNotNull($uri1);
        $this->assertSame($uri1, $uri2);
        $this->assertNull(SigemPdfGenerator::logoDataUri('images/no-existe-fase3.png'));

        // Assets huérfanos eliminados
        $this->assertFileDoesNotExist(public_path('images/fondo.jpg'));
        $this->assertFileDoesNotExist(public_path('images/sigem-favicon.svg'));
    }

    public function test_bloque_4_bd_03_a_06_with_trashed_casts_relaciones_inversas_y_receptor_nullable(): void
    {
        $base = $this->crearCatalogosBase();

        // BD-06: receptor.apellido_materno es nullable
        $this->assertNull($base['receptor']->apellido_materno);

        // BD-06: casts de Proveedor.activo y DetalleSolicitud.cantidad
        $this->assertIsBool($base['proveedor']->fresh()->activo);

        $user = User::factory()->create(['activo' => true]);
        $inv = Inventario::create([
            'num_serie' => 'SN-F3-TRASH-01',
            'codigo' => 'F3-TRASH-01',
            'id_producto' => $base['material']->id_producto,
            'id_usuario' => $user->id,
            'id_proveedor' => $base['proveedor']->id_proveedor,
            'departamento_id' => $base['depto']->id_departamento,
            'area_id' => $base['area']->id_area,
            'salon_id' => $base['salon']->id,
            'estado' => 'Disponible',
            'estado_registro' => 'Aprobado',
            'tipo_propiedad' => 'Propio',
            'fecha_registro' => now()->toDateString(),
        ]);

        $solicitud = Solicitud::create([
            'fecha_solicitud' => now()->toDateString(),
            'estado' => 'Pendiente',
            'id_usuario' => $user->id,
            'id_receptor' => $base['receptor']->id_receptor,
            'tipo_movimiento' => 'Asignacion Temporal',
        ]);

        $detalle = DetalleSolicitud::create([
            'cantidad' => '3',
            'id_solicitud' => $solicitud->id_solicitud,
            'id_producto' => $base['material']->id_producto,
            'id_inventario' => $inv->id_inventario,
        ]);
        $this->assertIsInt($detalle->fresh()->cantidad);
        $this->assertSame(3, $detalle->fresh()->cantidad);

        $mant = Mantenimiento::create([
            'id_inventario' => $inv->id_inventario,
            'id_usuario_solicita' => $user->id,
            'nombre_tecnico' => 'Técnico Fase 3',
            'tipo_mantenimiento' => 'Preventivo',
            'tipo_servicio' => 'Personal Técnico',
            'descripcion_falla' => 'Limpieza',
            'fecha_solicitud' => now()->toDateString(),
            'estado' => \App\Enums\EstadoMantenimiento::PendienteRevisionAdmin->value,
        ]);

        // BD-06: relaciones inversas
        $this->assertInstanceOf(HasMany::class, $base['area']->inventarios());
        $this->assertInstanceOf(HasMany::class, $base['salon']->inventarios());
        $this->assertInstanceOf(HasMany::class, $base['material']->detallesSolicitud());
        $this->assertInstanceOf(HasMany::class, $inv->detallesSolicitud());
        $this->assertInstanceOf(HasMany::class, $user->mantenimientosSolicitados());

        // BD-04: belongsTo()->withTrashed() resuelve padres eliminados con SoftDeletes (registros legados en BD)
        \Illuminate\Support\Facades\DB::table('area')->where('id_area', $base['area']->id_area)->update(['deleted_at' => now()]);
        \Illuminate\Support\Facades\DB::table('receptor')->where('id_receptor', $base['receptor']->id_receptor)->update(['deleted_at' => now()]);
        \Illuminate\Support\Facades\DB::table('inventario')->where('id_inventario', $inv->id_inventario)->update(['deleted_at' => now()]);

        $this->assertNotNull(Inventario::withTrashed()->find($inv->id_inventario)->area);
        $this->assertNotNull($mant->fresh()->inventario);
        $this->assertNotNull($solicitud->fresh()->receptor);

        // BD-06: dropUnique en down() de migración de users
        $migUsers = File::get(database_path('migrations/2026_06_12_020903_add_custom_fields_to_users_table.php'));
        $this->assertStringContainsString("dropUnique(['num_control'])", $migUsers);
        $this->assertStringContainsString("dropUnique(['RFC'])", $migUsers);
    }

    public function test_bloque_5_cod_04_a_09_helpers_user_requests_listener_y_mutator_sin_query(): void
    {
        $base = $this->crearCatalogosBase();

        $this->assertNotEmpty(config('sigem.superadmin_email'));

        Role::firstOrCreate(['name' => RoleEnum::ADMIN->value]);
        $super = User::factory()->create([
            'email' => config('sigem.superadmin_email'),
            'tipo_usuario' => RoleEnum::ADMIN->value,
            'activo' => true,
        ]);
        $super->assignRole(RoleEnum::ADMIN->value);

        $this->assertTrue($super->esAdmin());
        $this->assertTrue($super->esSuperAdmin());

        $this->assertTrue(class_exists(ExportReporteRequest::class));
        $this->assertTrue(class_exists(CambioAreaPdfRequest::class));
        $this->assertTrue(class_exists(VerifyPanelAccessOnLogin::class));

        // COD-08: setIdReceptorAttribute NO dispara consulta SQL a BD
        $inv = new Inventario();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $inv->id_receptor = $base['receptor']->id_receptor;
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queries, 'El mutator setIdReceptorAttribute no debe ejecutar consultas SQL.');
        $this->assertSame($base['receptor']->id_receptor, $inv->id_receptor);
        $this->assertStringContainsString('Laura', (string) $inv->receptor_nombre);

        // COD-09: etiquetas y maxLength en acciones
        $conMasivas = File::get(app_path('Filament/Concerns/ConAccionesMasivas.php'));
        $this->assertStringContainsString("'Confirmar baja'", $conMasivas);
        $this->assertStringContainsString("->color('danger')", $conMasivas);

        $verDetalle = File::get(app_path('Filament/Resources/InventarioResource/Actions/VerDetalleAction.php'));
        $this->assertStringContainsString('->maxLength(500)', $verDetalle);
    }

    public function test_bloque_6_ux_06_a_09_aria_skip_link_landmarks_wire_confirm_y_trashed_filter(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('sigem-skip-link', false)
            ->assertSee('<main id="main-content"', false);

        $configBlade = File::get(resource_path('views/filament/pages/configuracion.blade.php'));
        $this->assertStringContainsString('role="tablist"', $configBlade);
        $this->assertStringContainsString('role="tab"', $configBlade);
        $this->assertStringContainsString('aria-selected=', $configBlade);

        $cmdPalette = File::get(resource_path('views/livewire/command-palette.blade.php'));
        $this->assertStringContainsString('x-trap="abierto"', $cmdPalette);
        $this->assertStringContainsString('aria-activedescendant', $cmdPalette);

        foreach (['side-panel-baja.blade.php', 'side-panel-cambio.blade.php', 'side-panel-modificar.blade.php'] as $panelView) {
            $content = File::get(resource_path("views/components/dashboard/{$panelView}"));
            $this->assertStringContainsString('wire:confirm=', $content, "Falta wire:confirm en {$panelView}");
            $this->assertStringContainsString('wire:loading.attr="disabled"', $content, "Falta wire:loading en {$panelView}");
        }

        $tableSchema = File::get(app_path('Filament/Resources/InventarioResource/Schemas/InventarioTableSchema.php'));
        $this->assertStringContainsString('TrashedFilter::make()', $tableSchema);
        $this->assertStringContainsString('RestoreAction::make()', $tableSchema);
        $this->assertStringContainsString('RestoreBulkAction::make()', $tableSchema);
    }

    public function test_bloque_7_css_03_a_08_tokens_reduced_motion_focus_visible_y_limpieza(): void
    {
        $compiledCss = File::get(public_path('css/sigem-theme.css'));

        $this->assertMatchesRegularExpression('/--z-palette:\s*1100/', $compiledCss);
        $this->assertMatchesRegularExpression('/prefers-reduced-motion:\s*reduce/', $compiledCss);
        $this->assertStringContainsString('.sigem-skip-link', $compiledCss);
        $this->assertStringContainsString('a[href]', $compiledCss);
        $this->assertStringContainsString('overflow-x:clip', $compiledCss);
        $this->assertStringContainsString('.sigem-action-edit', $compiledCss);

        // Código muerto purgado
        $this->assertStringNotContainsString('.sigem-fmt-grid', $compiledCss);
        $this->assertStringNotContainsString('.sigem-fmt-filters-card', $compiledCss);
    }
}
