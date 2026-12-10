<?php

namespace Tests\Feature\Security;

use App\Enums\EstadoInventario;
use App\Filament\Concerns\ConModalesBajaCambio;
use App\Filament\Pages\Dashboard as AdminDashboard;
use App\Filament\Resources\InventarioResource\Schemas\EditFormTabs;
use App\Filament\Resources\MantenimientoResource\Pages\CreateMantenimiento;
use App\Filament\Resources\MantenimientoResource\Schemas\MantenimientoFormSchema;
use App\Filament\Resources\SolicitudResource\Pages\CreateSolicitud;
use App\Filament\Resources\SolicitudResource\Schemas\SolicitudFormSchema;
use App\Filament\ServicioSocial\Pages\CatalogosPage;
use App\Filament\ServicioSocial\Pages\Dashboard as SSDashboard;
use App\Filament\ServicioSocial\Pages\ReportesPage as SSReportesPage;
use App\Filament\ServicioSocial\Resources\InventarioResource as SSInventarioResource;
use App\Filament\ServicioSocial\Resources\SolicitudResource\Pages\EditSolicitud as SSEditSolicitud;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\Inventario;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Proveedor;
use App\Models\Receptor;
use App\Models\Salon;
use App\Models\Solicitud;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\InventarioCambioService;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServicioSocialUserSeeder;
use Filament\Facades\Filament;
use Filament\Forms\ComponentContainer;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class BloqueASecurityTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected User $ssUser;
    protected Departamento $depto;
    protected Area $area;
    protected Salon $salon;
    protected Material $material;
    protected Receptor $receptor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AdminUserSeeder::class);
        $this->seed(ServicioSocialUserSeeder::class);

        $this->adminUser = User::where('email', 'admin@tecnm.edu.mx')->firstOrFail();
        $this->ssUser = User::where('email', 'servicio@tecnm.edu.mx')->firstOrFail();

        $this->depto = Departamento::firstOrCreate(
            ['nombre' => 'Depto Seguridad Test'],
            ['encargado' => 'Ing. Encargado Original']
        );
        $this->area = Area::firstOrCreate([
            'nombre' => 'Área Seguridad',
            'id_departamento' => $this->depto->id_departamento,
        ]);
        $this->salon = Salon::firstOrCreate([
            'nombre' => 'Aula S1',
            'area_id' => $this->area->id_area,
        ]);

        $marca = MarcaMaterial::firstOrCreate(['nombre' => 'HP']);
        $tipo = TipoMaterial::firstOrCreate(['nombre' => 'Equipo Seguridad']);
        $unidad = UnidadMedida::firstOrCreate(['nombre' => 'Pieza']);

        $this->material = Material::firstOrCreate(
            ['nombre' => 'PC Seguridad'],
            [
                'id_marca' => $marca->id_marca,
                'id_tipodematerial' => $tipo->id_tipodematerial,
                'id_unidad' => $unidad->id_unidad,
                'stock_minimo' => 1,
            ]
        );

        $this->receptor = Receptor::firstOrCreate([
            'nombre' => 'Receptor',
            'apellido_paterno' => 'Prueba',
            'apellido_materno' => 'Test',
            'id_area' => $this->area->id_area,
        ]);
    }

    protected function crearEquipo(array $overrides = []): Inventario
    {
        return Inventario::create(array_merge([
            'id_producto' => $this->material->id_producto,
            'id_usuario' => $this->adminUser->id,
            'codigo' => 'INV-SEC-' . strtoupper(substr(uniqid(), -6)),
            'num_serie' => 'SN-SEC-' . strtoupper(substr(uniqid(), -6)),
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
    // A1: XSS Almacenado
    // =========================================================================

    public function test_a1_tabla_celda_escapa_script_inyectado(): void
    {
        $html = Blade::render(
            '<x-reportes.tabla-celda header="Nombre" :valor="$valor" />',
            ['valor' => '<script>alert(1)</script>']
        );

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function test_a1_dashboard_y_list_inventarios_usan_directiva_js_en_wire_click(): void
    {
        $tableBlade = File::get(resource_path('views/components/dashboard/table.blade.php'));
        $splitBlade = File::get(resource_path('views/filament/resources/inventario/pages/list-inventarios-split.blade.php'));

        $this->assertStringContainsString('@js($catNom)', $tableBlade);
        $this->assertStringNotContainsString("'{{ \$catNom }}'", $tableBlade);

        $this->assertStringContainsString('@js($catNom)', $splitBlade);
        $this->assertStringNotContainsString("'{{ \$catNom }}'", $splitBlade);
    }

    // =========================================================================
    // A2: Autorización en PDFs, Exportaciones y Reportes
    // =========================================================================

    public function test_a2_pdf_baja_bloquea_sin_auth_y_sin_permiso(): void
    {
        $invBaja = $this->crearEquipo([
            'estado' => EstadoInventario::DadoDeBaja->value,
            'motivo_baja' => 'Obsolescencia',
            'fecha_baja' => now()->toDateString(),
        ]);

        // Sin autenticación -> redirige a login antes de Route Model Binding
        $this->get(route('sigem.pdf.baja', ['inventario' => $invBaja]))
            ->assertRedirect('/admin/login');

        // Usuario autenticado sin permiso inventario.ver -> 403
        $sinRol = User::factory()->create(['activo' => true]);
        $this->actingAs($sinRol)
            ->get(route('sigem.pdf.baja', ['inventario' => $invBaja]))
            ->assertForbidden();
    }

    public function test_a2_pdf_cambio_area_rechaza_usuario_sin_permiso(): void
    {
        $inv = $this->crearEquipo();
        $sinRol = User::factory()->create(['activo' => true]);

        $this->actingAs($sinRol)
            ->get(route('pdf.cambio.area', $inv))
            ->assertForbidden();
    }

    public function test_a2_export_valida_whitelist_y_restringe_reportes_de_admin_para_ss(): void
    {
        // Tipo fuera de whitelist -> 403 incluso para Admin
        $this->actingAs($this->adminUser)
            ->get(route('reportes.export', ['tipo' => 'tipo_inexistente_xss']))
            ->assertForbidden();

        // SS no puede exportar reportes exclusivos de Admin
        $this->actingAs($this->ssUser)
            ->get(route('reportes.export', ['tipo' => 'historico_actividad_usuario']))
            ->assertForbidden();

        $this->actingAs($this->ssUser)
            ->get(route('reportes.export', ['tipo' => 'rentas_gasto_mensual']))
            ->assertForbidden();

        // Si Admin oculta un reporte para SS en caché, SS no puede exportarlo
        Cache::forever('sigem_reportes_visibilidad_ss', ['inventario_general' => false]);
        $this->actingAs($this->ssUser)
            ->get(route('reportes.export', ['tipo' => 'inventario_general']))
            ->assertForbidden();
        Cache::forget('sigem_reportes_visibilidad_ss');
    }

    public function test_a2_ss_no_puede_ejecutar_toggle_visibilidad_reportes(): void
    {
        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        Livewire::test(SSReportesPage::class)
            ->call('toggleVisibilidad', 'historico_actividad_usuario')
            ->assertForbidden();
    }

    // =========================================================================
    // A3: Usuarios desactivados + Gate::before + anti auto-eliminación
    // =========================================================================

    public function test_a3_usuario_desactivado_es_bloqueado_en_rutas_web_y_panel(): void
    {
        $inactivo = User::factory()->create([
            'tipo_usuario' => 'Administrador',
            'activo' => false,
        ]);
        $inactivo->assignRole('Administrador');

        // Gate::before retorna false para usuario inactivo
        $this->assertFalse($inactivo->can('viewAny', Inventario::class));

        // Ruta web protegida expulsa al usuario inactivo
        $this->actingAs($inactivo)
            ->get(route('reportes.export', ['tipo' => 'inventario_general']))
            ->assertRedirect('/admin/login');
        $this->assertGuest();

        // Panel Admin también bloquea al usuario inactivo
        $this->actingAs($inactivo)
            ->get('/admin')
            ->assertStatus(403);
    }

    public function test_a3_admin_no_puede_auto_eliminarse_ni_eliminar_admin_principal(): void
    {
        $otroAdmin = User::factory()->create([
            'email' => 'admin2@tecnm.edu.mx',
            'tipo_usuario' => 'Administrador',
            'activo' => true,
        ]);
        $otroAdmin->assignRole('Administrador');

        // Ningún admin puede auto-eliminarse
        $this->assertFalse($otroAdmin->can('delete', $otroAdmin));
        $this->assertFalse($otroAdmin->can('forceDelete', $otroAdmin));
        $this->assertFalse($this->adminUser->can('delete', $this->adminUser));

        // Ningún admin puede eliminar a admin@tecnm.edu.mx
        $this->assertFalse($otroAdmin->can('delete', $this->adminUser));
        $this->assertFalse($otroAdmin->can('forceDelete', $this->adminUser));

        // Pero sí puede eliminar a otro usuario regular
        $this->assertTrue($this->adminUser->can('delete', $this->ssUser));
    }

    // =========================================================================
    // A4: Campos Hidden no manipulables en Solicitudes y Mantenimiento
    // =========================================================================

    public function test_a4_hidden_fields_solicitud_y_mantenimiento_no_se_deshidratan(): void
    {
        $solForm = SolicitudFormSchema::getSchema(
            \Filament\Forms\Form::make(new class extends \Livewire\Component implements \Filament\Forms\Contracts\HasForms {
                use \Filament\Forms\Concerns\InteractsWithForms;
                public function render() { return ''; }
            })
        );
        $solHidden = collect($solForm->getFlatComponents(withHidden: true))
            ->filter(fn ($c) => $c instanceof Hidden)
            ->keyBy(fn (Hidden $c) => $c->getName());

        $this->assertFalse($solHidden->get('estado')->isDehydrated());
        $this->assertFalse($solHidden->get('id_usuario')->isDehydrated());

        $mantForm = MantenimientoFormSchema::getSchema(
            \Filament\Forms\Form::make(new class extends \Livewire\Component implements \Filament\Forms\Contracts\HasForms {
                use \Filament\Forms\Concerns\InteractsWithForms;
                public function render() { return ''; }
            })
        );
        $mantHidden = collect($mantForm->getFlatComponents(withHidden: true))
            ->filter(fn ($c) => $c instanceof Hidden)
            ->keyBy(fn (Hidden $c) => $c->getName());

        $this->assertFalse($mantHidden->get('estado')->isDehydrated());
        $this->assertFalse($mantHidden->get('id_usuario_solicita')->isDehydrated());
    }

    public function test_a4_ss_no_puede_auto_autorizar_solicitud_ni_suplantar_usuario(): void
    {
        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        // Al crear siempre se fuerza estado = 'Pendiente' e id_usuario = auth()->id()
        $createPage = new class extends CreateSolicitud {
            public function testMutate(array $data): array
            {
                return $this->mutateFormDataBeforeCreate($data);
            }
        };
        $createdData = $createPage->testMutate([
            'tipo_solicitud' => 'Salida',
            'estado' => 'Autorizado',
            'id_usuario' => $this->adminUser->id,
        ]);
        $this->assertSame('Pendiente', $createdData['estado']);
        $this->assertSame($this->ssUser->id, $createdData['id_usuario']);

        // Al editar una solicitud pendiente, estado e id_usuario manipulados se descartan
        $solicitud = Solicitud::create([
            'id_usuario' => $this->ssUser->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Permanente',
            'fecha_solicitud' => now(),
            'estado' => 'Pendiente',
        ]);

        $editPage = new class extends SSEditSolicitud {
            public function setTestRecord(Solicitud $sol): void
            {
                $this->record = $sol;
            }
            public function testMutateSave(array $data): array
            {
                return $this->mutateFormDataBeforeSave($data);
            }
        };
        $editPage->setTestRecord($solicitud);
        $savedData = $editPage->testMutateSave([
            'estado' => 'Autorizado',
            'id_usuario' => $this->adminUser->id,
            'observaciones' => 'Actualizado',
        ]);
        $this->assertArrayNotHasKey('estado', $savedData);
        $this->assertArrayNotHasKey('id_usuario', $savedData);

        // En Mantenimiento también se fuerza estado e id_usuario_solicita al crear
        $createMant = new class extends CreateMantenimiento {
            public function testMutate(array $data): array
            {
                return $this->mutateFormDataBeforeCreate($data);
            }
        };
        $mantData = $createMant->testMutate([
            'estado' => 'Completado',
            'id_usuario_solicita' => $this->adminUser->id,
        ]);
        $this->assertSame('Pendiente Revision Admin', $mantData['estado']);
        $this->assertSame($this->ssUser->id, $mantData['id_usuario_solicita']);
    }

    // =========================================================================
    // A5: Bypass de permisos en SS — Inventario y Catálogos
    // =========================================================================

    public function test_a5_ss_no_puede_editar_equipos_sin_policy_ni_dados_de_baja(): void
    {
        $invActivo = $this->crearEquipo(['estado' => EstadoInventario::Disponible->value]);
        $invBaja = $this->crearEquipo(['estado' => EstadoInventario::DadoDeBaja->value]);

        $this->actingAs($this->ssUser);
        $this->assertFalse(SSInventarioResource::canEdit($invActivo));
        $this->assertFalse(SSInventarioResource::canEdit($invBaja));

        $this->actingAs($this->adminUser);
        $this->assertTrue(SSInventarioResource::canEdit($invActivo));
        $this->assertFalse(SSInventarioResource::canEdit($invBaja));
    }

    public function test_a5_ss_no_puede_seleccionar_estados_de_baja_en_edit_form(): void
    {
        $this->actingAs($this->ssUser);
        $container = ComponentContainer::make(new SSDashboard())->components(EditFormTabs::make());
        $estadoSelect = collect($container->getFlatComponents(withHidden: true))
            ->first(fn ($c) => $c instanceof Select && $c->getName() === 'estado');

        $this->assertInstanceOf(Select::class, $estadoSelect);
        $optionsSs = $estadoSelect->getOptions();
        $this->assertArrayNotHasKey('Dado de baja', $optionsSs);
        $this->assertArrayNotHasKey('Baja', $optionsSs);
        $this->assertArrayNotHasKey('Devuelto a Proveedor', $optionsSs);

        // E-02: Admin tampoco puede bypass de Baja/Mantenimiento desde edición libre (solo flujos dedicados)
        $this->actingAs($this->adminUser);
        $containerAdmin = ComponentContainer::make(new AdminDashboard())->components(EditFormTabs::make());
        $estadoAdmin = collect($containerAdmin->getFlatComponents(withHidden: true))
            ->first(fn ($c) => $c instanceof Select && $c->getName() === 'estado');
        $optionsAdmin = $estadoAdmin->getOptions();
        $this->assertArrayNotHasKey('Dado de baja', $optionsAdmin);
        $this->assertArrayNotHasKey('Solicitud de baja', $optionsAdmin);
        $this->assertArrayNotHasKey('En Mantenimiento', $optionsAdmin);
        $this->assertArrayHasKey('Devuelto a Proveedor', $optionsAdmin);
    }

    public function test_a5_modificar_todos_requiere_admin_y_omite_equipos_dados_de_baja(): void
    {
        $inv = $this->crearEquipo(['estado' => EstadoInventario::Disponible->value]);
        $invBaja = $this->crearEquipo(['estado' => EstadoInventario::DadoDeBaja->value]);

        // Servicio Social recibe 403 al intentar modificarTodos
        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        Livewire::test(SSDashboard::class)
            ->set('selectedRows', [(string) $inv->id_inventario])
            ->call('procesarModificarTodos', [
                'campo_a_modificar' => 'estado',
                'nuevo_estado' => EstadoInventario::Asignado->value,
            ])
            ->assertForbidden();

        $this->assertSame(EstadoInventario::Disponible->value, $inv->fresh()->estado);

        // Admin ejecuta aplicarModificarTodos -> omite Dado de baja
        $this->actingAs($this->adminUser);
        $res = InventarioCambioService::aplicarModificarTodos(
            [$inv->id_inventario, $invBaja->id_inventario],
            ['campo_a_modificar' => 'estado', 'nuevo_estado' => EstadoInventario::Asignado->value],
            true
        );

        $this->assertSame(1, $res['aplicados']);
        $this->assertSame(1, $res['omitidos']);
        $this->assertSame(EstadoInventario::Asignado->value, $inv->fresh()->estado);
        $this->assertSame(EstadoInventario::DadoDeBaja->value, $invBaja->fresh()->estado);
    }

    public function test_a5_ss_no_ve_datos_de_proveedores_en_catalogos(): void
    {
        Proveedor::create([
            'nombre_empresa' => 'Proveedor Secreto SA',
            'rfc' => 'PSE990101XYZ',
            'contacto_nombre' => 'Juan Secreto',
            'contacto_telefono' => '2299999999',
            'activo' => true,
        ]);

        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        $component = Livewire::test(CatalogosPage::class);
        $component->assertDontSee('Proveedor Secreto SA')
            ->assertDontSee('PSE990101XYZ');

        // Intentar cambiar manualmente a proveedores -> 403
        $component->call('setCatalogo', 'proveedores')
            ->assertForbidden();
    }

    public function test_a5_ss_no_puede_mutar_encargado_de_departamento_en_cambio_de_area(): void
    {
        $inv = $this->crearEquipo();
        $deptoDestino = Departamento::create([
            'nombre' => 'Depto Destino Protegido',
            'encargado' => 'Jefe Original Intacto',
        ]);
        $areaDestino = Area::create([
            'nombre' => 'Área Destino',
            'id_departamento' => $deptoDestino->id_departamento,
        ]);

        // SS ejecuta guardarMetadatosCambioArea -> NO muta departamento.encargado
        $this->actingAs($this->ssUser);
        ConModalesBajaCambio::guardarMetadatosCambioArea($inv, [
            'departamento_id' => $deptoDestino->id_departamento,
            'area_id' => $areaDestino->id_area,
            'jefe_departamento' => 'Atacante SS',
            'motivo' => 'Traslado solicitado',
        ], $this->depto, $this->area);

        $this->assertSame('Jefe Original Intacto', $deptoDestino->fresh()->encargado);

        // Admin SÍ puede actualizar encargado
        $this->actingAs($this->adminUser);
        ConModalesBajaCambio::guardarMetadatosCambioArea($inv, [
            'departamento_id' => $deptoDestino->id_departamento,
            'area_id' => $areaDestino->id_area,
            'jefe_departamento' => 'Jefe Actualizado Admin',
            'motivo' => 'Traslado autorizado',
        ], $this->depto, $this->area);

        $this->assertSame('Jefe Actualizado Admin', $deptoDestino->fresh()->encargado);
    }
}
