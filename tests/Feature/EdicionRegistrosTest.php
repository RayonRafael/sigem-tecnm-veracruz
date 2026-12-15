<?php

namespace Tests\Feature;

use App\Enums\EstadoInventario;
use App\Enums\RoleEnum;
use App\Filament\Pages\Dashboard as AdminDashboard;
use App\Filament\Pages\EditProfile;
use App\Filament\Resources\AreaResource;
use App\Filament\Resources\AreaResource\Pages\EditArea;
use App\Filament\Resources\DepartamentoResource;
use App\Filament\Resources\DepartamentoResource\Pages\EditDepartamento;
use App\Filament\Resources\InventarioResource\Actions\EditarEquipoAction;
use App\Filament\Resources\InventarioResource\Schemas\CreateFormSchema;
use App\Filament\Resources\InventarioResource\Schemas\EditFormTabs;
use App\Filament\Resources\MarcaMaterialResource;
use App\Filament\Resources\MarcaMaterialResource\Pages\EditMarcaMaterial;
use App\Filament\Resources\MaterialResource;
use App\Filament\Resources\MaterialResource\Pages\EditMaterial;
use App\Filament\Resources\ProveedorResource;
use App\Filament\Resources\ProveedorResource\Pages\EditProveedor;
use App\Filament\Resources\ReceptorResource;
use App\Filament\Resources\ReceptorResource\Pages\EditReceptor;
use App\Filament\Resources\ReceptorResource\Schemas\ReceptorSchema;
use App\Filament\Resources\SolicitudResource\Schemas\SolicitudFormSchema;
use App\Filament\Resources\TipoMaterialResource;
use App\Filament\Resources\TipoMaterialResource\Pages\EditTipoMaterial;
use App\Filament\Resources\UnidadMedidaResource;
use App\Filament\Resources\UnidadMedidaResource\Pages\EditUnidadMedida;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Schemas\CatalogoBaseFormSchema;
use App\Filament\ServicioSocial\Pages\Dashboard as ServicioSocialDashboard;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\HistorialEstado;
use App\Models\Inventario;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Proveedor;
use App\Models\Receptor;
use App\Models\Salon;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServicioSocialUserSeeder;
use Filament\Facades\Filament;
use Filament\Forms\ComponentContainer;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class EdicionRegistrosTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $otroAdmin;

    private User $ss;

    private Departamento $deptoA;

    private Departamento $deptoB;

    private Area $areaA;

    private Area $areaB;

    private TipoMaterial $tipo;

    private MarcaMaterial $marca;

    private UnidadMedida $unidad;

    private Material $material;

    private Proveedor $proveedor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AdminUserSeeder::class);
        $this->seed(ServicioSocialUserSeeder::class);

        $this->admin = User::where('email', 'admin@tecnm.edu.mx')->firstOrFail();
        $this->ss = User::where('email', 'servicio@tecnm.edu.mx')->firstOrFail();

        $this->otroAdmin = User::create([
            'name' => 'Segundo Admin',
            'email' => 'admin2@tecnm.edu.mx',
            'password' => Hash::make('AdminClave2026'),
            'tipo_usuario' => RoleEnum::ADMIN->value,
            'activo' => true,
        ]);
        $this->otroAdmin->assignRole(RoleEnum::ADMIN->value);

        $this->deptoA = Departamento::create(['nombre' => 'Depto Sistemas Edit']);
        $this->deptoB = Departamento::create(['nombre' => 'Depto Industrial Edit']);
        $this->areaA = Area::create(['nombre' => 'Lab Redes Edit', 'id_departamento' => $this->deptoA->id_departamento]);
        $this->areaB = Area::create(['nombre' => 'Lab Manufactura Edit', 'id_departamento' => $this->deptoB->id_departamento]);

        $this->tipo = TipoMaterial::create(['nombre' => 'Computo Edit', 'familia' => 'Equipo']);
        $this->marca = MarcaMaterial::create(['nombre' => 'Dell Edit']);
        $this->unidad = UnidadMedida::create(['nombre' => 'Pieza Edit', 'abreviatura' => 'pza']);
        $this->material = Material::create([
            'nombre' => 'Laptop Latitude Edit',
            'id_tipodematerial' => $this->tipo->id_tipodematerial,
            'id_marca' => $this->marca->id_marca,
            'id_unidad' => $this->unidad->id_unidad,
            'modelo' => '5430',
            'requiere_control_individual' => true,
            'stock_minimo' => 1,
        ]);
        $this->proveedor = Proveedor::create([
            'nombre_empresa' => 'Proveedor Rentas Edit SA',
            'activo' => true,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function crearEquipo(array $overrides = []): Inventario
    {
        return Inventario::create(array_merge([
            'id_producto' => $this->material->id_producto,
            'id_usuario' => $this->admin->id,
            'num_serie' => 'SER-ED-' . strtoupper(uniqid()),
            'estado' => EstadoInventario::Disponible->value,
            'tipo_propiedad' => 'Propio',
            'departamento_id' => $this->deptoA->id_departamento,
            'area_id' => $this->areaA->id_area,
            'fecha_registro' => now()->toDateString(),
        ], $overrides));
    }

    private function encontrarComponente(array $schema, string $name, ?Inventario $record = null, ?object $livewire = null): mixed
    {
        $container = ComponentContainer::make($livewire ?? new AdminDashboard())
            ->components($schema);

        if ($record !== null) {
            $container->model($record);
        }

        return collect($container->getFlatComponents(withHidden: true))
            ->first(fn ($c) => method_exists($c, 'getName') && $c->getName() === $name);
    }

    // =========================================================================
    // GRUPO 1: EDITAR INVENTARIO (E-01, E-02, E-09, E-10, E-16)
    // =========================================================================

    public function test_e01_editar_equipo_persiste_id_receptor_en_fk_y_permite_limpiarlo(): void
    {
        $this->actingAs($this->admin);
        $equipo = $this->crearEquipo();
        $receptor = Receptor::create([
            'nombre' => 'Carlos',
            'apellido_paterno' => 'Mendoza',
            'tipo' => 'Docente',
            'id_area' => $this->areaA->id_area,
        ]);

        EditarEquipoAction::guardarCambiosEquipo($equipo, [
            'id_receptor' => $receptor->id_receptor,
        ]);

        $equipo->refresh();
        $this->assertSame($receptor->id_receptor, (int) $equipo->id_receptor);
        $this->assertSame($receptor->id_receptor, (int) ($equipo->especificaciones['id_receptor'] ?? 0));

        // Verificar que se registró en activity_log
        $log = Activity::where('subject_type', Inventario::class)
            ->where('subject_id', $equipo->id_inventario)
            ->latest('id')
            ->first();
        $this->assertNotNull($log);
        $this->assertSame($receptor->id_receptor, (int) ($log->properties['attributes']['id_receptor'] ?? 0));

        // Limpiar receptor
        EditarEquipoAction::guardarCambiosEquipo($equipo, [
            'id_receptor' => null,
        ]);
        $equipo->refresh();
        $this->assertNull($equipo->id_receptor);
        $this->assertArrayNotHasKey('id_receptor', $equipo->especificaciones ?? []);
    }

    public function test_e01_editar_equipo_conserva_receptor_tras_guardar_otros_campos(): void
    {
        $this->actingAs($this->admin);
        $receptor = Receptor::create([
            'nombre' => 'Ana',
            'apellido_paterno' => 'Torres',
            'tipo' => 'Docente',
            'id_area' => $this->areaA->id_area,
        ]);
        $equipo = $this->crearEquipo(['id_receptor' => $receptor->id_receptor]);

        EditarEquipoAction::guardarCambiosEquipo($equipo, [
            'observaciones_adicionales' => 'Revisión anual sin cambiar receptor',
        ]);

        $equipo->refresh();
        $this->assertSame($receptor->id_receptor, (int) $equipo->id_receptor);
        $this->assertSame('Revisión anual sin cambiar receptor', $equipo->observaciones_generales);
    }

    public function test_e02_admin_puede_editar_equipo_ya_en_mantenimiento_sin_cambiar_estado(): void
    {
        $this->actingAs($this->admin);
        $equipo = $this->crearEquipo(['estado' => EstadoInventario::EnMantenimiento->value]);

        EditarEquipoAction::guardarCambiosEquipo($equipo, [
            'estado' => EstadoInventario::EnMantenimiento->value,
            'observaciones_adicionales' => 'En espera de refacción',
        ]);

        $equipo->refresh();
        $this->assertSame(EstadoInventario::EnMantenimiento->value, $equipo->estado);
        $this->assertSame('En espera de refacción', $equipo->observaciones_generales);
    }

    public function test_e02_admin_no_puede_hacer_bypass_a_baja_ni_mantenimiento_desde_editar(): void
    {
        $this->actingAs($this->admin);
        $equipo = $this->crearEquipo(['estado' => EstadoInventario::Disponible->value]);

        foreach (['Dado de baja', 'Solicitud de baja', 'En Mantenimiento'] as $estadoProhibido) {
            try {
                EditarEquipoAction::guardarCambiosEquipo($equipo, ['estado' => $estadoProhibido]);
                $this->fail("Se permitió bypass al estado prohibido {$estadoProhibido}.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('estado', $e->errors());
            }
        }

        $equipo->refresh();
        $this->assertSame(EstadoInventario::Disponible->value, $equipo->estado);
    }

    public function test_e02_servicio_social_no_puede_cambiar_estado_en_servidor(): void
    {
        $this->actingAs($this->ss);
        $equipo = $this->crearEquipo(['estado' => EstadoInventario::Disponible->value]);

        // En UI está deshabilitado para SS
        $estadoSelect = $this->encontrarComponente(EditFormTabs::make(), 'estado', $equipo, new ServicioSocialDashboard());
        $this->assertInstanceOf(Select::class, $estadoSelect);
        $this->assertTrue($estadoSelect->isDisabled());

        // En servidor rechaza cambio de estado
        $this->expectException(ValidationException::class);
        EditarEquipoAction::guardarCambiosEquipo($equipo, [
            'estado' => EstadoInventario::Asignado->value,
        ]);
    }

    public function test_e09_asignar_area_en_equipo_sin_area_y_bloquear_cambio_directo_con_area(): void
    {
        $this->actingAs($this->admin);
        $equipoSinArea = $this->crearEquipo([
            'departamento_id' => null,
            'area_id' => null,
            'salon_id' => null,
            'fecha_cambio_area' => null,
        ]);

        // Equipo sin área sí permite asignación inicial y sincroniza departamento
        EditarEquipoAction::guardarCambiosEquipo($equipoSinArea, [
            'area_id' => $this->areaB->id_area,
        ]);

        $equipoSinArea->refresh();
        $this->assertSame($this->areaB->id_area, (int) $equipoSinArea->area_id);
        $this->assertSame($this->deptoB->id_departamento, (int) $equipoSinArea->departamento_id);
        $this->assertNotNull($equipoSinArea->fecha_cambio_area);

        // Una vez que ya tiene área asignada, cambiarla directamente en edición queda bloqueado (debe usar Cambio de área)
        try {
            EditarEquipoAction::guardarCambiosEquipo($equipoSinArea, [
                'area_id' => $this->areaA->id_area,
            ]);
            $this->fail('Debió bloquear el cambio directo de área en un equipo ya asignado.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('area_id', $e->errors());
        }

        $equipoSinArea->refresh();
        $this->assertSame($this->areaB->id_area, (int) $equipoSinArea->area_id);
    }

    public function test_e10_cambiar_rentado_a_propio_limpia_datos_de_renta_y_proveedor(): void
    {
        $this->actingAs($this->admin);
        $equipo = $this->crearEquipo([
            'tipo_propiedad' => 'Rentado',
            'id_proveedor' => $this->proveedor->id_proveedor,
            'fecha_inicio_renta' => '2026-01-01',
            'fecha_fin_renta' => '2028-01-01',
            'observaciones_renta' => 'Contrato anual',
        ]);

        EditarEquipoAction::guardarCambiosEquipo($equipo, [
            'tipo_propiedad' => 'Propio',
        ]);

        $equipo->refresh();
        $this->assertSame('Propio', $equipo->tipo_propiedad);
        $this->assertNull($equipo->id_proveedor);
        $this->assertNull($equipo->fecha_inicio_renta);
        $this->assertNull($equipo->fecha_fin_renta);
        $this->assertNull($equipo->observaciones_renta);
    }

    public function test_e10_selector_proveedor_solo_muestra_activos_y_conserva_actual_si_inactivo(): void
    {
        $this->actingAs($this->admin);
        $inactivo = Proveedor::create(['nombre_empresa' => 'Proveedor Inactivo Edit', 'activo' => false]);
        $equipoActivo = $this->crearEquipo(['tipo_propiedad' => 'Rentado', 'id_proveedor' => $this->proveedor->id_proveedor]);
        $equipoConInactivo = $this->crearEquipo(['tipo_propiedad' => 'Rentado', 'id_proveedor' => $inactivo->id_proveedor]);

        /** @var Select $selectActivo */
        $selectActivo = $this->encontrarComponente(EditFormTabs::make(), 'id_proveedor', $equipoActivo);
        $this->assertArrayHasKey($this->proveedor->id_proveedor, $selectActivo->getOptions());
        $this->assertArrayNotHasKey($inactivo->id_proveedor, $selectActivo->getOptions());

        // Si el equipo ya tenía el inactivo, lo conserva para no romper la edición
        /** @var Select $selectConInactivo */
        $selectConInactivo = $this->encontrarComponente(EditFormTabs::make(), 'id_proveedor', $equipoConInactivo);
        $this->assertArrayHasKey($inactivo->id_proveedor, $selectConInactivo->getOptions());
    }

    public function test_e16_edit_form_configura_validacion_ip_y_mac_unicos(): void
    {
        $this->actingAs($this->admin);
        $equipo = $this->crearEquipo();

        /** @var TextInput $ipField */
        $ipField = $this->encontrarComponente(EditFormTabs::make(), 'ip_address', $equipo);
        /** @var TextInput $macField */
        $macField = $this->encontrarComponente(EditFormTabs::make(), 'mac_address', $equipo);

        $this->assertInstanceOf(TextInput::class, $ipField);
        $this->assertInstanceOf(TextInput::class, $macField);

        $ipRules = collect($ipField->getValidationRules())->map(fn ($r) => is_string($r) ? $r : get_class($r))->all();
        $macRules = collect($macField->getValidationRules())->map(fn ($r) => is_string($r) ? $r : get_class($r))->all();

        $this->assertContains('ip', $ipRules);
        $this->assertTrue(collect($ipRules)->contains(fn ($r) => str_contains($r, 'Unique')));
        $this->assertTrue(collect($macRules)->contains(fn ($r) => str_starts_with($r, 'regex:')));
        $this->assertTrue(collect($macRules)->contains(fn ($r) => str_contains($r, 'Unique')));
    }

    public function test_e09_edit_form_tabs_hace_departamento_y_area_mutuamente_consistentes(): void
    {
        $this->actingAs($this->admin);
        $equipoConArea = $this->crearEquipo([
            'departamento_id' => $this->deptoA->id_departamento,
            'area_id' => $this->areaA->id_area,
        ]);

        $container = ComponentContainer::make(new AdminDashboard())
            ->components(EditFormTabs::make())
            ->model($equipoConArea)
            ->statePath('data')
            ->fill([
                'departamento_id' => $this->deptoA->id_departamento,
                'area_id' => null,
            ]);

        $areaField = collect($container->getFlatComponents(withHidden: true))
            ->first(fn ($c) => $c instanceof Select && $c->getName() === 'area_id');
        $deptoField = collect($container->getFlatComponents(withHidden: true))
            ->first(fn ($c) => $c instanceof Select && $c->getName() === 'departamento_id');

        $this->assertTrue($areaField->isRequired());
        $this->assertFalse($deptoField->isRequired());
    }

    public function test_e10_edit_form_tabs_exige_proveedor_cuando_es_rentado(): void
    {
        $this->actingAs($this->admin);
        $equipo = $this->crearEquipo(['tipo_propiedad' => 'Rentado']);

        $containerRentado = ComponentContainer::make(new AdminDashboard())
            ->components(EditFormTabs::make())
            ->model($equipo)
            ->statePath('data')
            ->fill(['tipo_propiedad' => 'Rentado']);
        $provRentado = collect($containerRentado->getFlatComponents(withHidden: true))
            ->first(fn ($c) => $c instanceof Select && $c->getName() === 'id_proveedor');
        $this->assertTrue($provRentado->isRequired());

        $containerPropio = ComponentContainer::make(new AdminDashboard())
            ->components(EditFormTabs::make())
            ->model($equipo)
            ->statePath('data')
            ->fill(['tipo_propiedad' => 'Propio']);
        $provPropio = collect($containerPropio->getFlatComponents(withHidden: true))
            ->first(fn ($c) => $c instanceof Select && $c->getName() === 'id_proveedor');
        $this->assertFalse($provPropio->isRequired());
    }

    // =========================================================================
    // GRUPO 2: ÁREA + DEPARTAMENTO + PROVEEDOR (E-03, E-12)
    // =========================================================================

    public function test_e03_cambiar_departamento_de_area_sincroniza_equipos_y_registra_historial(): void
    {
        $this->actingAs($this->admin);
        $equipo1 = $this->crearEquipo(['departamento_id' => $this->deptoA->id_departamento, 'area_id' => $this->areaA->id_area]);
        $equipo2 = $this->crearEquipo(['departamento_id' => $this->deptoA->id_departamento, 'area_id' => $this->areaA->id_area]);
        $equipoOtraArea = $this->crearEquipo(['departamento_id' => $this->deptoB->id_departamento, 'area_id' => $this->areaB->id_area]);

        $this->areaA->update(['id_departamento' => $this->deptoB->id_departamento]);

        $this->assertSame($this->deptoB->id_departamento, (int) $equipo1->fresh()->departamento_id);
        $this->assertSame($this->deptoB->id_departamento, (int) $equipo2->fresh()->departamento_id);
        $this->assertSame($this->deptoB->id_departamento, (int) $equipoOtraArea->fresh()->departamento_id);

        $historial1 = HistorialEstado::where('id_inventario', $equipo1->id_inventario)
            ->where('motivo_cambio', 'like', '%Cambio de departamento del área%')
            ->first();
        $historial2 = HistorialEstado::where('id_inventario', $equipo2->id_inventario)
            ->where('motivo_cambio', 'like', '%Cambio de departamento del área%')
            ->first();

        $this->assertNotNull($historial1);
        $this->assertNotNull($historial2);
        $this->assertStringContainsString($this->deptoB->nombre, $historial1->motivo_cambio);
    }

    public function test_e03_edit_area_muestra_advertencia_si_tiene_equipos_asignados(): void
    {
        $this->actingAs($this->admin);
        $this->crearEquipo(['area_id' => $this->areaA->id_area]);

        Livewire::test(EditArea::class, ['record' => $this->areaA->getKey()])
            ->assertSee('Este cambio actualizará el departamento de 1 equipo(s) asignado(s).');
    }

    public function test_e12_no_se_puede_desactivar_proveedor_con_equipos_en_renta_activa(): void
    {
        $this->actingAs($this->admin);
        $this->crearEquipo([
            'tipo_propiedad' => 'Rentado',
            'id_proveedor' => $this->proveedor->id_proveedor,
            'estado' => EstadoInventario::Asignado->value,
        ]);

        Livewire::test(EditProveedor::class, ['record' => $this->proveedor->getKey()])
            ->fillForm(['activo' => false])
            ->call('save')
            ->assertHasFormErrors(['activo']);

        $this->assertTrue((bool) $this->proveedor->fresh()->activo);
    }

    public function test_e12_se_puede_desactivar_proveedor_si_rentas_fueron_devueltas(): void
    {
        $this->actingAs($this->admin);
        $this->crearEquipo([
            'tipo_propiedad' => 'Rentado',
            'id_proveedor' => $this->proveedor->id_proveedor,
            'estado' => EstadoInventario::DevueltoAProveedor->value,
        ]);

        Livewire::test(EditProveedor::class, ['record' => $this->proveedor->getKey()])
            ->fillForm(['activo' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse((bool) $this->proveedor->fresh()->activo);
    }

    // =========================================================================
    // GRUPO 3: USUARIOS Y EDIT PROFILE (E-04, E-05, E-06, E-13, E-18)
    // =========================================================================

    public function test_e04_es_super_admin_reconoce_email_configurado_y_rol_super_admin(): void
    {
        $this->assertTrue($this->admin->esSuperAdmin());
        $this->assertFalse($this->otroAdmin->esSuperAdmin());
        $this->assertFalse($this->ss->esSuperAdmin());

        Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $superPorRol = User::create([
            'name' => 'Super Por Rol',
            'email' => 'super.rol@tecnm.edu.mx',
            'password' => Hash::make('SuperClave2026'),
            'tipo_usuario' => RoleEnum::ADMIN->value,
            'activo' => true,
        ]);
        $superPorRol->assignRole('Super Admin');

        $this->assertTrue($superPorRol->esSuperAdmin());
    }

    public function test_e04_otro_admin_no_puede_modificar_campos_protegidos_del_superadmin(): void
    {
        $this->actingAs($this->otroAdmin);

        $casos = [
            ['email' => 'hacked@tecnm.edu.mx'],
            ['password' => 'NuevaClave99'],
            ['activo' => false],
            ['roles' => [Role::where('name', RoleEnum::SERVICIO_SOCIAL->value)->firstOrFail()->id]],
        ];

        foreach ($casos as $payload) {
            try {
                UserResource::validarEdicionUsuario($this->admin, $payload);
                $this->fail('Se permitió modificar campo protegido del superadmin: ' . json_encode($payload));
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
    }

    public function test_e05_admin_no_puede_auto_desactivarse_en_servidor_ni_en_formulario(): void
    {
        $this->actingAs($this->otroAdmin);

        // En servidor rechaza auto-desactivación
        try {
            UserResource::validarEdicionUsuario($this->otroAdmin, ['activo' => false]);
            $this->fail('Se permitió auto-desactivación en servidor.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('activo', $e->errors());
        }

        // En EditUser no modifica activo aunque se intente enviar false
        Livewire::test(EditUser::class, ['record' => $this->otroAdmin->getKey()])
            ->fillForm(['name' => 'Segundo Admin Editado', 'activo' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->otroAdmin->refresh();
        $this->assertSame('Segundo Admin Editado', $this->otroAdmin->name);
        $this->assertTrue((bool) $this->otroAdmin->activo);
    }

    public function test_e13_admin_no_puede_auto_degradar_su_propio_rol(): void
    {
        $this->actingAs($this->otroAdmin);
        $ssRoleId = Role::where('name', RoleEnum::SERVICIO_SOCIAL->value)->firstOrFail()->id;

        try {
            UserResource::validarEdicionUsuario($this->otroAdmin, ['roles' => [$ssRoleId]]);
            $this->fail('Se permitió auto-degradación de rol.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('roles', $e->errors());
        }
    }

    public function test_e04_edit_user_preserva_campos_protegidos_del_superadmin_si_otro_admin_guarda(): void
    {
        $this->actingAs($this->otroAdmin);
        $emailOriginal = $this->admin->email;
        $passwordOriginal = $this->admin->password;

        Livewire::test(EditUser::class, ['record' => $this->admin->getKey()])
            ->fillForm([
                'name' => 'Admin Principal Nombre Actualizado',
                'email' => 'intruso@tecnm.edu.mx',
                'activo' => false,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->admin->refresh();
        $this->assertSame('Admin Principal Nombre Actualizado', $this->admin->name);
        $this->assertSame($emailOriginal, $this->admin->email);
        $this->assertSame($passwordOriginal, $this->admin->password);
        $this->assertTrue((bool) $this->admin->activo);
        $this->assertTrue($this->admin->hasRole(RoleEnum::ADMIN->value));
    }

    public function test_e13_edit_user_mantiene_rol_admin_en_propia_cuenta(): void
    {
        $this->actingAs($this->otroAdmin);
        $ssRoleId = Role::where('name', RoleEnum::SERVICIO_SOCIAL->value)->firstOrFail()->id;

        Livewire::test(EditUser::class, ['record' => $this->otroAdmin->getKey()])
            ->fillForm([
                'name' => 'Segundo Admin Mantiene Rol',
                'roles' => [$ssRoleId],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->otroAdmin->refresh();
        $this->assertSame('Segundo Admin Mantiene Rol', $this->otroAdmin->name);
        $this->assertTrue($this->otroAdmin->hasRole(RoleEnum::ADMIN->value));
    }

    public function test_e06_edit_profile_requiere_current_password_para_password_y_email(): void
    {
        $this->actingAs($this->otroAdmin);

        // Cambiar contraseña sin current_password falla
        Livewire::test(EditProfile::class)
            ->fillForm([
                'name' => $this->otroAdmin->name,
                'email' => $this->otroAdmin->email,
                'password' => 'OtraClave2026!',
                'passwordConfirmation' => 'OtraClave2026!',
            ])
            ->call('save')
            ->assertHasFormErrors(['current_password']);

        // Cambiar email con current_password incorrecta falla
        Livewire::test(EditProfile::class)
            ->fillForm([
                'name' => $this->otroAdmin->name,
                'email' => 'admin2.nuevo@tecnm.edu.mx',
                'current_password' => 'ClaveIncorrecta99',
            ])
            ->call('save')
            ->assertHasFormErrors(['current_password']);

        // Cambiar solo nombre NO requiere current_password
        Livewire::test(EditProfile::class)
            ->fillForm([
                'name' => 'Segundo Admin Solo Nombre',
                'email' => $this->otroAdmin->email,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Segundo Admin Solo Nombre', $this->otroAdmin->fresh()->name);

        // Cambiar email con current_password correcta sí funciona
        Livewire::test(EditProfile::class)
            ->fillForm([
                'name' => 'Segundo Admin Solo Nombre',
                'email' => 'admin2.valido@tecnm.edu.mx',
                'current_password' => 'AdminClave2026',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('admin2.valido@tecnm.edu.mx', $this->otroAdmin->fresh()->email);
    }

    public function test_e18_user_valida_formato_rfc_y_num_control_y_normaliza_mayusculas(): void
    {
        $this->actingAs($this->admin);

        // RFC inválido falla
        Livewire::test(EditUser::class, ['record' => $this->ss->getKey()])
            ->fillForm(['RFC' => 'INVALIDO'])
            ->call('save')
            ->assertHasFormErrors(['RFC']);

        // RFC y num_control válidos se normalizan a mayúsculas
        Livewire::test(EditUser::class, ['record' => $this->ss->getKey()])
            ->fillForm([
                'RFC' => 'pelj900101xxx',
                'num_control' => 'e21020123',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->ss->refresh();
        $this->assertSame('PELJ900101XXX', $this->ss->RFC);
        $this->assertSame('E21020123', $this->ss->num_control);
    }

    // =========================================================================
    // GRUPO 4: SUB-FORMULARIOS "+ AGREGAR" Y PAPELERA (E-07, E-08, E-11, E-15, E-17)
    // =========================================================================

    public function test_e07_y_e17_edit_form_marca_bloquea_ss_y_retorna_nombre_para_admin(): void
    {
        $equipo = $this->crearEquipo();

        // SS recibe 403 al invocar createOptionUsing
        $this->actingAs($this->ss);
        /** @var Select $marcaSelectSs */
        $marcaSelectSs = $this->encontrarComponente(EditFormTabs::make(), 'marca', $equipo, new ServicioSocialDashboard());
        $callbackSs = $marcaSelectSs->getCreateOptionUsing();
        $this->assertNotNull($callbackSs);

        try {
            $callbackSs(['nombre' => 'Marca Ilegal SS']);
            $this->fail('SS pudo crear marca desde EditFormTabs.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Admin sí crea la marca y recibe el NOMBRE (E-17, no el ID)
        $this->actingAs($this->admin);
        /** @var Select $marcaSelectAdmin */
        $marcaSelectAdmin = $this->encontrarComponente(EditFormTabs::make(), 'marca', $equipo);
        $callbackAdmin = $marcaSelectAdmin->getCreateOptionUsing();
        $retornado = $callbackAdmin(['nombre' => 'Lenovo ThinkEdit']);

        $this->assertSame('Lenovo ThinkEdit', $retornado);
        $this->assertDatabaseHas('marca_material', ['nombre' => 'Lenovo ThinkEdit']);
    }

    public function test_e08_receptor_schema_departamentos_dinamicos_y_area_create_protegido(): void
    {
        // Crear nuevo departamento después de setUp y verificar que aparece en options()
        $nuevoDepto = Departamento::create(['nombre' => 'Depto Recien Creado Dinamico']);

        $this->actingAs($this->admin);
        /** @var Select $deptoSelect */
        $deptoSelect = $this->encontrarComponente(ReceptorSchema::getFormSchema(), 'departamento_id_virtual');
        $this->assertInstanceOf(Select::class, $deptoSelect);
        $this->assertArrayHasKey($nuevoDepto->id_departamento, $deptoSelect->getOptions());

        // También en el sub-formulario + Agregar Área (id_departamento) debe cargar dinámicamente
        /** @var Select $areaSelectInit */
        $areaSelectInit = $this->encontrarComponente(ReceptorSchema::getFormSchema(), 'id_area');
        $deptoSubform = collect($areaSelectInit->getAction('createOption')->getForm(Form::make(new AdminDashboard()))->getFlatComponents(withHidden: true))
            ->first(fn ($c) => $c instanceof Select && $c->getName() === 'id_departamento');
        $this->assertInstanceOf(Select::class, $deptoSubform);
        $this->assertArrayHasKey($nuevoDepto->id_departamento, $deptoSubform->getOptions());

        // SS recibe 403 en id_area createOptionUsing
        $this->actingAs($this->ss);
        /** @var Select $areaSelectSs */
        $areaSelectSs = $this->encontrarComponente(ReceptorSchema::getFormSchema(), 'id_area');
        $cbSs = $areaSelectSs->getCreateOptionUsing();
        $this->assertNotNull($cbSs);

        try {
            $cbSs(['nombre' => 'Area Ilegal SS', 'id_departamento' => $this->deptoA->id_departamento]);
            $this->fail('SS pudo crear área desde ReceptorSchema.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Si el área está en Papelera, Admin recibe ValidationException (no auto-restaura)
        $this->actingAs($this->admin);
        $areaEliminada = Area::create(['nombre' => 'Area En Papelera Receptor', 'id_departamento' => $this->deptoA->id_departamento]);
        $areaEliminada->delete();

        /** @var Select $areaSelectAdmin */
        $areaSelectAdmin = $this->encontrarComponente(ReceptorSchema::getFormSchema(), 'id_area');
        $cbAdmin = $areaSelectAdmin->getCreateOptionUsing();

        try {
            $cbAdmin(['nombre' => 'Area En Papelera Receptor', 'id_departamento' => $this->deptoA->id_departamento]);
            $this->fail('Se auto-restauró un área desde Papelera en ReceptorSchema.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('nombre', $e->errors());
        }

        $this->assertTrue($areaEliminada->fresh()->trashed());
    }

    public function test_e08_catalogo_base_select_relacion_protege_policy_y_papelera(): void
    {
        $select = CatalogoBaseFormSchema::selectRelacionConCreacion(
            'id_departamento',
            'Departamento',
            'departamento',
            'heroicon-m-building-office-2',
            'Agregar departamento',
            'Nombre',
            'Ej. Sistemas',
            'Tip',
            'Creado',
        );

        // SS recibe 403
        $this->actingAs($this->ss);
        $cb = $select->getCreateOptionUsing();
        $this->assertNotNull($cb);
        try {
            $cb(['nombre' => 'Depto No Autorizado']);
            $this->fail('SS pudo crear departamento vía CatalogoBaseFormSchema.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Admin no auto-restaura registro en Papelera
        $this->actingAs($this->admin);
        $deptoEliminado = Departamento::create(['nombre' => 'Depto Papelera Base']);
        $deptoEliminado->delete();

        try {
            $cb(['nombre' => 'Depto Papelera Base']);
            $this->fail('Se auto-restauró departamento en Papelera.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('nombre', $e->errors());
        }
        $this->assertTrue($deptoEliminado->fresh()->trashed());
    }

    public function test_e11_no_se_auto_restaura_marca_ni_material_en_papelera_en_edicion_ni_creacion(): void
    {
        $this->actingAs($this->admin);
        $equipo = $this->crearEquipo();

        $marcaBorrada = MarcaMaterial::create(['nombre' => 'Marca Papelera E11']);
        $marcaBorrada->delete();

        // 1. EditFormTabs createOptionUsing rechaza marca en papelera
        /** @var Select $marcaSelect */
        $marcaSelect = $this->encontrarComponente(EditFormTabs::make(), 'marca', $equipo);
        try {
            ($marcaSelect->getCreateOptionUsing())(['nombre' => 'Marca Papelera E11']);
            $this->fail('EditFormTabs auto-restauró marca en Papelera.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('nombre', $e->errors());
        }
        $this->assertTrue($marcaBorrada->fresh()->trashed());

        // 2. CreateFormSchema (InventarioFormFields) marca createOptionUsing rechaza marca en papelera
        /** @var Select $marcaCreateSelect */
        $marcaCreateSelect = $this->encontrarComponente(CreateFormSchema::make(), 'especificaciones.cpu_marca');
        $this->assertInstanceOf(Select::class, $marcaCreateSelect);
        try {
            ($marcaCreateSelect->getCreateOptionUsing())(['nombre' => 'Marca Papelera E11']);
            $this->fail('InventarioFormFields auto-restauró marca en Papelera.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('nombre', $e->errors());
        }
        $this->assertTrue($marcaBorrada->fresh()->trashed());

        // 3. EditarEquipoAction rechaza usar marca en papelera
        try {
            EditarEquipoAction::guardarCambiosEquipo($equipo, [
                'nombre_equipo' => 'Equipo Nuevo Nombre',
                'marca' => 'Marca Papelera E11',
                'modelo' => 'M-1',
            ]);
            $this->fail('EditarEquipoAction auto-restauró marca en Papelera.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('marca', $e->errors());
        }
        $this->assertTrue($marcaBorrada->fresh()->trashed());
    }

    public function test_e15_solicitud_receptor_subform_tiene_apellido_materno_y_valida_duplicados(): void
    {
        $this->actingAs($this->admin);

        Receptor::create([
            'nombre' => 'Laura',
            'apellido_paterno' => 'Gómez',
            'apellido_materno' => 'Ruiz',
            'tipo' => 'Docente',
            'num_control' => 'DOC-9988',
            'id_area' => $this->areaA->id_area,
        ]);

        /** @var Select $receptorSelect */
        $formSolicitud = SolicitudFormSchema::getSchema(new Form(new AdminDashboard()));
        $receptorSelect = $this->encontrarComponente($formSolicitud->getComponents(), 'id_receptor');
        $this->assertInstanceOf(Select::class, $receptorSelect);

        $subformFields = collect($receptorSelect->getAction('createOption')->getForm(Form::make(new AdminDashboard()))->getFlatComponents(withHidden: true))
            ->map(fn ($c) => method_exists($c, 'getName') ? $c->getName() : null)
            ->filter()
            ->all();
        $this->assertContains('apellido_materno', $subformFields);

        // Intentar crear duplicado por num_control falla
        $cb = $receptorSelect->getCreateOptionUsing();
        $this->assertNotNull($cb);
        try {
            $cb([
                'nombre' => 'Laura',
                'apellido_paterno' => 'Gómez',
                'apellido_materno' => 'Ruiz',
                'tipo' => 'Docente',
                'num_control' => 'DOC-9988',
                'id_area' => $this->areaA->id_area,
            ]);
            $this->fail('Se permitió crear receptor duplicado desde SolicitudFormSchema.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }
    }

    // =========================================================================
    // GRUPO 5: AUDITORÍA LOGSACTIVITY (E-14)
    // =========================================================================

    public function test_e14_todos_los_catalogos_y_user_registran_activity_log_sin_exponer_password(): void
    {
        $this->actingAs($this->admin);

        $this->deptoA->update(['nombre' => 'Depto Sistemas Actualizado']);
        $this->areaA->update(['nombre' => 'Lab Redes Actualizado']);
        $this->marca->update(['nombre' => 'Dell Actualizada']);
        $this->tipo->update(['nombre' => 'Computo Actualizado']);
        $this->unidad->update(['nombre' => 'Pieza Actualizada', 'abreviatura' => 'pz']);

        $receptor = Receptor::create([
            'nombre' => 'Sofía',
            'apellido_paterno' => 'Vega',
            'tipo' => 'Docente',
            'id_area' => $this->areaA->id_area,
        ]);
        $receptor->update(['cargo' => 'Jefa de Laboratorio']);

        $this->otroAdmin->update([
            'name' => 'Segundo Admin Auditado',
            'password' => Hash::make('ClaveSecretaAudit2026'),
        ]);

        foreach ([
            Departamento::class => $this->deptoA->getKey(),
            Area::class => $this->areaA->getKey(),
            MarcaMaterial::class => $this->marca->getKey(),
            TipoMaterial::class => $this->tipo->getKey(),
            UnidadMedida::class => $this->unidad->getKey(),
            Receptor::class => $receptor->getKey(),
        ] as $modelClass => $id) {
            $activity = Activity::where('subject_type', $modelClass)
                ->where('subject_id', $id)
                ->where('event', 'updated')
                ->latest('id')
                ->first();
            $this->assertNotNull($activity, "Falta activity_log para {$modelClass}");
            $this->assertSame('actualizado', $activity->description);
        }

        // User registra cambios pero NUNCA password ni remember_token
        $userActivity = Activity::where('subject_type', User::class)
            ->where('subject_id', $this->otroAdmin->getKey())
            ->where('event', 'updated')
            ->latest('id')
            ->first();
        $this->assertNotNull($userActivity);
        $this->assertSame('Segundo Admin Auditado', $userActivity->properties['attributes']['name'] ?? null);
        $this->assertArrayNotHasKey('password', $userActivity->properties['attributes'] ?? []);
        $this->assertArrayNotHasKey('password', $userActivity->properties['old'] ?? []);
        $this->assertArrayNotHasKey('remember_token', $userActivity->properties['attributes'] ?? []);
    }

    // =========================================================================
    // GRUPO 6: CONSISTENCIA E-18 (ABREVIATURA + REDIRECTS A INDEX)
    // =========================================================================

    public function test_e18_unidad_medida_edita_abreviatura_y_redirige_a_index(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(EditUnidadMedida::class, ['record' => $this->unidad->getKey()])
            ->fillForm([
                'nombre' => 'Kilogramo Edit',
                'abreviatura' => 'kg',
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(UnidadMedidaResource::getUrl('index'));

        $this->unidad->refresh();
        $this->assertSame('Kilogramo Edit', $this->unidad->nombre);
        $this->assertSame('kg', $this->unidad->abreviatura);
    }

    public function test_e18_paginas_edit_redirigen_al_index_de_su_recurso(): void
    {
        $this->actingAs($this->admin);

        $receptor = Receptor::create([
            'nombre' => 'Pedro',
            'apellido_paterno' => 'Ramírez',
            'apellido_materno' => 'López',
            'tipo' => 'Docente',
            'id_area' => $this->areaA->id_area,
        ]);

        $casos = [
            [EditArea::class, $this->areaA, ['nombre' => 'Lab Redes Redir'], AreaResource::getUrl('index')],
            [EditDepartamento::class, $this->deptoA, ['nombre' => 'Depto Sistemas Redir'], DepartamentoResource::getUrl('index')],
            [EditMarcaMaterial::class, $this->marca, ['nombre' => 'Dell Redir'], MarcaMaterialResource::getUrl('index')],
            [EditMaterial::class, $this->material, ['nombre' => 'Laptop Redir'], MaterialResource::getUrl('index')],
            [EditProveedor::class, $this->proveedor, ['nombre_empresa' => 'Proveedor Redir SA'], ProveedorResource::getUrl('index')],
            [EditReceptor::class, $receptor, ['cargo' => 'Coordinador'], ReceptorResource::getUrl('index')],
            [EditTipoMaterial::class, $this->tipo, ['nombre' => 'Computo Redir'], TipoMaterialResource::getUrl('index')],
            [EditUser::class, $this->ss, ['carrera' => 'Sistemas'], UserResource::getUrl('index')],
        ];

        foreach ($casos as [$pageClass, $record, $data, $expectedUrl]) {
            Livewire::test($pageClass, ['record' => $record->getKey()])
                ->fillForm($data)
                ->call('save')
                ->assertHasNoFormErrors()
                ->assertRedirect($expectedUrl);
        }
    }
}
