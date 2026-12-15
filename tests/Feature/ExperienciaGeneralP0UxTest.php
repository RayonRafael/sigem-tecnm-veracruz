<?php

namespace Tests\Feature;

use App\Enums\EstadoInventario;
use App\Enums\EstadoMantenimiento;
use App\Enums\RoleEnum;
use App\Filament\Concerns\ConModalesBajaCambio;
use App\Filament\Pages\ConfiguracionPage;
use App\Filament\Pages\Dashboard as AdminDashboard;
use App\Filament\Pages\ReportesPage;
use App\Filament\ServicioSocial\Pages\CatalogosPage;
use App\Filament\ServicioSocial\Pages\Dashboard as SSDashboard;
use App\Livewire\CommandPalette;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\Inventario;
use App\Models\Mantenimiento;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Proveedor;
use App\Models\Salon;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\ConfigPreferenciasService;
use App\Services\PapeleraService;
use App\Support\Reports\SigemReportChartBuilder;
use App\Support\SigemReportExporter;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExperienciaGeneralP0UxTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $ssUser;

    private Departamento $depto;

    private Area $area;

    private Material $material;

    private Proveedor $proveedor;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['name' => RoleEnum::ADMIN->value, 'guard_name' => 'web']);
        $ssRole = Role::firstOrCreate(['name' => RoleEnum::SERVICIO_SOCIAL->value, 'guard_name' => 'web']);
        $permAdmin = Permission::firstOrCreate(['name' => RoleEnum::PERM_ACCESS_ADMIN, 'guard_name' => 'web']);
        $permSS = Permission::firstOrCreate(['name' => RoleEnum::PERM_ACCESS_SERVICIO, 'guard_name' => 'web']);
        $permInvVer = Permission::firstOrCreate(['name' => 'inventario.ver', 'guard_name' => 'web']);
        $adminRole->givePermissionTo([$permAdmin, $permSS, $permInvVer]);
        $ssRole->givePermissionTo([$permSS, $permInvVer]);

        $this->admin = User::factory()->create([
            'name' => 'Admin UX2',
            'tipo_usuario' => RoleEnum::ADMIN->value,
            'activo' => true,
        ]);
        $this->admin->assignRole($adminRole);

        $this->ssUser = User::factory()->create([
            'name' => 'Alumno UX2',
            'tipo_usuario' => RoleEnum::SERVICIO_TIPO,
            'activo' => true,
        ]);
        $this->ssUser->assignRole($ssRole);

        $this->depto = Departamento::create(['nombre' => 'Sistemas UX2', 'encargado' => 'Ing. Jefe']);
        $this->area = Area::create(['nombre' => 'Laboratorio UX2', 'id_departamento' => $this->depto->id_departamento]);

        $tipo = TipoMaterial::create(['nombre' => 'Computadora UX2']);
        $marca = MarcaMaterial::create(['nombre' => 'Dell UX2']);
        $unidad = UnidadMedida::create(['nombre' => 'Pieza UX2', 'abreviatura' => 'pza']);

        $this->material = Material::create([
            'nombre' => 'PC Escritorio UX2',
            'id_tipodematerial' => $tipo->id_tipodematerial,
            'id_marca' => $marca->id_marca,
            'id_unidad' => $unidad->id_unidad,
            'stock_actual' => 5,
            'stock_minimo' => 1,
        ]);

        $this->proveedor = Proveedor::create([
            'nombre_empresa' => 'Proveedor Rentas UX2',
            'rfc' => 'PRU260101AAA',
            'activo' => true,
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
            'codigo' => sprintf('UX2-%04d', $n),
            'num_serie' => sprintf('SN-UX2-%04d', $n),
            'estado' => EstadoInventario::Disponible->value,
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
            'aula' => 'A101',
            'tipo_propiedad' => 'Propio',
            'estado_registro' => 'Aprobado',
            'aprobado' => true,
        ], $overrides));
    }

    public function test_c01_sidebar_movil_tiene_etiquetas_visibles_con_reset_de_clip(): void
    {
        $scss = file_get_contents(public_path('css/scss/_responsive.scss'));
        $this->assertNotFalse($scss);
        $this->assertStringContainsString('position: static !important;', $scss);
        $this->assertStringContainsString('clip: auto !important;', $scss);
        $this->assertStringContainsString('clip-path: none !important;', $scss);
        $this->assertStringContainsString('overflow: visible !important;', $scss);
    }

    public function test_c02_side_panel_oculta_modificar_y_estados_restringidos_para_ss_y_corrige_copy_admin(): void
    {
        $equipo = $this->crearEquipo();
        $styleFn = fn () => ['label' => 'Disponible', 'dot' => '#22c55e', 'bg' => '#dcfce7', 'text' => '#166534'];
        $descFn = fn () => 'PC Escritorio UX2 · Laboratorio UX2';

        $htmlSS = Blade::render('<x-dashboard.side-panel-principal
            panel="servicio-social"
            :selected-rows="$rows"
            :selected-records="$records"
            :cant-sel="1"
            :resumen-estados="[]"
            :cant-bajas="0"
            :get-estado-style="$styleFn"
            :format-item-desc="$descFn"
        />', [
            'rows' => [$equipo->id_inventario],
            'records' => collect([$equipo]),
            'styleFn' => $styleFn,
            'descFn' => $descFn,
        ]);

        $this->assertStringNotContainsString("setSlideOverStep('modificar')", $htmlSS);
        $this->assertStringContainsString('Pasa a Solicitud de baja', $htmlSS);

        $htmlAdmin = Blade::render('<x-dashboard.side-panel-principal
            panel="admin"
            :selected-rows="$rows"
            :selected-records="$records"
            :cant-sel="1"
            :resumen-estados="[]"
            :cant-bajas="0"
            :get-estado-style="$styleFn"
            :format-item-desc="$descFn"
        />', [
            'rows' => [$equipo->id_inventario],
            'records' => collect([$equipo]),
            'styleFn' => $styleFn,
            'descFn' => $descFn,
        ]);

        $this->assertStringContainsString("setSlideOverStep('modificar')", $htmlAdmin);
        $this->assertStringContainsString('Pasa a Dado de baja', $htmlAdmin);

        $htmlCambioSS = Blade::render('<x-dashboard.side-panel-cambio
            panel="servicio-social"
            :cant-sel="1"
            codigos-preview="#UX2-0001"
            estado-act=""
            :estados-enum="$enums"
        />', ['enums' => EstadoInventario::cases()]);

        $this->assertStringContainsString('Cambio de área', $htmlCambioSS);
        $this->assertStringContainsString('Solicitud de baja', $htmlCambioSS);
        $this->assertStringNotContainsString('Cambio de propiedad', $htmlCambioSS);
        $this->assertStringNotContainsString('Devuelto a Proveedor', $htmlCambioSS);
        $this->assertStringNotContainsString('Dado de baja', $htmlCambioSS);
    }

    public function test_c02_procesar_cambio_masivo_ss_atrapa_authorization_exception_con_notificacion(): void
    {
        $equipo = $this->crearEquipo();
        $this->actingAs($this->ssUser);

        $dashboard = new SSDashboard();
        $dashboard->selectedRows = [$equipo->id_inventario];
        $dashboard->procesarCambioMasivo(['nuevo_estado' => EstadoInventario::Disponible->value]);

        // No debe lanzar AuthorizationException ni alterar el equipo
        $this->assertSame(EstadoInventario::Disponible->value, $equipo->fresh()->estado);
    }

    public function test_c04_cambio_area_ss_no_muta_aula_y_banner_muestra_pendiente_de_autorizacion(): void
    {
        $equipo = $this->crearEquipo(['aula' => 'A101']);
        $depto2 = Departamento::create(['nombre' => 'Industrial UX2', 'encargado' => 'Ing. Destino']);
        $area2 = Area::create(['nombre' => 'Lab Industrial', 'id_departamento' => $depto2->id_departamento]);

        $this->actingAs($this->ssUser);

        $equipo->solicitarCambioArea($depto2->id_departamento, $area2->id_area, 'B202', null, 'Traslado SS', $this->ssUser->id);
        ConModalesBajaCambio::guardarMetadatosCambioArea(
            $equipo,
            [
                'departamento_id' => $depto2->id_departamento,
                'area_id' => $area2->id_area,
                'aula' => 'B202',
                'motivo' => 'Traslado SS',
            ],
            $this->depto,
            $this->area,
            false
        );

        $equipo->refresh();
        $this->assertSame('A101', $equipo->aula);
        $this->assertSame('B202', $equipo->especificaciones['cambio_aula_destino'] ?? null);

        $schema = ConModalesBajaCambio::getChecklistCambioAreaSchema();
        $placeholder = $schema[0];
        $contentClosure = (new \ReflectionProperty($placeholder, 'content'))->getValue($placeholder);
        $htmlSS = (string) $contentClosure($equipo);

        $this->assertStringContainsString('pendiente de autorización', $htmlSS);
        $this->assertStringNotContainsString('✅ Cambio registrado correctamente', $htmlSS);

        // Para Admin en un equipo ya cambiado (no pendiente) muestra el banner de éxito
        $this->actingAs($this->admin);
        $equipoAdmin = $this->crearEquipo(['estado' => EstadoInventario::Asignado->value]);
        $htmlAdmin = (string) $contentClosure($equipoAdmin);
        $this->assertStringContainsString('✅ Cambio registrado correctamente', $htmlAdmin);
    }

    public function test_c03_command_palette_no_enlaza_a_edit_sin_permiso_update_y_ss_mantenimiento_incluye_busqueda(): void
    {
        $equipoBaja = $this->crearEquipo([
            'codigo' => 'BAJA-9911',
            'estado' => EstadoInventario::DadoDeBaja->value,
        ]);
        $equipoActivo = $this->crearEquipo(['codigo' => 'ACTV-8822']);

        $mantCerrado = Mantenimiento::create([
            'id_inventario' => $equipoActivo->id_inventario,
            'id_usuario_solicita' => $this->ssUser->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Servicio Social',
            'nombre_tecnico' => 'Alumno UX2',
            'descripcion_falla' => 'Falla cerrada de prueba',
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoMantenimiento::Completado->value,
        ]);

        // Admin: registro dado de baja y mantenimiento completado no enlazan a /edit
        $this->actingAs($this->admin);
        $paletteAdmin = new CommandPalette();
        $paletteAdmin->q = 'BAJA-9911';
        $gruposInv = $paletteAdmin->getGruposResultadosProperty();
        $urlBaja = $gruposInv['EQUIPOS'][0]['url'] ?? '';
        $this->assertNotEmpty($urlBaja);
        $this->assertStringNotContainsString('/edit', $urlBaja);
        $this->assertStringContainsString('tableSearch=BAJA-9911', $urlBaja);

        $paletteAdmin->q = '#' . $mantCerrado->id_mantenimiento;
        $gruposMantAdmin = $paletteAdmin->getGruposResultadosProperty();
        $urlMantAdmin = $gruposMantAdmin['MANTENIMIENTOS'][0]['url'] ?? '';
        $this->assertNotEmpty($urlMantAdmin);
        $this->assertStringNotContainsString('/edit', $urlMantAdmin);
        $this->assertStringContainsString('tableSearch=', $urlMantAdmin);

        // SS: mantenimiento incluye ?tableSearch= para no perder el registro
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));
        $this->actingAs($this->ssUser);
        $paletteSS = new CommandPalette();
        $paletteSS->q = '#' . $mantCerrado->id_mantenimiento;
        $gruposMantSS = $paletteSS->getGruposResultadosProperty();
        $urlMantSS = $gruposMantSS['MANTENIMIENTOS'][0]['url'] ?? '';
        $this->assertNotEmpty($urlMantSS);
        $this->assertStringContainsString('tableSearch=', $urlMantSS);
        $this->assertStringNotContainsString('/edit', $urlMantSS);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_c05_estado_mantenimiento_usa_etiquetas_completado_y_cancelado(): void
    {
        $this->assertSame('Completado', EstadoMantenimiento::Completado->label());
        $this->assertSame('Cancelado', EstadoMantenimiento::Cancelado->label());
        $this->assertSame('Completado', EstadoMantenimiento::labelFor('Completado'));
        $this->assertSame('Cancelado', EstadoMantenimiento::labelFor('Cancelado'));
        $this->assertSame('Completado', EstadoMantenimiento::labelFor('Terminado'));
        $this->assertSame('Cancelado', EstadoMantenimiento::labelFor('Rechazado'));
    }

    public function test_c06_graficas_temporales_en_orden_cronologico_y_semaforo_rentas_en_90_dias(): void
    {
        // 1. Orden cronológico izquierda (antiguo) → derecha (reciente)
        $chartMant = SigemReportChartBuilder::build(
            ['id' => 'mantenimiento_por_mes', 'has_chart' => true, 'chart_type' => 'line'],
            ['Mes', 'Año', 'Total'],
            [
                ['Diciembre', '2026', 8],
                ['Noviembre', '2026', 5],
                ['Octubre', '2026', 2],
            ]
        );
        $this->assertSame(['Octubre 2026', 'Noviembre 2026', 'Diciembre 2026'], $chartMant['labels']);
        $this->assertSame([2, 5, 8], $chartMant['datasets'][0]['data']);

        $chartGasto = SigemReportChartBuilder::build(
            ['id' => 'rentas_gasto_mensual', 'has_chart' => true, 'chart_type' => 'line'],
            ['Mes', 'Equipos', 'Gasto'],
            [
                ['2026-12', 3, '$3000'],
                ['2026-11', 2, '$2000'],
                ['2026-10', 1, '$1000'],
            ]
        );
        $this->assertSame(['2026-10', '2026-11', '2026-12'], $chartGasto['labels']);
        $this->assertSame([1000.0, 2000.0, 3000.0], $chartGasto['datasets'][0]['data']);

        // 2. Semáforo de rentas próximas a vencer: urgente (1-15d) en ROJO, lejano (31-90d) en VERDE
        $metaRentas = config('sigem_reports.catalogo.rentas.rentas_proximas_vencer');
        $this->assertSame(['#dc2626', '#d97706', '#059669'], $metaRentas['chart_colors']);

        // 3. Rango real de 90 días: equipo que vence en 45d aparece; uno en 120d NO aparece
        $eq45 = $this->crearEquipo([
            'codigo' => 'RENT-45D',
            'tipo_propiedad' => 'Rentado',
            'id_proveedor' => $this->proveedor->id_proveedor,
            'fecha_inicio_renta' => now()->subDays(30)->toDateString(),
            'fecha_fin_renta' => now()->addDays(45)->toDateString(),
        ]);
        $this->crearEquipo([
            'codigo' => 'RENT-120D',
            'tipo_propiedad' => 'Rentado',
            'id_proveedor' => $this->proveedor->id_proveedor,
            'fecha_inicio_renta' => now()->subDays(30)->toDateString(),
            'fecha_fin_renta' => now()->addDays(120)->toDateString(),
        ]);

        SigemReportExporter::clearCache();
        $data = SigemReportExporter::getReportData('rentas_proximas_vencer');
        $codigos = array_column($data['rows'], 0);

        $this->assertContains($eq45->codigo, $codigos);
        $this->assertNotContains('RENT-120D', $codigos);
    }

    public function test_c08_y_c09_toggle_ss_honesto_en_solo_admin_y_descarga_lote_solo_en_baja(): void
    {
        $this->actingAs($this->admin);
        $page = new ReportesPage();
        $page->mount();

        $this->assertTrue($page->esReporteSoloAdmin('rentas_equipos'));
        $this->assertTrue($page->esReporteSoloAdmin('movimientos_recientes'));
        $this->assertFalse($page->esReporteSoloAdmin('inventario_categoria'));

        $page->toggleVisibilidad('rentas_equipos');
        $this->assertFalse($page->visibilidadServicioSocial['rentas_equipos'] ?? false);

        $tabFormatos = file_get_contents(resource_path('views/components/reportes/tab-formatos.blade.php'));
        $this->assertNotFalse($tabFormatos);
        $this->assertStringNotContainsString('Descargar seleccionados', $tabFormatos);
        $this->assertStringContainsString("formatoFiltroTipo === 'baja'", $tabFormatos);
        $this->assertStringContainsString('Descargar lote de bajas (máx. 50)', $tabFormatos);
    }

    public function test_c13_salon_incluido_en_papelera_modelos_y_se_puede_listar_y_restaurar(): void
    {
        $this->assertArrayHasKey('salon', PapeleraService::MODELOS);
        $this->assertSame(Salon::class, PapeleraService::MODELOS['salon']['model']);
        $this->assertSame('Aula', PapeleraService::MODELOS['salon']['label']);

        $this->actingAs($this->admin);
        $salon = Salon::create([
            'nombre' => 'Aula Papelera 101',
            'area_id' => $this->area->id_area,
        ]);
        $salon->delete();

        $res = PapeleraService::obtenerEliminados('salon');
        $this->assertSame(1, $res['total']);
        $this->assertSame('Aula Papelera 101', $res['datos'][0]['nombre']);
        $this->assertSame('Aula', $res['datos'][0]['tipo_label']);

        $this->assertTrue(PapeleraService::restaurar('salon', $salon->id));
        $this->assertNull($salon->fresh()->deleted_at);
    }

    public function test_c12_preferencias_rechaza_cero_pinta_error_en_rojo_y_aplica_per_page(): void
    {
        $this->actingAs($this->admin);

        // Valor '0' NO debe ser ignorado silenciosamente
        $resCero = ConfigPreferenciasService::guardarRegistrosPorHoja(10, '0', $this->admin->id);
        $this->assertFalse($resCero['ok']);
        $this->assertStringContainsString('entre 5 y 500', $resCero['mensaje']);

        // Vista pinta clase .err cuando mensajePreferenciaOk es false
        $htmlErr = Blade::render('<x-configuracion.config-preferencias
            :registros-por-hoja="10"
            otro-valor="0"
            mensaje-preferencia="El valor personalizado debe estar entre 5 y 500."
            :mensaje-preferencia-ok="false"
        />');
        $this->assertStringContainsString('sigem-pref-msg err', $htmlErr);

        // Guardar 25 aplica en ConfiguracionPage y CatalogosPage
        $resOk = ConfigPreferenciasService::guardarRegistrosPorHoja(10, '25', $this->admin->id);
        $this->assertTrue($resOk['ok']);
        $this->assertSame(25, $resOk['valor']);

        $configPage = new ConfiguracionPage();
        $configPage->mount();
        $this->assertSame(25, $configPage->perPage);
        $this->assertSame(25, $configPage->papeleraPerPage);
        $this->assertSame('25', $configPage->otroValor);

        $catPage = new CatalogosPage();
        $catPage->mount();
        $this->assertSame(25, $catPage->perPage);
    }
}
