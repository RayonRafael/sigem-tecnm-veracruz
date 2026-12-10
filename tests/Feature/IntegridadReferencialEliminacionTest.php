<?php

namespace Tests\Feature;

use App\Enums\EstadoInventario;
use App\Enums\EstadoMantenimiento;
use App\Enums\EstadoSolicitud;
use App\Enums\RoleEnum;
use App\Filament\Pages\ConfiguracionPage;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\DetalleSolicitud;
use App\Models\HistorialEstado;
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
use App\Services\SafeDeleteService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Filament\Pages\Auth\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class IntegridadReferencialEliminacionTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Departamento $depto;

    protected Area $area;

    protected TipoMaterial $tipo;

    protected MarcaMaterial $marca;

    protected UnidadMedida $unidad;

    protected Material $material;

    protected Proveedor $proveedor;

    protected Receptor $receptor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create([
            'name' => 'Admin Integridad',
            'email' => 'admin.integridad@tecnm.edu.mx',
            'password' => Hash::make('secret123'),
            'tipo_usuario' => RoleEnum::ADMIN->value,
            'activo' => true,
        ]);
        $this->admin->assignRole(RoleEnum::ADMIN->value);

        $this->depto = Departamento::create(['nombre' => 'Depto Integridad']);
        $this->area = Area::create(['nombre' => 'Área Integridad', 'id_departamento' => $this->depto->id_departamento]);
        $this->tipo = TipoMaterial::create(['nombre' => 'Tipo Integridad']);
        $this->marca = MarcaMaterial::create(['nombre' => 'Marca Integridad']);
        $this->unidad = UnidadMedida::create(['nombre' => 'Pieza Integridad']);
        $this->material = Material::create([
            'nombre' => 'Laptop Integridad',
            'id_marca' => $this->marca->id_marca,
            'id_tipodematerial' => $this->tipo->id_tipodematerial,
            'id_unidad' => $this->unidad->id_unidad,
            'stock_minimo' => 1,
        ]);
        $this->proveedor = Proveedor::create([
            'nombre_empresa' => 'Renta Tech SA',
            'rfc' => 'RTS260101AAA',
            'activo' => true,
        ]);
        $this->receptor = Receptor::create([
            'nombre' => 'Juan',
            'apellido_paterno' => 'Pérez',
            'id_area' => $this->area->id_area,
        ]);
    }

    protected function crearEquipo(array $attrs = []): Inventario
    {
        return Inventario::create(array_merge([
            'codigo' => 'INT-' . strtoupper(uniqid()),
            'num_serie' => 'SN-' . strtoupper(uniqid()),
            'id_producto' => $this->material->id_producto,
            'id_usuario' => $this->admin->id,
            'departamento_id' => null,
            'area_id' => null,
            'estado' => EstadoInventario::Disponible->value,
            'estado_registro' => 'Aprobado',
            'tipo_propiedad' => 'Propio',
            'fecha_registro' => '2026-06-10',
        ], $attrs));
    }

    // =========================================================================
    // GRUPO 1: EQUIPOS (B1, B2, B3, B5, B6, B7)
    // =========================================================================

    public function test_b1_equipo_asignado_a_area_no_se_puede_eliminar(): void
    {
        $equipo = $this->crearEquipo([
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
            'estado' => EstadoInventario::Asignado->value,
        ]);

        $motivo = SafeDeleteService::verificar($equipo);
        $this->assertNotNull($motivo);
        $this->assertStringContainsString('Área Integridad', $motivo);
        $this->assertStringContainsString('Dar de baja', $motivo);

        $this->expectException(ValidationException::class);
        $equipo->delete();
    }

    public function test_b2_equipo_con_mantenimiento_activo_no_se_puede_eliminar(): void
    {
        $equipo = $this->crearEquipo();
        Mantenimiento::create([
            'id_inventario' => $equipo->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_servicio' => 'Personal Técnico',
            'tipo_mantenimiento' => 'Correctivo',
            'nombre_tecnico' => 'Técnico 1',
            'descripcion_falla' => 'No enciende',
            'fecha_solicitud' => '2026-06-10',
            'estado' => EstadoMantenimiento::EnProceso->value,
        ]);

        $motivo = SafeDeleteService::verificar($equipo);
        $this->assertNotNull($motivo);
        $this->assertStringContainsString('1 mantenimiento(s) activo(s)', $motivo);

        $this->expectException(ValidationException::class);
        $equipo->delete();
    }

    public function test_b3_equipo_con_solicitud_pendiente_no_se_puede_eliminar(): void
    {
        $equipo = $this->crearEquipo();
        $sol = Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Permanente',
            'estado' => EstadoSolicitud::Pendiente->value,
            'fecha_solicitud' => '2026-06-10',
        ]);
        DetalleSolicitud::create([
            'id_solicitud' => $sol->id_solicitud,
            'id_producto' => $this->material->id_producto,
            'id_inventario' => $equipo->id_inventario,
            'cantidad' => 1,
        ]);

        $motivo = SafeDeleteService::verificar($equipo);
        $this->assertNotNull($motivo);
        $this->assertStringContainsString('1 solicitud(es) pendiente(s)', $motivo);

        $this->expectException(ValidationException::class);
        $equipo->delete();
    }

    public function test_b5_equipo_en_renta_activa_no_se_puede_eliminar(): void
    {
        $equipo = $this->crearEquipo([
            'tipo_propiedad' => 'Rentado',
            'id_proveedor' => $this->proveedor->id_proveedor,
            'estado' => EstadoInventario::Disponible->value,
        ]);

        $motivo = SafeDeleteService::verificar($equipo);
        $this->assertNotNull($motivo);
        $this->assertStringContainsString('renta activa', $motivo);

        $this->expectException(ValidationException::class);
        $equipo->delete();
    }

    public function test_b6_equipo_sin_asignar_si_se_puede_eliminar_y_va_a_papelera(): void
    {
        $equipo = $this->crearEquipo(['area_id' => null, 'estado' => EstadoInventario::Disponible->value]);

        $this->assertNull(SafeDeleteService::verificar($equipo));
        $this->assertTrue($equipo->delete());
        $this->assertSoftDeleted('inventario', ['id_inventario' => $equipo->id_inventario]);

        $equipo->restore();
        $this->assertNotSoftDeleted('inventario', ['id_inventario' => $equipo->id_inventario]);
    }

    public function test_b7_equipo_dado_de_baja_no_se_puede_eliminar(): void
    {
        $equipo = $this->crearEquipo([
            'estado' => EstadoInventario::DadoDeBaja->value,
            'motivo_baja' => 'Obsolescencia',
            'fecha_baja' => now(),
        ]);

        $motivo = SafeDeleteService::verificar($equipo);
        $this->assertNotNull($motivo);
        $this->assertStringContainsString('Dado de baja', $motivo);
        $this->assertStringContainsString('reportes oficiales', $motivo);

        $this->expectException(ValidationException::class);
        $equipo->delete();
    }

    // =========================================================================
    // GRUPO 2: ÁREAS Y DEPARTAMENTOS (A1, A2, A3, A4)
    // =========================================================================

    public function test_a1_area_con_equipos_receptores_o_salones_no_se_puede_eliminar(): void
    {
        $areaConDeps = Area::create(['nombre' => 'Lab A1', 'id_departamento' => $this->depto->id_departamento]);
        $this->crearEquipo(['departamento_id' => $this->depto->id_departamento, 'area_id' => $areaConDeps->id_area]);
        Salon::create(['nombre' => 'A101', 'area_id' => $areaConDeps->id_area]);

        $motivo = SafeDeleteService::verificar($areaConDeps);
        $this->assertNotNull($motivo);
        $this->assertStringContainsString('1 equipo(s)', $motivo);
        $this->assertStringContainsString('1 salón(es)', $motivo);

        $this->expectException(ValidationException::class);
        $areaConDeps->delete();
    }

    public function test_a2_area_sin_dependencias_si_se_puede_eliminar(): void
    {
        $areaVacia = Area::create(['nombre' => 'Área Vacía', 'id_departamento' => $this->depto->id_departamento]);

        $this->assertNull(SafeDeleteService::verificar($areaVacia));
        $this->assertTrue($areaVacia->delete());
        $this->assertSoftDeleted('area', ['id_area' => $areaVacia->id_area]);
    }

    public function test_a3_departamento_con_areas_no_se_puede_eliminar(): void
    {
        $motivo = SafeDeleteService::verificar($this->depto);
        $this->assertNotNull($motivo);
        $this->assertStringContainsString('1 área(s)', $motivo);

        $this->expectException(ValidationException::class);
        $this->depto->delete();
    }

    public function test_a4_departamento_vacio_si_se_puede_eliminar(): void
    {
        $deptoVacio = Departamento::create(['nombre' => 'Depto Vacío']);

        $this->assertNull(SafeDeleteService::verificar($deptoVacio));
        $this->assertTrue($deptoVacio->delete());
        $this->assertSoftDeleted('departamento', ['id_departamento' => $deptoVacio->id_departamento]);
    }

    // =========================================================================
    // GRUPO 3: CATÁLOGOS (C1 - C6)
    // =========================================================================

    public function test_c1_material_con_equipos_no_se_puede_eliminar(): void
    {
        $this->crearEquipo();

        $motivo = SafeDeleteService::verificar($this->material);
        $this->assertNotNull($motivo);
        $this->assertStringContainsString('1 equipos inventariados', $motivo);

        $this->expectException(ValidationException::class);
        $this->material->delete();
    }

    public function test_c2_tipo_material_con_materiales_no_se_puede_eliminar(): void
    {
        $motivo = SafeDeleteService::verificar($this->tipo);
        $this->assertNotNull($motivo);
        $this->assertStringContainsString('1 materiales', $motivo);

        $this->expectException(ValidationException::class);
        $this->tipo->delete();
    }

    public function test_c3_marca_material_con_materiales_no_se_puede_eliminar(): void
    {
        $motivo = SafeDeleteService::verificar($this->marca);
        $this->assertNotNull($motivo);
        $this->assertStringContainsString('1 materiales', $motivo);

        $this->expectException(ValidationException::class);
        $this->marca->delete();
    }

    public function test_c4_proveedor_con_rentas_no_se_puede_eliminar(): void
    {
        $this->crearEquipo([
            'tipo_propiedad' => 'Rentado',
            'id_proveedor' => $this->proveedor->id_proveedor,
        ]);

        $motivo = SafeDeleteService::verificar($this->proveedor);
        $this->assertNotNull($motivo);
        $this->assertStringContainsString('1 equipos rentados', $motivo);

        $this->expectException(ValidationException::class);
        $this->proveedor->delete();
    }

    public function test_c5_receptor_con_solicitudes_no_se_puede_eliminar(): void
    {
        Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Permanente',
            'estado' => EstadoSolicitud::Pendiente->value,
            'fecha_solicitud' => '2026-06-10',
        ]);

        $motivo = SafeDeleteService::verificar($this->receptor);
        $this->assertNotNull($motivo);
        $this->assertStringContainsString('1 solicitudes', $motivo);

        $this->expectException(ValidationException::class);
        $this->receptor->delete();
    }

    public function test_c6_unidad_medida_con_materiales_no_se_puede_eliminar(): void
    {
        $motivo = SafeDeleteService::verificar($this->unidad);
        $this->assertNotNull($motivo);
        $this->assertStringContainsString('1 materiales', $motivo);

        $this->expectException(ValidationException::class);
        $this->unidad->delete();
    }

    // =========================================================================
    // GRUPO 4: USUARIOS (D1, D2, D3 + Desactivar usuario)
    // =========================================================================

    public function test_d1_usuario_con_equipos_no_se_puede_eliminar_y_sugiere_desactivar(): void
    {
        $usr = User::factory()->create(['name' => 'Operador Equipos', 'activo' => true]);
        $this->crearEquipo(['id_usuario' => $usr->id]);

        $motivo = SafeDeleteService::verificar($usr);
        $this->assertNotNull($motivo);
        $this->assertStringContainsString('1 equipo(s)', $motivo);
        $this->assertStringContainsString('Desactivar usuario', $motivo);

        $this->expectException(ValidationException::class);
        $usr->delete();
    }

    public function test_d2_usuario_con_historial_o_bitacora_no_se_puede_eliminar(): void
    {
        $usr = User::factory()->create(['name' => 'Operador Bitacora', 'activo' => true]);
        Activity::create([
            'log_name' => 'default',
            'description' => 'Acción auditada',
            'subject_type' => Inventario::class,
            'subject_id' => 1,
            'causer_type' => User::class,
            'causer_id' => $usr->id,
            'event' => 'updated',
            'properties' => [],
        ]);

        $motivo = SafeDeleteService::verificar($usr);
        $this->assertNotNull($motivo);
        $this->assertStringContainsString('1 evento(s) de bitácora', $motivo);

        $this->expectException(ValidationException::class);
        $usr->delete();
    }

    public function test_d3_usuario_sin_registros_si_se_puede_eliminar(): void
    {
        $usrLimpio = User::factory()->create(['name' => 'Usuario Nuevo Limpio', 'activo' => true]);

        $this->assertNull(SafeDeleteService::verificar($usrLimpio));
        $this->assertTrue($usrLimpio->delete());
        $this->assertDatabaseMissing('users', ['id' => $usrLimpio->id]);
    }

    public function test_usuario_desactivado_conserva_historial_y_no_puede_hacer_login(): void
    {
        $usr = User::factory()->create([
            'name' => 'Becario Desactivado',
            'email' => 'becario.desact@tecnm.edu.mx',
            'password' => Hash::make('becario123'),
            'tipo_usuario' => RoleEnum::SERVICIO_TIPO->value,
            'activo' => true,
        ]);
        $usr->assignRole(RoleEnum::SERVICIO_SOCIAL->value);
        $this->crearEquipo(['id_usuario' => $usr->id]);

        // Desactivar vía UI de UserResource
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ListUsers::class)
            ->callTableAction('desactivar', $usr)
            ->assertNotified('Usuario desactivado');

        $this->assertFalse((bool) $usr->fresh()->activo);

        // El usuario desactivado NO puede iniciar sesión en Servicio Social
        auth()->logout();
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        Livewire::test(Login::class)
            ->fillForm([
                'email' => 'becario.desact@tecnm.edu.mx',
                'password' => 'becario123',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();
    }

    // =========================================================================
    // GRUPO 5: MANTENIMIENTOS Y SOLICITUDES (E2, E3)
    // =========================================================================

    public function test_e2_mantenimiento_activo_no_se_puede_eliminar(): void
    {
        $eq = $this->crearEquipo();
        $mant = Mantenimiento::create([
            'id_inventario' => $eq->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_servicio' => 'Personal Técnico',
            'tipo_mantenimiento' => 'Preventivo',
            'nombre_tecnico' => 'Tec',
            'descripcion_falla' => 'Limpieza',
            'fecha_solicitud' => '2026-06-10',
            'estado' => EstadoMantenimiento::EnProceso->value,
        ]);

        $motivo = SafeDeleteService::verificar($mant);
        $this->assertNotNull($motivo);
        $this->assertStringContainsString('Cancelar', $motivo);

        $this->expectException(ValidationException::class);
        $mant->delete();
    }

    public function test_e2b_mantenimiento_completado_no_se_puede_eliminar(): void
    {
        $eq = $this->crearEquipo();
        $mant = Mantenimiento::create([
            'id_inventario' => $eq->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_servicio' => 'Personal Técnico',
            'tipo_mantenimiento' => 'Correctivo',
            'nombre_tecnico' => 'Tec',
            'descripcion_falla' => 'Disco',
            'fecha_solicitud' => '2026-06-10',
            'estado' => EstadoMantenimiento::Completado->value,
        ]);

        $motivo = SafeDeleteService::verificar($mant);
        $this->assertNotNull($motivo);
        $this->assertStringContainsString('completado', $motivo);

        $this->expectException(ValidationException::class);
        $mant->delete();
    }

    public function test_e2c_mantenimiento_cancelado_si_se_puede_eliminar(): void
    {
        $eq = $this->crearEquipo();
        $mant = Mantenimiento::create([
            'id_inventario' => $eq->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_servicio' => 'Personal Técnico',
            'tipo_mantenimiento' => 'Mejora',
            'nombre_tecnico' => 'Tec',
            'descripcion_falla' => 'Cancelado',
            'fecha_solicitud' => '2026-06-10',
            'estado' => EstadoMantenimiento::Cancelado->value,
        ]);

        $this->assertNull(SafeDeleteService::verificar($mant));
        $this->assertTrue($mant->delete());
        $this->assertDatabaseMissing('mantenimiento', ['id_mantenimiento' => $mant->id_mantenimiento]);
    }

    public function test_e3_solicitud_procesada_no_se_puede_eliminar(): void
    {
        $sol = Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Permanente',
            'estado' => EstadoSolicitud::Autorizado->value,
            'fecha_solicitud' => '2026-06-10',
        ]);

        $motivo = SafeDeleteService::verificar($sol);
        $this->assertNotNull($motivo);
        $this->assertStringContainsString('folio oficial', $motivo);

        $this->expectException(ValidationException::class);
        $sol->delete();
    }

    public function test_e3b_solicitud_pendiente_si_se_puede_eliminar(): void
    {
        $sol = Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Temporal',
            'estado' => EstadoSolicitud::Pendiente->value,
            'fecha_solicitud' => '2026-06-10',
        ]);

        $this->assertNull(SafeDeleteService::verificar($sol));
        $this->assertTrue($sol->delete());
        $this->assertDatabaseMissing('solicitud', ['id_solicitud' => $sol->id_solicitud]);
    }

    // =========================================================================
    // GRUPO 6: UI, MENSAJES, BULK Y CERO ERRORES 500
    // =========================================================================

    public function test_ui_dashboard_eliminar_equipo_asignado_bloquea_con_mensaje_exacto(): void
    {
        $equipo = $this->crearEquipo([
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
            'estado' => EstadoInventario::Asignado->value,
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(Dashboard::class)
            ->callAction('eliminarEquipo', arguments: ['id' => $equipo->id_inventario])
            ->assertNotified('No se puede eliminar');

        $this->assertNotSoftDeleted('inventario', ['id_inventario' => $equipo->id_inventario]);
    }

    public function test_ui_configuracion_eliminar_usuario_con_historial_sugiere_desactivar(): void
    {
        $usr = User::factory()->create(['name' => 'Usuario Con Equipos UI', 'activo' => true]);
        $this->crearEquipo(['id_usuario' => $usr->id]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ConfiguracionPage::class)
            ->call('setCatalogo', 'usuarios')
            ->assertSee('desactivarUsuario', false)
            ->callAction('eliminarUsuario', arguments: ['record' => $usr->id])
            ->assertNotified('No se puede eliminar');

        $this->assertDatabaseHas('users', ['id' => $usr->id]);

        // Y el botón Desactivar usuario en Configuración sí funciona
        Livewire::test(ConfiguracionPage::class)
            ->call('setCatalogo', 'usuarios')
            ->callAction('desactivarUsuario', arguments: ['record' => $usr->id])
            ->assertNotified('Usuario desactivado');

        $this->assertFalse((bool) $usr->fresh()->activo);
    }

    public function test_ui_user_resource_no_genera_error_500_al_eliminar_usuario_con_registros(): void
    {
        $usr = User::factory()->create(['name' => 'Usuario Sin 500', 'activo' => true]);
        $this->crearEquipo(['id_usuario' => $usr->id]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ListUsers::class)
            ->callTableAction('delete', $usr)
            ->assertNotified('No se puede eliminar');

        $this->assertDatabaseHas('users', ['id' => $usr->id]);
    }

    public function test_bulk_delete_elimina_solo_permitidos_y_reporta_protegidos(): void
    {
        $this->actingAs($this->admin);
        $eqLibre = $this->crearEquipo(['area_id' => null, 'estado' => EstadoInventario::Disponible->value]);
        $eqAsignado = $this->crearEquipo([
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
            'estado' => EstadoInventario::Asignado->value,
        ]);

        $res = SafeDeleteService::eliminarLote(collect([$eqLibre, $eqAsignado]));

        $this->assertSame(1, $res['eliminados']);
        $this->assertSame(1, $res['protegidos']);
        $this->assertCount(1, $res['motivos']);
        $this->assertSoftDeleted('inventario', ['id_inventario' => $eqLibre->id_inventario]);
        $this->assertNotSoftDeleted('inventario', ['id_inventario' => $eqAsignado->id_inventario]);
    }

    public function test_texto_confirmacion_diferencia_papelera_soft_deletes_de_hard_delete(): void
    {
        $this->assertStringContainsString('papelera', SafeDeleteService::textoConfirmacion(Inventario::class));
        $this->assertStringContainsString('papelera', SafeDeleteService::textoConfirmacion(Area::class));
        $this->assertStringNotContainsString('no se puede deshacer', SafeDeleteService::textoConfirmacion(Inventario::class));

        $this->assertStringContainsString('no se puede deshacer', SafeDeleteService::textoConfirmacion(User::class));
        $this->assertStringContainsString('no se puede deshacer', SafeDeleteService::textoConfirmacion(Solicitud::class));
    }

    // =========================================================================
    // GRUPO 7: FORCE DELETE BLOQUEADO EN INVENTARIO
    // =========================================================================

    public function test_force_delete_de_inventario_esta_bloqueado_incluso_para_admin(): void
    {
        $equipo = $this->crearEquipo();

        $this->assertFalse($this->admin->can('forceDelete', $equipo));
    }
}
