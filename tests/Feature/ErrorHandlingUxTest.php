<?php

namespace Tests\Feature;

use App\Enums\EstadoInventario;
use App\Enums\EstadoMantenimiento;
use App\Enums\RoleEnum;
use App\Enums\TipoSolicitud;
use App\Filament\Pages\Dashboard as AdminDashboard;
use App\Filament\Resources\MantenimientoResource\Actions\MantenimientoAcciones;
use App\Filament\Resources\SolicitudResource\Pages\CreateSolicitud;
use App\Filament\ServicioSocial\Pages\CatalogosPage;
use App\Filament\ServicioSocial\Pages\Dashboard as SSDashboard;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\DetalleSolicitud;
use App\Models\Inventario;
use App\Models\Mantenimiento;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Receptor;
use App\Models\Solicitud;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\InventarioCambioAreaService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ErrorHandlingUxTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $ssUser;

    private Departamento $depto;

    private Departamento $depto2;

    private Area $area;

    private Area $area2;

    private Material $material;

    private Receptor $receptor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create([
            'name' => 'Carlos Administrador',
            'email' => 'admin.ux@tecnm.edu.mx',
            'activo' => true,
            'tipo_usuario' => 'Administrador',
        ]);
        $this->admin->assignRole(RoleEnum::ADMIN->value);

        $this->ssUser = User::factory()->create([
            'name' => 'María López',
            'email' => 'maria.ux@tecnm.edu.mx',
            'activo' => true,
            'tipo_usuario' => 'Servicio',
        ]);
        $this->ssUser->assignRole(RoleEnum::SERVICIO_SOCIAL->value);

        $this->depto = Departamento::create(['nombre' => 'Sistemas UX']);
        $this->depto2 = Departamento::create(['nombre' => 'Industrial UX']);
        $this->area = Area::create(['nombre' => 'Lab A', 'id_departamento' => $this->depto->id_departamento]);
        $this->area2 = Area::create(['nombre' => 'Lab B', 'id_departamento' => $this->depto2->id_departamento]);

        $unidad = UnidadMedida::create(['nombre' => 'Pieza', 'abreviatura' => 'pza']);
        $tipo = TipoMaterial::create(['nombre' => 'Cómputo']);
        $marca = MarcaMaterial::create(['nombre' => 'Dell']);
        $this->material = Material::create([
            'nombre' => 'OptiPlex 7090',
            'modelo' => '7090',
            'id_unidad' => $unidad->id_unidad,
            'id_marca' => $marca->id_marca,
            'id_tipodematerial' => $tipo->id_tipodematerial,
        ]);

        $this->receptor = Receptor::create([
            'nombre' => 'Luis',
            'apellido_paterno' => 'Ramírez',
            'id_area' => $this->area->id_area,
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function crearEquipo(array $overrides = []): Inventario
    {
        static $seq = 1;
        $n = $seq++;

        return Inventario::create(array_merge([
            'id_producto' => $this->material->id_producto,
            'id_usuario' => $this->admin->id,
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
            'codigo' => sprintf('UX-EQ-%04d', $n),
            'num_serie' => sprintf('SN-UX-%04d', $n),
            'modelo' => '7090',
            'estado' => EstadoInventario::Disponible->value,
            'estado_registro' => 'Aprobado',
            'aprobado' => true,
            'tipo_propiedad' => 'Propio',
            'fecha_registro' => now()->toDateString(),
        ], $overrides));
    }

    // =========================================================================
    // GRUPO 1: ERROR HANDLING (UX-01..UX-08, UX-14, UX-20)
    // =========================================================================

    public function test_ux01_sigem_network_js_mapea_confirmar_baja_y_cambio_sin_eliminando(): void
    {
        $js = file_get_contents(public_path('js/sigem-network.js'));
        $this->assertNotFalse($js);

        $this->assertStringContainsString("'confirmar baja': 'Procesando baja...'", $js);
        $this->assertStringContainsString("'confirmar cambio': 'Aplicando cambio...'", $js);
        $this->assertStringContainsString("'confirmar': 'Procesando...'", $js);
        $this->assertStringNotContainsString("'confirmar': 'Eliminando...'", $js);
        $this->assertStringContainsString('function getLoadingText', $js);
    }

    public function test_ux03_ux14_sigem_network_js_deshabilita_boton_limpia_en_fail_y_sin_reintentando(): void
    {
        $js = file_get_contents(public_path('js/sigem-network.js'));
        $this->assertNotFalse($js);

        $this->assertStringContainsString('button.disabled = true', $js);
        $this->assertStringContainsString('button.disabled = false', $js);
        $this->assertStringContainsString('clearRequestState()', $js);
        $this->assertStringContainsString('status === 419', $js);
        $this->assertStringContainsString('status === 403', $js);
        $this->assertStringContainsString('status === 429', $js);
        $this->assertStringContainsString('status >= 500', $js);
        $this->assertStringNotContainsString('reintentando...', $js);
    }

    public function test_regresion_sigem_network_js_usa_set_timeout_no_queue_microtask_para_disabled(): void
    {
        $js = file_get_contents(public_path('js/sigem-network.js'));
        $this->assertNotFalse($js);

        $this->assertStringContainsString('setTimeout(() => {', $js);
        $this->assertStringNotContainsString('queueMicrotask(', $js);
        $this->assertStringContainsString('button.form.checkValidity()', $js);
    }

    public function test_ux02_baja_equipo_en_mantenimiento_muestra_notificacion_en_dashboard(): void
    {
        $equipo = $this->crearEquipo(['estado' => EstadoInventario::EnMantenimiento->value]);
        Mantenimiento::create([
            'id_inventario' => $equipo->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Personal Técnico',
            'nombre_tecnico' => 'Técnico UX',
            'descripcion_falla' => 'Falla activa que impide dar de baja',
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoMantenimiento::EnProceso->value,
        ]);

        $motivoValido = array_key_first(\App\Support\SigemBajaFormatHelper::motivosBajaOptions());

        Livewire::test(AdminDashboard::class)
            ->callAction('darBaja', data: [
                'motivo_baja' => $motivoValido,
                'observaciones_baja' => 'Prueba bloqueo por mantenimiento activo',
            ], arguments: [
                'id' => $equipo->id_inventario,
                'record' => $equipo->id_inventario,
            ])
            ->assertNotified('No se pudo procesar la baja');

        $this->assertSame(EstadoInventario::EnMantenimiento->value, $equipo->fresh()->estado);
    }

    public function test_ux02_cambio_area_equipo_en_mantenimiento_muestra_notificacion_en_dashboard(): void
    {
        $equipo = $this->crearEquipo([
            'estado' => EstadoInventario::EnMantenimiento->value,
        ]);

        Livewire::test(AdminDashboard::class)
            ->callAction('cambiarArea', data: [
                'departamento_id' => $this->depto2->id_departamento,
                'area_id' => $this->area2->id_area,
                'jefe_departamento' => 'Dr. Jefe Prueba',
                'motivo' => 'Intento cambio estando en mantenimiento',
            ], arguments: [
                'id' => $equipo->id_inventario,
                'record' => $equipo->id_inventario,
            ])
            ->assertNotified('No se pudo realizar el cambio de área');

        $this->assertSame($this->area->id_area, $equipo->fresh()->area_id);
    }

    public function test_ux02_ux19_mantenimiento_mensaje_error_usa_label_legible(): void
    {
        $equipo = $this->crearEquipo();
        $mant = Mantenimiento::create([
            'id_inventario' => $equipo->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Personal Técnico',
            'nombre_tecnico' => 'Técnico UX',
            'descripcion_falla' => 'Falla de prueba para UX',
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoMantenimiento::Completado->value,
        ]);

        try {
            MantenimientoAcciones::autorizarMantenimiento($mant);
            $this->fail('Debió lanzar ValidationException');
        } catch (ValidationException $e) {
            $msg = collect($e->errors())->flatten()->first();
            $this->assertStringNotContainsString('Pendiente Revision Admin', (string) $msg);
            $this->assertStringContainsString('Completado', (string) $msg);
        }
    }

    public function test_ux04_pdf_solicitud_pendiente_en_navegador_retorna_html_amigable_422(): void
    {
        $sol = Solicitud::create([
            'id_usuario' => $this->ssUser->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
            'fecha_solicitud' => now()->toDateString(),
            'estado' => 'Pendiente',
        ]);
        DetalleSolicitud::create([
            'id_solicitud' => $sol->id_solicitud,
            'id_producto' => $this->material->id_producto,
            'cantidad' => 1,
        ]);

        $response = $this->actingAs($this->admin)
            ->get(route('reportes.pdf', ['tipo' => 'entrega', 'id' => $sol->id_solicitud]));

        $response->assertStatus(422);
        $this->assertStringContainsString('text/html', (string) $response->headers->get('Content-Type'));
        $response->assertSee('No se pudo generar el documento');
        $response->assertSee('Volver / Cerrar');
    }

    public function test_ux04_pdf_orden_trabajo_cancelada_retorna_html_en_navegador_y_json_en_api(): void
    {
        $equipo = $this->crearEquipo();
        $mant = Mantenimiento::create([
            'id_inventario' => $equipo->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Personal Técnico',
            'nombre_tecnico' => 'Técnico UX',
            'descripcion_falla' => 'Falla cancelada',
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoMantenimiento::Cancelado->value,
        ]);

        $url = route('reportes.pdf', ['tipo' => 'orden_trabajo', 'id' => $mant->id_mantenimiento]);

        $htmlRes = $this->actingAs($this->admin)->get($url);
        $htmlRes->assertStatus(422)
            ->assertSee('No se puede generar la Orden de Trabajo de un mantenimiento cancelado.');
        $this->assertStringContainsString('text/html', (string) $htmlRes->headers->get('Content-Type'));

        $jsonRes = $this->actingAs($this->admin)->getJson($url);
        $jsonRes->assertStatus(422)
            ->assertJsonFragment(['message' => 'No se puede generar la Orden de Trabajo de un mantenimiento cancelado.']);
    }

    public function test_ux05_paginas_error_429_503_y_pdf_error_existen_y_renderizan_en_espanol(): void
    {
        $html429 = view('errors.429')->render();
        $this->assertStringContainsString('429', $html429);
        $this->assertStringContainsString('Demasiadas solicitudes', $html429);

        $html503 = view('errors.503')->render();
        $this->assertStringContainsString('503', $html503);
        $this->assertStringContainsString('Servicio en mantenimiento', $html503);

        $htmlPdf = view('errors.pdf-error', [
            'codigo' => 422,
            'titulo' => 'No se pudo generar el documento',
            'mensaje' => 'Estado no elegible para descarga.',
        ])->render();
        $this->assertStringContainsString('Estado no elegible para descarga.', $htmlPdf);
        $this->assertStringContainsString('Volver / Cerrar', $htmlPdf);
    }

    public function test_ux06_ver_y_editar_equipo_eliminado_muestra_notificacion_amigable(): void
    {
        $equipo = $this->crearEquipo([
            'area_id' => null,
            'departamento_id' => null,
        ]);
        $id = $equipo->id_inventario;
        $equipo->delete();

        Livewire::test(AdminDashboard::class)
            ->call('verEquipo', $id)
            ->assertNotified('Registro no disponible');

        Livewire::test(AdminDashboard::class)
            ->call('editarEquipo', $id)
            ->assertNotified('Registro no disponible');
    }

    public function test_ux07_login_muestra_alerta_flash_de_cuenta_desactivada(): void
    {
        auth()->logout();

        $this->withSession(['error' => 'Tu cuenta ha sido desactivada. Contacta al administrador.'])
            ->get('/admin/login')
            ->assertOk()
            ->assertSee('Tu cuenta ha sido desactivada. Contacta al administrador.')
            ->assertSee('role="alert"', false);

        $this->withSession(['error' => 'Tu cuenta ha sido desactivada.'])
            ->get('/servicio-social/login')
            ->assertOk()
            ->assertSee('Tu cuenta ha sido desactivada.');
    }

    public function test_ux08_guest_en_ss_redirige_a_login_ss_y_403_419_respetan_panel(): void
    {
        auth()->logout();

        $this->get('/servicio-social')
            ->assertRedirect('/servicio-social/login');

        $this->get('/admin')
            ->assertRedirect('/admin/login');

        // 403 autenticado como Admin -> apunta a /admin (no a /admin/login)
        $this->actingAs($this->admin);
        $html403Admin = view('errors.403')->render();
        $this->assertStringContainsString('/admin"', $html403Admin);
        $this->assertStringNotContainsString('/admin/login', $html403Admin);

        // 403 autenticado como SS -> apunta a /servicio-social (no a /servicio-social/login)
        $this->actingAs($this->ssUser);
        $html403SS = view('errors.403')->render();
        $this->assertStringContainsString('/servicio-social"', $html403SS);
        $this->assertStringNotContainsString('/servicio-social/login', $html403SS);

        // 419 con referer de servicio-social -> apunta a /servicio-social/login
        $this->app['request']->headers->set('referer', url('/servicio-social/solicituds'));
        $html419SS = view('errors.419')->render();
        $this->assertStringContainsString('/servicio-social/login', $html419SS);
    }

    public function test_ux20_reportes_controller_export_maneja_errores_con_try_catch(): void
    {
        $src = file_get_contents(app_path('Http/Controllers/ReportesController.php'));
        $this->assertNotFalse($src);
        $this->assertStringContainsString('public function export(', $src);
        $this->assertStringContainsString('responderErrorDocumento(', $src);
        $this->assertStringContainsString('Error al exportar el reporte', $src);
    }

    // =========================================================================
    // GRUPO 2: VALIDACIONES Y PROTECCIONES (UX-09, UX-10, UX-15)
    // =========================================================================

    public function test_ux09_cambiar_area_directo_rechaza_area_eliminada_en_papelera(): void
    {
        $equipo = $this->crearEquipo();
        $this->area2->delete();

        $this->expectException(ValidationException::class);

        InventarioCambioAreaService::cambiarAreaDirecto(
            $equipo,
            $this->depto2->id_departamento,
            $this->area2->id_area,
            null,
            null,
            'Cambio a área borrada',
            $this->admin->id
        );
    }

    public function test_ux09_cambiar_area_directo_rechaza_departamento_eliminado(): void
    {
        $equipo = $this->crearEquipo();
        $deptoTemporal = Departamento::create(['nombre' => 'Depto Temporal UX']);
        $deptoTemporal->delete();

        $this->expectException(ValidationException::class);

        InventarioCambioAreaService::cambiarAreaDirecto(
            $equipo,
            $deptoTemporal->id_departamento,
            $this->area->id_area,
            null,
            null,
            'Cambio a depto borrado',
            $this->admin->id
        );
    }

    public function test_ux09_solicitar_cambio_area_rechaza_area_eliminada(): void
    {
        $equipo = $this->crearEquipo();
        $this->area2->delete();

        $this->expectException(ValidationException::class);

        InventarioCambioAreaService::solicitarCambioArea(
            $equipo,
            $this->depto2->id_departamento,
            $this->area2->id_area,
            null,
            null,
            'Solicitud a área borrada',
            $this->ssUser->id
        );
    }

    public function test_ux10_paneles_admin_y_ss_tienen_unsaved_changes_alerts_habilitado(): void
    {
        $this->assertTrue(Filament::getPanel('admin')->hasUnsavedChangesAlerts());
        $this->assertTrue(Filament::getPanel('servicio-social')->hasUnsavedChangesAlerts());
    }

    public function test_ux15_solicitud_rechaza_fecha_futura(): void
    {
        $this->crearEquipo(['estado' => EstadoInventario::Disponible->value]);

        Livewire::test(CreateSolicitud::class)
            ->fillForm([
                'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
                'fecha_solicitud' => now()->addDays(10)->toDateString(),
                'id_receptor' => $this->receptor->id_receptor,
                'id_producto' => $this->material->id_producto,
                'cantidad' => 1,
            ])
            ->call('create')
            ->assertHasFormErrors(['fecha_solicitud']);
    }

    public function test_ux15_formularios_inventario_validan_max_date_y_garantia_post_factura(): void
    {
        $createSrc = file_get_contents(app_path('Filament/Resources/InventarioResource/Schemas/CreateFormSchema.php'));
        $editSrc = file_get_contents(app_path('Filament/Resources/InventarioResource/Schemas/EditFormTabs.php'));

        foreach ([$createSrc, $editSrc] as $src) {
            $this->assertNotFalse($src);
            $this->assertStringContainsString('->maxDate(now())', $src);
            $this->assertStringContainsString('no puede ser anterior a la fecha de compra/factura', $src);
        }
    }

    // =========================================================================
    // GRUPO 3: ESTADOS VACÍOS, LOADING Y ACCESIBILIDAD (UX-11, UX-12, UX-16)
    // =========================================================================

    public function test_ux11_dashboard_distingue_vacio_sin_datos_vs_sin_coincidencias_con_filtros(): void
    {
        // 1. BD vacía sin filtros
        Livewire::test(AdminDashboard::class)
            ->assertSee('No hay datos para mostrar')
            ->assertDontSee('Sin coincidencias para los filtros actuales');

        // 2. Con equipo registrado pero filtro sin coincidencias
        $this->crearEquipo(['codigo' => 'EQUIPO-REAL-01']);

        Livewire::test(AdminDashboard::class)
            ->set('tableColumnSearches.busqueda', 'TERMINO-INEXISTENTE-XYZ')
            ->assertSee('Sin coincidencias para los filtros actuales')
            ->assertSee('Quitar filtros');
    }

    public function test_ux12_command_palette_y_card_grafica_tienen_indicadores_de_carga(): void
    {
        $palSrc = file_get_contents(resource_path('views/livewire/command-palette.blade.php'));
        $this->assertNotFalse($palSrc);
        $this->assertStringContainsString('wire:loading wire:target="q"', $palSrc);
        $this->assertStringContainsString('aria-live="polite"', $palSrc);

        $cardSrc = file_get_contents(resource_path('views/components/reportes/card-grafica.blade.php'));
        $this->assertNotFalse($cardSrc);
        $this->assertStringContainsString('Cargando datos de la gráfica...', $cardSrc);
        $this->assertStringContainsString('wire:loading.attr="disabled"', $cardSrc);
        $this->assertStringContainsString('Generando...', $cardSrc);
    }

    public function test_ux16_accesibilidad_aria_live_y_escape_en_side_panel(): void
    {
        $sideSrc = file_get_contents(resource_path('views/components/dashboard/side-panel.blade.php'));
        $this->assertNotFalse($sideSrc);
        $this->assertStringContainsString('@keydown.escape.window', $sideSrc);
        $this->assertStringContainsString('role="complementary"', $sideSrc);

        $archivosConAriaLive = [
            resource_path('views/components/dashboard/table-filas.blade.php'),
            resource_path('views/components/dashboard/table-paginacion.blade.php'),
            resource_path('views/livewire/command-palette.blade.php'),
            resource_path('views/components/reportes/card-grafica.blade.php'),
            resource_path('views/components/configuracion/config-bitacora.blade.php'),
            resource_path('views/components/configuracion/config-papelera.blade.php'),
            resource_path('views/filament/servicio-social/pages/catalogos.blade.php'),
        ];

        foreach ($archivosConAriaLive as $path) {
            $contenido = file_get_contents($path);
            $this->assertNotFalse($contenido, "No se pudo leer {$path}");
            $this->assertStringContainsString('aria-live="polite"', $contenido, "Falta aria-live en {$path}");
        }
    }

    // =========================================================================
    // GRUPO 4: UX MENOR Y TRADUCCIONES (UX-17, UX-18, UX-19)
    // =========================================================================

    public function test_ux17_saludo_ss_muestra_nombre_real_y_nota_catalogos_corregida(): void
    {
        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        Livewire::test(SSDashboard::class)
            ->assertSee('María')
            ->assertDontSee(', Alumno');

        Livewire::test(CatalogosPage::class)
            ->assertSee('No puedes modificar los catálogos — el administrador los mantiene actualizados.')
            ->assertDontSee('No puedes modificarla');
    }

    public function test_ux18_error_layout_permite_scroll_y_scss_sin_fuentes_menores_a_12px(): void
    {
        $layout = file_get_contents(resource_path('views/errors/layout.blade.php'));
        $this->assertNotFalse($layout);
        $this->assertStringContainsString('overflow-y: auto', $layout);
        $this->assertStringNotContainsString('overflow: hidden', $layout);

        $scssFiles = glob(public_path('css/scss/*.scss')) ?: [];
        $this->assertNotEmpty($scssFiles);

        foreach ($scssFiles as $file) {
            $css = file_get_contents($file);
            $this->assertNotFalse($css);
            $this->assertDoesNotMatchRegularExpression(
                '/font-size:\s*(9|10|11)(\.\d+)?px/',
                $css,
                "Se encontró fuente menor a 12px en {$file}"
            );
        }
    }

    public function test_ux19_traducciones_passwords_y_pagination_en_espanol(): void
    {
        $this->assertFileExists(lang_path('es/passwords.php'));
        $this->assertFileExists(lang_path('es/pagination.php'));

        app()->setLocale('es');
        $this->assertSame('Tu contraseña ha sido restablecida.', __('passwords.reset'));
        $this->assertStringContainsString('Anterior', __('pagination.previous'));
        $this->assertStringContainsString('Siguiente', __('pagination.next'));
    }

    // =========================================================================
    // GRUPO 5: BLOQUEADORES PRE-MERGE (FASE 1)
    // =========================================================================

    public function test_premerge_sigem_network_js_usa_hook_request_para_toasts_http(): void
    {
        $js = file_get_contents(public_path('js/sigem-network.js'));
        $this->assertNotFalse($js);

        $this->assertStringContainsString("Livewire.hook('request'", $js);
        $this->assertStringContainsString('preventDefault()', $js);
        $this->assertStringContainsString('let settled = false', $js);
    }

    public function test_premerge_sigem_network_js_excluye_wire_confirm_y_logout(): void
    {
        $js = file_get_contents(public_path('js/sigem-network.js'));
        $this->assertNotFalse($js);

        $this->assertStringContainsString("hasAttribute('wire:confirm')", $js);
        $this->assertStringContainsString('sigem-logout', $js);
    }

    public function test_premerge_sigem_network_js_resetea_botones_en_pageshow_bfcache(): void
    {
        $js = file_get_contents(public_path('js/sigem-network.js'));
        $this->assertNotFalse($js);

        $this->assertStringContainsString("window.addEventListener('pageshow'", $js);
        $this->assertStringContainsString('event.persisted', $js);
    }

    public function test_premerge_js_externos_tienen_cache_busting_con_filemtime(): void
    {
        $config = file_get_contents(app_path('Providers/Filament/Concerns/ConPanelConfig.php'));
        $this->assertNotFalse($config);

        $this->assertStringContainsString("filemtime(public_path('js/sigem-network.js'))", $config);
        $this->assertStringContainsString("filemtime(public_path('js/sigem-titles.js'))", $config);

        auth()->logout();
        $response = $this->get('/admin/login');
        $response->assertOk();
        $response->assertSee('sigem-network.js?v=', false);
        $response->assertSee('sigem-titles.js?v=', false);
    }

    public function test_premerge_render_yaml_sin_cron_plan_free_y_entrypoint_limpia_en_arranque(): void
    {
        $renderYaml = file_get_contents(base_path('render.yaml'));
        $entrypoint = file_get_contents(base_path('docker/entrypoint.sh'));
        $this->assertNotFalse($renderYaml);
        $this->assertNotFalse($entrypoint);

        $this->assertStringNotContainsString('type: cron', $renderYaml);
        $this->assertStringContainsString('activitylog:clean', $entrypoint);
        $this->assertStringContainsString('schedule:run', $entrypoint);
    }

    public function test_premerge_indice_detalle_solicitud_preserva_fk_en_mysql_y_indexa_id_producto(): void
    {
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasIndex('detalle_solicitud', 'det_sol_producto_solicitud_inv_idx'));
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasIndex('detalle_solicitud', 'detalle_solicitud_id_producto_foreign'));
    }

    public function test_premerge_charts_js_con_tope_reintentos_y_dockerignore_excluye_backstop(): void
    {
        $chartsJs = file_get_contents(public_path('js/sigem-reportes-charts.js'));
        $dockerignore = file_get_contents(base_path('.dockerignore'));
        $this->assertNotFalse($chartsJs);
        $this->assertNotFalse($dockerignore);

        $this->assertStringContainsString('_retryCount', $chartsJs);
        $this->assertStringContainsString('_destroyed = true', $chartsJs);
        $this->assertStringContainsString('backstop.json', $dockerignore);
        $this->assertStringContainsString('backstop_data/', $dockerignore);
    }

    // =========================================================================
    // GRUPO 6: SENTRY, DOCUMENTACIÓN Y LIMPIEZA BD (FASE 2)
    // =========================================================================

    public function test_fase2_sentry_config_existe_y_usa_env_sentry_dsn(): void
    {
        $this->assertFileExists(config_path('sentry.php'));

        $sentryConfig = file_get_contents(config_path('sentry.php'));
        $this->assertNotFalse($sentryConfig);
        $this->assertStringContainsString("env('SENTRY_DSN')", $sentryConfig);
        $this->assertEmpty(config('sentry.dsn'));
    }

    public function test_fase2_bootstrap_app_registra_sentry_reportable_y_env_example_tiene_dsn(): void
    {
        $bootstrap = file_get_contents(base_path('bootstrap/app.php'));
        $envExample = file_get_contents(base_path('.env.example'));
        $this->assertNotFalse($bootstrap);
        $this->assertNotFalse($envExample);

        $this->assertStringContainsString('Sentry', $bootstrap);
        $this->assertStringContainsString('captureUnhandledException', $bootstrap);
        $this->assertStringContainsString('SENTRY_DSN=', $envExample);
        $this->assertStringContainsString('SENTRY_TRACES_SAMPLE_RATE=0.0', $envExample);
    }

    public function test_fase2_readme_actualizado_con_tests_y_seeder_correcto(): void
    {
        $readme = file_get_contents(base_path('README.md'));
        $this->assertNotFalse($readme);

        $this->assertStringContainsString('787', $readme);
        $this->assertStringContainsString('RolesAndPermissionsSeeder', $readme);
        $this->assertStringNotContainsString('RolePermissionSeeder', $readme);
        $this->assertStringNotContainsString('491 tests', $readme);
    }

    public function test_fase2_deploy_md_actualizado_a_render_tidb_sin_sqlite(): void
    {
        $deploy = file_get_contents(base_path('DEPLOY.md'));
        $this->assertNotFalse($deploy);

        $this->assertStringNotContainsString('SQLite', $deploy);
        $this->assertStringNotContainsString('sqlite', $deploy);
        $this->assertStringContainsString('TiDB', $deploy);
        $this->assertStringContainsString('render.yaml', $deploy);
    }

    public function test_fase2_backups_y_runbook_actualizados_para_laravel_12_y_render_free(): void
    {
        $backups = file_get_contents(base_path('BACKUPS.md'));
        $runbook = file_get_contents(base_path('RUNBOOK.md'));
        $this->assertNotFalse($backups);
        $this->assertNotFalse($runbook);

        $this->assertStringContainsString('MAIL_SCHEME', $backups);
        $this->assertStringNotContainsString('MAIL_ENCRYPTION', $backups);
        $this->assertStringNotContainsString('Render Shell', $runbook);
        $this->assertStringNotContainsString('php artisan down', $runbook);
        $this->assertStringNotContainsString('php artisan migrate:rollback', $runbook);
    }

    public function test_fase2_limpieza_bd_configurada_con_retencion_30_dias_y_comando_prune(): void
    {
        $this->assertSame(30, (int) config('activitylog.delete_records_older_than_days'));

        $entrypoint = file_get_contents(base_path('docker/entrypoint.sh'));
        $this->assertNotFalse($entrypoint);
        $this->assertStringContainsString('sigem:prune-db', $entrypoint);

        $this->artisan('sigem:prune-db')->assertSuccessful();
    }
}
