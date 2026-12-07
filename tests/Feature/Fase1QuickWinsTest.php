<?php

namespace Tests\Feature;

use App\Enums\EstadoInventario;
use App\Filament\Pages\Dashboard as AdminDashboard;
use App\Filament\Resources\InventarioResource;
use App\Filament\ServicioSocial\Pages\Dashboard as SSDashboard;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\DetalleSolicitud;
use App\Models\Inventario;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Receptor;
use App\Models\Solicitud;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\InventarioCambioService;
use App\Support\SigemReportExporter;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServicioSocialUserSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class Fase1QuickWinsTest extends TestCase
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

        $this->depto = Departamento::create(['nombre' => 'Depto QW']);
        $this->area = Area::create(['nombre' => 'Lab QW', 'id_departamento' => $this->depto->id_departamento]);
        $unidad = UnidadMedida::create(['nombre' => 'Pieza', 'abreviatura' => 'pza']);
        $tipo = TipoMaterial::create(['nombre' => 'CPU']);
        $marca = MarcaMaterial::create(['nombre' => 'HP']);
        $this->material = Material::create([
            'nombre' => 'ProDesk QW',
            'id_tipodematerial' => $tipo->id_tipodematerial,
            'id_marca' => $marca->id_marca,
            'id_unidad' => $unidad->id_unidad,
            'stock_minimo' => 2,
        ]);
        $this->receptor = Receptor::create([
            'nombre' => 'Ana',
            'apellido_paterno' => 'López',
            'apellido_materno' => 'Díaz',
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
            'codigo' => sprintf('QW-%04d', $n),
            'num_serie' => sprintf('SN-QW-%04d', $n),
            'estado' => 'Disponible',
            'tipo_propiedad' => 'Propio',
            'aprobado' => true,
            'estado_registro' => 'Aprobado',
            'fecha_registro' => now()->toDateString(),
        ], $overrides));
    }

    public function test_fix_1_seg_03_gitignore_y_deploy_sin_sqlite_ni_credenciales_literales(): void
    {
        $gitignore = file_get_contents(base_path('.gitignore'));
        $this->assertNotFalse($gitignore);
        $this->assertStringContainsString('database/*.sqlite', $gitignore);
        $this->assertStringContainsString('database/*.sqlite-journal', $gitignore);
        $this->assertStringNotContainsString('!database/database.sqlite', $gitignore);

        $deploy = file_get_contents(base_path('DEPLOY.md'));
        $this->assertNotFalse($deploy);
        $this->assertStringNotContainsString('`admin123`', $deploy);
        $this->assertStringNotContainsString('`servicio123`', $deploy);
    }

    public function test_fix_2_seg_01_servicio_social_bloqueado_en_cambios_masivos_no_autorizados(): void
    {
        $eq = $this->crearEquipo(['estado' => EstadoInventario::Disponible->value]);

        // SS NO puede cambiar a En Mantenimiento, Dañado, Asignado, Disponible ni estados arbitrarios
        foreach ([
            EstadoInventario::EnMantenimiento->value,
            EstadoInventario::Danado->value,
            EstadoInventario::Asignado->value,
            EstadoInventario::Disponible->value,
            'EstadoArbitrarioInvalido',
            null,
        ] as $estadoProhibido) {
            try {
                InventarioCambioService::aplicarCambioMasivo(
                    [$eq->id_inventario],
                    ['nuevo_estado' => $estadoProhibido, 'motivo' => 'Intento SS'],
                    false,
                    $this->ssUser->id
                );
                $this->fail('Debió rechazar estado masivo no autorizado para SS: ' . var_export($estadoProhibido, true));
            } catch (AuthorizationException) {
                $this->assertSame(EstadoInventario::Disponible->value, $eq->fresh()->estado);
            }
        }

        // Admin tampoco puede inyectar strings arbitrarios fuera de la lista blanca
        $this->expectException(AuthorizationException::class);
        InventarioCambioService::aplicarCambioMasivo(
            [$eq->id_inventario],
            ['nuevo_estado' => 'Hackeado123'],
            true,
            $this->admin->id
        );
    }

    public function test_fix_2_seg_01_ss_puede_solicitar_cambio_y_baja_y_usuario_inactivo_bloqueado(): void
    {
        $eqCambio = $this->crearEquipo(['estado' => EstadoInventario::Disponible->value]);
        $eqBaja = $this->crearEquipo(['estado' => EstadoInventario::Disponible->value]);

        // SS SÍ puede solicitar Cambio de área y Solicitud de baja
        $resCambio = InventarioCambioService::aplicarCambioMasivo(
            [$eqCambio->id_inventario],
            [
                'nuevo_estado' => EstadoInventario::CambioDeArea->value,
                'nuevo_departamento_id' => $this->depto->id_departamento,
                'nueva_area_id' => $this->area->id_area,
                'motivo' => 'Solicitud válida SS',
            ],
            false,
            $this->ssUser->id
        );
        $this->assertSame(1, $resCambio['aplicados']);
        $this->assertSame(EstadoInventario::CambioDeArea->value, $eqCambio->fresh()->estado);

        $resBaja = InventarioCambioService::aplicarCambioMasivo(
            [$eqBaja->id_inventario],
            [
                'nuevo_estado' => EstadoInventario::SolicitudDeBaja->value,
                'motivo_baja' => 'Obsolescencia',
                'descripcion_baja' => 'Equipo obsoleto',
            ],
            false,
            $this->ssUser->id
        );
        $this->assertSame(1, $resBaja['aplicados']);
        $this->assertSame(EstadoInventario::SolicitudDeBaja->value, $eqBaja->fresh()->estado);

        // Motivo vacío en aplicarBajaMasiva lanza excepción
        try {
            InventarioCambioService::aplicarBajaMasiva([$eqCambio->id_inventario], ['motivo_baja' => '   '], true, $this->admin->id);
            $this->fail('Debió rechazar motivo_baja vacío');
        } catch (\InvalidArgumentException) {
            $this->assertTrue(true);
        }

        // Usuario inactivo bloqueado con 403 en Livewire
        $this->ssUser->update(['activo' => false]);
        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        Livewire::test(SSDashboard::class)
            ->call('ejecutarCambioSlideOver')
            ->assertForbidden();
    }

    public function test_fix_3_seg_02_ss_no_puede_crear_ni_restaurar_marcas_y_admin_si_puede(): void
    {
        $marcaEliminada = MarcaMaterial::create(['nombre' => 'MarcaBorradaSS']);
        $marcaEliminada->delete();

        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        InventarioResource::registrarMultiplesEquipos([
            'tipo_equipo' => 'mon',
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
            'especificaciones' => ['marca' => '__NEW__:MarcaIlegalSS'],
            'modelo' => 'M-1',
            'num_serie' => 'SN-SS-BRAND-1',
            'estado' => 'Disponible',
            'tipo_propiedad' => 'Propio',
        ]);

        InventarioResource::registrarMultiplesEquipos([
            'tipo_equipo' => 'mon',
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
            'especificaciones' => ['marca' => 'MarcaBorradaSS'],
            'modelo' => 'M-2',
            'num_serie' => 'SN-SS-BRAND-2',
            'estado' => 'Disponible',
            'tipo_propiedad' => 'Propio',
        ]);

        $this->assertDatabaseMissing('marca_material', ['nombre' => 'MarcaIlegalSS']);
        $this->assertTrue($marcaEliminada->fresh()->trashed());

        // Admin SÍ puede crear marca nueva
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        InventarioResource::registrarMultiplesEquipos([
            'tipo_equipo' => 'mon',
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
            'especificaciones' => ['marca' => '__NEW__:MarcaAdminPermitida'],
            'modelo' => 'M-3',
            'num_serie' => 'SN-ADM-BRAND-3',
            'estado' => 'Disponible',
            'tipo_propiedad' => 'Propio',
        ]);

        $this->assertDatabaseHas('marca_material', ['nombre' => 'MarcaAdminPermitida']);
    }

    public function test_fix_4_dev_02_dockerfile_instala_y_configura_opcache(): void
    {
        $dockerfile = file_get_contents(base_path('Dockerfile'));
        $opcacheIni = file_get_contents(base_path('docker/opcache.ini'));

        $this->assertNotFalse($dockerfile);
        $this->assertNotFalse($opcacheIni);
        $this->assertMatchesRegularExpression('/docker-php-ext-install[^\n]*opcache/', $dockerfile);
        $this->assertStringContainsString('COPY docker/opcache.ini /usr/local/etc/php/conf.d/opcache.ini', $dockerfile);
        $this->assertStringContainsString('opcache.enable=1', $opcacheIni);
        $this->assertStringContainsString('opcache.memory_consumption=128', $opcacheIni);
        $this->assertStringContainsString('opcache.max_accelerated_files=20000', $opcacheIni);
        $this->assertStringContainsString('opcache.validate_timestamps=0', $opcacheIni);
    }

    public function test_fix_5_per_03_indices_criticos_creados_en_esquema(): void
    {
        $esperados = [
            'activity_log' => ['activity_log_created_at_idx', 'activity_log_event_created_at_idx', 'activity_log_causer_created_at_idx'],
            'inventario' => ['inventario_created_at_idx', 'inventario_deleted_created_at_idx', 'inventario_aula_idx', 'inventario_fecha_baja_idx'],
            'solicitud' => ['solicitud_created_at_idx', 'solicitud_usuario_estado_idx'],
            'mantenimiento' => ['mantenimiento_created_at_idx', 'mantenimiento_usuario_estado_idx'],
            'users' => ['users_created_at_idx'],
            'historial_estados' => ['historial_estados_fecha_cambio_idx'],
            'proveedores' => ['proveedores_nombre_empresa_idx'],
            'material' => ['material_nombre_idx'],
        ];

        foreach ($esperados as $tabla => $indices) {
            foreach ($indices as $indice) {
                $this->assertTrue(Schema::hasIndex($tabla, $indice), "Falta índice {$indice} en tabla {$tabla}");
            }
        }
    }

    public function test_fix_6_per_01_dashboard_cachea_estadisticas_y_stock_bajo_usa_left_join(): void
    {
        // Crear 1 equipo disponible (stock = 1 < stock_minimo = 2 -> stock bajo)
        $this->crearEquipo();

        // Crear otro material con stock_minimo = 1 y 2 equipos disponibles -> NO es stock bajo
        $matOk = Material::create([
            'nombre' => 'Material Con Stock Suficiente',
            'id_tipodematerial' => $this->material->id_tipodematerial,
            'id_marca' => $this->material->id_marca,
            'id_unidad' => $this->material->id_unidad,
            'stock_minimo' => 1,
        ]);
        $this->crearEquipo(['id_producto' => $matOk->id_producto]);
        $this->crearEquipo(['id_producto' => $matOk->id_producto]);

        // Verificar que stockBajo usa LEFT JOIN (sin subqueries correlacionadas por fila) y retorna resultados exactos
        $sql = strtolower(Material::stockBajo()->toSql());
        $this->assertStringContainsString('left join', $sql);

        $bajos = Material::stockBajo()->get();
        $this->assertSame(1, Material::stockBajo()->count());
        $this->assertSame([$this->material->id_producto], $bajos->pluck('id_producto')->all());

        // Si se comprometen 2 piezas en solicitud autorizada de Asignacion Permanente, matOk también pasa a stock bajo
        $sol = Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Permanente',
            'estado' => 'Autorizado',
            'fecha_solicitud' => now()->toDateString(),
        ]);
        DetalleSolicitud::create([
            'id_solicitud' => $sol->id_solicitud,
            'id_producto' => $matOk->id_producto,
            'cantidad' => 2,
        ]);
        $this->assertSame(2, Material::stockBajo()->count());

        // Verificar que AdminDashboard y SSDashboard pueblan el caché de estadísticas con TTL 300s
        Cache::flush();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(AdminDashboard::class);

        $ver = SigemReportExporter::cacheVersion();
        $hoy = now()->format('Y-m-d');
        $this->assertTrue(Cache::has("sigem_dash_stats_admin_v{$ver}_{$hoy}"));

        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));
        Livewire::test(SSDashboard::class);
        $this->assertTrue(Cache::has("sigem_dash_stats_ss_u{$this->ssUser->id}_v{$ver}_{$hoy}"));
    }

    public function test_fix_7_bd_01_fecha_baja_soporta_datetime_y_seeders_usan_date_sin_hora(): void
    {
        $fechaExacta = Carbon::parse('2026-12-06 15:42:10');
        $eq = $this->crearEquipo([
            'estado' => EstadoInventario::DadoDeBaja->value,
            'fecha_baja' => $fechaExacta,
        ]);

        $fresh = $eq->fresh();
        $this->assertInstanceOf(Carbon::class, $fresh->fecha_baja);
        $this->assertSame('2026-12-06 15:42:10', $fresh->fecha_baja->format('Y-m-d H:i:s'));

        $migracion = file_get_contents(database_path('migrations/2026_12_06_000002_fix_fecha_baja_to_datetime.php'));
        $this->assertNotFalse($migracion);
        $this->assertStringContainsString('ALTER TABLE inventario MODIFY COLUMN fecha_baja DATETIME NULL', $migracion);

        foreach (['SolicitudTableSeeder.php', 'InventarioTableSeeder.php', 'MantenimientoTableSeeder.php'] as $seeder) {
            $content = file_get_contents(database_path("seeders/{$seeder}"));
            $this->assertNotFalse($content);
            $this->assertStringNotContainsString(' 00:00:00', $content, "El seeder {$seeder} aún contiene timestamps en columnas DATE");
        }
    }

    public function test_fix_8_bd_02_timezone_es_america_mexico_city(): void
    {
        $this->assertSame('America/Mexico_City', config('app.timezone'));

        $envExample = file_get_contents(base_path('.env.example'));
        $this->assertNotFalse($envExample);
        $this->assertStringContainsString('APP_TIMEZONE=America/Mexico_City', $envExample);

        $renderYaml = file_get_contents(base_path('render.yaml'));
        $this->assertNotFalse($renderYaml);
        $this->assertStringContainsString('APP_TIMEZONE', $renderYaml);
        $this->assertStringContainsString('America/Mexico_City', $renderYaml);
    }

    public function test_fix_9_dev_01_render_yaml_y_dockerfile_alineados_a_produccion_tidb(): void
    {
        $renderYaml = file_get_contents(base_path('render.yaml'));
        $this->assertNotFalse($renderYaml);
        $this->assertStringContainsString('healthCheckPath: /health', $renderYaml);
        $this->assertStringContainsString('value: mysql', $renderYaml);
        $this->assertStringContainsString('value: database', $renderYaml);
        $this->assertStringContainsString('MYSQL_ATTR_SSL_CA', $renderYaml);
        $this->assertStringContainsString('/etc/ssl/certs/ca-certificates.crt', $renderYaml);
        $this->assertStringNotContainsString('generateValue: true', $renderYaml);
        $this->assertStringNotContainsString('value: sqlite', $renderYaml);

        $dockerfile = file_get_contents(base_path('Dockerfile'));
        $this->assertNotFalse($dockerfile);
        $this->assertStringNotContainsString('DB_CONNECTION=sqlite', $dockerfile);
        $this->assertStringNotContainsString('DB_DATABASE=database/database.sqlite', $dockerfile);
    }
}
