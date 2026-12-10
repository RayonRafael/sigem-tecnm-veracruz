<?php

namespace Tests\Feature;

use App\Enums\EstadoInventario;
use App\Filament\Concerns\ConModalesBajaCambio;
use App\Filament\Pages\Dashboard as AdminDashboard;
use App\Filament\Pages\ReportesPage;
use App\Filament\Resources\MantenimientoResource\Actions\MantenimientoAcciones;
use App\Livewire\CommandPalette;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\HistorialEstado;
use App\Models\Inventario;
use App\Models\Mantenimiento;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\ConfigPreferenciasService;
use App\Services\InventarioBajaService;
use App\Services\InventarioCambioAreaService;
use App\Support\SigemPagination;
use App\Support\SigemPdfGenerator;
use App\Support\SigemReportExporter;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServicioSocialUserSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

class Fase2SeguridadUxRendimientoTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $ssUser;
    protected Departamento $depto;
    protected Area $area;
    protected Material $material;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AdminUserSeeder::class);
        $this->seed(ServicioSocialUserSeeder::class);

        $this->admin = User::where('email', 'admin@tecnm.edu.mx')->firstOrFail();
        $this->ssUser = User::where('email', 'servicio@tecnm.edu.mx')->firstOrFail();

        $this->depto = Departamento::create(['nombre' => 'Depto F2']);
        $this->area = Area::create(['nombre' => 'Lab F2', 'id_departamento' => $this->depto->id_departamento]);
        $unidad = UnidadMedida::create(['nombre' => 'Pieza', 'abreviatura' => 'pza']);
        $tipo = TipoMaterial::create(['nombre' => 'CPU']);
        $marca = MarcaMaterial::create(['nombre' => 'Dell']);
        $this->material = Material::create([
            'nombre' => 'OptiPlex F2',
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
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
            'aula' => 'A101',
            'codigo' => sprintf('F2-%04d', $n),
            'num_serie' => sprintf('SN-F2-%04d', $n),
            'estado' => 'Disponible',
            'tipo_propiedad' => 'Propio',
            'aprobado' => true,
            'estado_registro' => 'Aprobado',
            'fecha_registro' => now()->toDateString(),
        ], $overrides));
    }

    public function test_bloque_1_seg_04_visibilidad_reportes_y_preferencias_persisten_tras_limpiar_cache(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ReportesPage::class)
            ->call('toggleVisibilidad', 'inventario_general');

        $this->assertDatabaseHas('app_settings', [
            'key' => ConfigPreferenciasService::KEY_VISIBILIDAD_REPORTES_SS,
        ]);

        // Simular reinicio de contenedor Render (pérdida total de caché en disco)
        Cache::flush();

        $this->assertFalse(ConfigPreferenciasService::esReporteVisibleParaSS('inventario_general'));
        // Reportes desconocidos o solo admin quedan cerrados (fail-closed)
        $this->assertFalse(ConfigPreferenciasService::esReporteVisibleParaSS('reporte_inexistente_xyz'));
        $this->assertFalse(ConfigPreferenciasService::esReporteVisibleParaSS('historico_actividad_usuario'));

        // Preferencia registros_por_hoja persiste en app_settings tras limpiar caché y sesión
        $res = ConfigPreferenciasService::guardarRegistrosPorHoja(25, '', $this->admin->id);
        $this->assertTrue($res['ok']);
        Cache::flush();
        session()->forget('sigem_registros_por_hoja');

        $this->assertSame(25, ConfigPreferenciasService::obtenerRegistrosPorHoja($this->admin->id));
        $this->assertSame(25, SigemPagination::getPageOption());
    }

    public function test_bloque_2_seg_05_aula_ss_no_muta_antes_de_aprobacion_y_guardas_estado(): void
    {
        $eq = $this->crearEquipo(['aula' => 'A101']);

        // Solicitud SS (esDirecto = false) NO debe sobrescribir $record->aula
        ConModalesBajaCambio::guardarMetadatosCambioArea(
            $eq,
            ['departamento_id' => $this->depto->id_departamento, 'area_id' => $this->area->id_area, 'aula' => 'Z999'],
            $this->depto,
            $this->area,
            false
        );

        $fresh = $eq->fresh();
        $this->assertSame('A101', $fresh->aula);
        $this->assertSame('Z999', $fresh->especificaciones['cambio_aula_destino'] ?? null);

        // Equipo ya en Dado de baja no acepta solicitarBaja ni solicitarCambioArea
        $eqBaja = $this->crearEquipo(['estado' => EstadoInventario::DadoDeBaja->value]);

        try {
            InventarioBajaService::solicitarBaja($eqBaja, 'Obsolescencia', 'Intento inválido', $this->ssUser->id);
            $this->fail('Debió bloquear solicitarBaja sobre equipo Dado de baja');
        } catch (AuthorizationException) {
            $this->assertSame(EstadoInventario::DadoDeBaja->value, $eqBaja->fresh()->estado);
        }

        $this->expectException(AuthorizationException::class);
        InventarioCambioAreaService::solicitarCambioArea($eqBaja, $this->depto->id_departamento, $this->area->id_area);
    }

    public function test_bloque_2_seg_06_throttle_en_rutas_y_minimo_caracteres_command_palette(): void
    {
        foreach (['reportes.export', 'reportes.pdf', 'sigem.pdf.baja', 'pdf.cambio.area', 'sigem.pdf.cambio-area'] as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);
            $this->assertNotNull($route, "Ruta {$routeName} no encontrada");
            $this->assertContains('throttle:20,1', $route->gatherMiddleware(), "Falta throttle:20,1 en {$routeName}");
        }

        $this->crearEquipo(['codigo' => 'ZXQ-9999']);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Con 1 solo carácter NO dispara consulta SQL a EQUIPOS
        $comp1 = Livewire::test(CommandPalette::class)->set('q', 'Z');
        $this->assertArrayNotHasKey('EQUIPOS', $comp1->get('gruposResultados'));

        // Con >= 2 caracteres SÍ busca en EQUIPOS
        $comp2 = Livewire::test(CommandPalette::class)->set('q', 'ZX');
        $this->assertArrayHasKey('EQUIPOS', $comp2->get('gruposResultados'));

        // Usuario inactivo bloqueado en exportaciones Livewire
        $this->ssUser->update(['activo' => false]);
        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        Livewire::test(\App\Filament\ServicioSocial\Pages\Dashboard::class)
            ->call('exportarExcel')
            ->assertForbidden();
    }

    public function test_bloque_3_seg_08_09_10_11_seguridad_defensiva(): void
    {
        // SEG-08: isRemoteEnabled = false
        $pdfGen = file_get_contents(app_path('Support/SigemPdfGenerator.php'));
        $this->assertNotFalse($pdfGen);
        $this->assertStringContainsString("setOption('isRemoteEnabled', false)", $pdfGen);
        $this->assertStringNotContainsString("setOption('isRemoteEnabled', true)", $pdfGen);

        // SEG-09: Chart.js empaquetado localmente sin CDN externo
        $this->assertFileExists(public_path('js/vendor/chart.umd.min.js'));
        $this->assertGreaterThan(100000, filesize(public_path('js/vendor/chart.umd.min.js')));
        $repView = file_get_contents(resource_path('views/components/reportes/view.blade.php'));
        $this->assertNotFalse($repView);
        $this->assertStringContainsString("asset('js/vendor/chart.umd.min.js')", $repView);
        $this->assertStringNotContainsString('cdn.jsdelivr.net', $repView);

        // SEG-10: .dockerignore excluye archivos sensibles y dev
        $dockerignore = file_get_contents(base_path('.dockerignore'));
        $this->assertNotFalse($dockerignore);
        foreach (['.env', 'tests/', '*.sqlite', 'public/css/scss/', 'DEPLOY.md'] as $pattern) {
            $this->assertStringContainsString($pattern, $dockerignore);
        }

        // SEG-11 + E-04: ConAccionesCatalogoConfig y EditUser delegan protección centralizada en UserResource::validarEdicionUsuario
        $catConfig = file_get_contents(app_path('Filament/Concerns/ConAccionesCatalogoConfig.php'));
        $this->assertNotFalse($catConfig);
        $this->assertGreaterThanOrEqual(4, substr_count($catConfig, '->authorize('));
        $this->assertStringContainsString('UserResource::validarEdicionUsuario(', $catConfig);

        $editUser = file_get_contents(app_path('Filament/Resources/UserResource/Pages/EditUser.php'));
        $this->assertNotFalse($editUser);
        $this->assertStringContainsString('UserResource::validarEdicionUsuario(', $editUser);

        $userResource = file_get_contents(app_path('Filament/Resources/UserResource.php'));
        $this->assertNotFalse($userResource);
        $this->assertStringContainsString('esSuperAdmin()', $userResource);
    }

    public function test_bloque_4_ux_03_fix_wire_y_accesibilidad_teclado(): void
    {
        $splitBlade = file_get_contents(resource_path('views/filament/resources/inventario/pages/list-inventarios-split.blade.php'));
        $this->assertNotFalse($splitBlade);
        $this->assertStringNotContainsString('onkeydown=', $splitBlade);
        $this->assertStringContainsString('@keydown.enter.prevent="$wire.filtrarPorEstado', $splitBlade);
        $this->assertStringContainsString('@keydown.space.prevent="$wire.filtrarPorCategoria', $splitBlade);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $html = Livewire::test(AdminDashboard::class)->html();

        $this->assertStringContainsString('@keydown.enter.prevent="$wire.filtrarKPI(\'todos\')"', $html);
        $this->assertStringContainsString('@keydown.space.prevent="$wire.filtrarRequierenAtencionDirecto()"', $html);
        $this->assertStringContainsString('aria-sort="none"', $html);
        $this->assertStringContainsString('class="sigem-th-sort-btn"', $html);

        $quickBlade = file_get_contents(resource_path('views/components/dashboard/quick-cards.blade.php'));
        $this->assertNotFalse($quickBlade);
        $this->assertStringNotContainsString('javascript:void(0)', $quickBlade);

        foreach (['tipo-mantenimiento-cards.blade.php', 'tipo-solicitud-cards.blade.php'] as $cardView) {
            $content = file_get_contents(resource_path("views/filament/forms/components/{$cardView}"));
            $this->assertNotFalse($content);
            $this->assertStringContainsString('role="radiogroup"', $content);
            $this->assertStringContainsString('role="radio"', $content);
            $this->assertStringContainsString('@keydown.enter.prevent', $content);
        }
    }

    public function test_bloque_5_ux_02_04_sidebar_sigem_titles_y_labels(): void
    {
        $css = file_get_contents(public_path('css/sigem-theme.css'));
        $this->assertNotFalse($css);
        $this->assertStringContainsString('clip-path:inset(50%) !important', $css);
        $this->assertStringContainsString('.fi-sidebar-item:focus-within::after', $css);

        $titlesJs = file_get_contents(public_path('js/sigem-titles.js'));
        $this->assertNotFalse($titlesJs);
        $this->assertStringContainsString('data-sigem-static-title', $titlesJs);

        $pdfActions = file_get_contents(resource_path('views/components/reportes/pdf-actions.blade.php'));
        $this->assertNotFalse($pdfActions);
        $this->assertStringContainsString('rel="noopener noreferrer"', $pdfActions);
        $this->assertStringContainsString('aria-label="Abrir PDF en nueva pestaña"', $pdfActions);
        $this->assertStringContainsString('aria-label="Descargar PDF"', $pdfActions);

        foreach (['side-panel-baja.blade.php', 'side-panel-cambio.blade.php', 'side-panel-modificar.blade.php'] as $panelView) {
            $content = file_get_contents(resource_path("views/components/dashboard/{$panelView}"));
            $this->assertNotFalse($content);
            $this->assertStringContainsString('<label for="sigem-', $content);
            $this->assertStringNotContainsString('<label class="sigem-sel-form-label">', $content);
        }
    }

    public function test_bloque_6_ux_01_05_contraste_wcag_aa_y_touch_targets_44px(): void
    {
        $css = file_get_contents(public_path('css/sigem-theme.css'));
        $this->assertNotFalse($css);

        // Tokens AA (Sass mantiene espacio tras : en custom properties)
        $this->assertStringContainsString('--sig-muted: #4b5563', $css);
        $this->assertStringContainsString('--sig-light: #475569', $css);
        $this->assertStringContainsString('--mod-rep: #a16207', $css);

        // Botones AA
        $this->assertStringContainsString('.fi-btn-color-success{background-color:#047857 !important', $css);
        $this->assertStringContainsString('.fi-btn-color-danger,.btn-danger{background-color:#b91c1c !important', $css);
        $this->assertStringContainsString('.fi-btn-color-warning{background-color:#b45309 !important', $css);
        $this->assertStringContainsString('.fi-btn-color-info{background-color:#1d4ed8 !important', $css);

        // Badges AA en tablas Filament (sin sobrescritura de _tables.scss)
        $this->assertStringContainsString('.fi-ta-table .fi-badge.fi-color-success,.fi-ta-table .fi-badge-color-success,.sigem-pill.ok{background-color:#dcfce7 !important;color:#15803d !important}', $css);

        // Touch targets 44px en móvil/tablet
        $this->assertStringContainsString('min-width:44px !important;min-height:44px !important', $css);

        $repCss = file_get_contents(public_path('css/sigem-reportes.css'));
        $this->assertNotFalse($repCss);
        $this->assertStringContainsString('color: #047857;', $repCss);
        $this->assertStringContainsString('min-height: 44px;', $repCss);
    }

    public function test_bloque_7_per_02_cod_03_pdf_sin_n1_y_mantenimiento_observer_sin_duplicados(): void
    {
        $eq1 = $this->crearEquipo(['estado' => EstadoInventario::DadoDeBaja->value]);
        $eq2 = $this->crearEquipo(['estado' => EstadoInventario::DadoDeBaja->value]);
        $eq3 = $this->crearEquipo(['estado' => EstadoInventario::DadoDeBaja->value]);
        $eq4 = $this->crearEquipo(['estado' => EstadoInventario::DadoDeBaja->value]);

        // PER-02: datosFormatosBaja con Support\Collection carga relaciones en bloque (O(1), no O(N))
        $fresh = collect([
            Inventario::find($eq1->id_inventario),
            Inventario::find($eq2->id_inventario),
            Inventario::find($eq3->id_inventario),
            Inventario::find($eq4->id_inventario),
        ]);
        $this->assertFalse($fresh[0]->relationLoaded('material'));

        DB::enableQueryLog();
        DB::flushQueryLog();
        $datos = SigemPdfGenerator::datosFormatosBaja($fresh);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertTrue($datos['registros'][0]->relationLoaded('material'));
        $this->assertTrue($datos['registros'][3]->relationLoaded('departamento'));
        // Eager load por lote para 4 equipos: constante (<= 8 queries, frente a 16+ con N+1)
        $this->assertLessThanOrEqual(8, count($queries));

        // COD-03: MantenimientoObserver::created() usa Eloquent (dispara cache bump y actualiza estado)
        $eqMant = $this->crearEquipo(['estado' => EstadoInventario::Disponible->value]);
        $verAntes = SigemReportExporter::cacheVersion();

        $mant = Mantenimiento::create([
            'id_inventario' => $eqMant->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Personal Técnico',
            'nombre_tecnico' => 'Técnico F2',
            'descripcion_falla' => 'Falla F2',
            'fecha_solicitud' => now()->toDateString(),
            'estado' => 'En proceso',
        ]);

        $this->assertSame(EstadoInventario::EnMantenimiento->value, $eqMant->fresh()->estado);
        $this->assertGreaterThan($verAntes, SigemReportExporter::cacheVersion());

        // Rechazar mantenimiento restaura Asignado (tiene área) y crea EXACTAMENTE 1 registro en historial_estados (sin duplicar)
        HistorialEstado::where('id_inventario', $eqMant->id_inventario)->delete();
        $this->actingAs($this->admin);
        MantenimientoAcciones::rechazarMantenimiento($mant);

        $this->assertSame(EstadoInventario::Asignado->value, $eqMant->fresh()->estado);
        $this->assertSame(1, HistorialEstado::where('id_inventario', $eqMant->id_inventario)->count());
    }
}
