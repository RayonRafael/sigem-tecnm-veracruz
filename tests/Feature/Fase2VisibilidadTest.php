<?php

namespace Tests\Feature;

use App\Enums\EstadoInventario;
use App\Enums\EstadoMantenimiento;
use App\Enums\EstadoSolicitud;
use App\Enums\TipoSolicitud;
use App\Filament\Pages\Dashboard as AdminDashboard;
use App\Filament\Resources\InventarioResource\Actions\RegistrarMultiplesEquipos;
use App\Filament\Resources\MantenimientoResource\Actions\MantenimientoAcciones;
use App\Filament\Resources\MantenimientoResource\Pages\ListMantenimientos;
use App\Filament\Resources\SolicitudResource\Actions\SolicitudAcciones;
use App\Filament\Resources\SolicitudResource\Pages\ListSolicituds;
use App\Filament\ServicioSocial\Pages\Dashboard as ServicioSocialDashboard;
use App\Filament\ServicioSocial\Resources\MantenimientoResource\Pages\ListMantenimientos as SSListMantenimientos;
use App\Filament\ServicioSocial\Resources\SolicitudResource\Pages\ListSolicituds as SSListSolicituds;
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
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServicioSocialUserSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class Fase2VisibilidadTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $ssUser;

    protected Departamento $deptoA;

    protected Departamento $deptoB;

    protected Area $areaA;

    protected Area $areaB;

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

        $this->deptoA = Departamento::create(['nombre' => 'Depto. Sistemas F2']);
        $this->deptoB = Departamento::create(['nombre' => 'Depto. Mecánica F2']);
        $this->areaA = Area::create(['nombre' => 'Lab A F2', 'id_departamento' => $this->deptoA->id_departamento]);
        $this->areaB = Area::create(['nombre' => 'Lab B F2', 'id_departamento' => $this->deptoB->id_departamento]);

        $unidad = UnidadMedida::create(['nombre' => 'Pieza F2', 'abreviatura' => 'pz2']);
        $tipo = TipoMaterial::create(['nombre' => 'Equipo F2']);
        $marca = MarcaMaterial::create(['nombre' => 'HP F2']);

        $this->material = Material::create([
            'nombre' => 'Monitor HP F2',
            'id_tipodematerial' => $tipo->id_tipodematerial,
            'id_marca' => $marca->id_marca,
            'id_unidad' => $unidad->id_unidad,
        ]);

        $this->receptor = Receptor::create([
            'nombre' => 'Carlos',
            'apellido_paterno' => 'Ramírez',
            'apellido_materno' => 'López',
            'tipo' => 'Docente',
            'id_area' => $this->areaA->id_area,
        ]);
    }

    protected function crearEquipo(array $overrides = []): Inventario
    {
        static $seq = 1;
        $n = $seq++;

        return Inventario::create(array_merge([
            'id_producto' => $this->material->id_producto,
            'id_usuario' => $this->admin->id,
            'departamento_id' => $this->deptoA->id_departamento,
            'area_id' => $this->areaA->id_area,
            'codigo' => "F2-EQ-{$n}",
            'num_serie' => "SN-F2-{$n}",
            'estado' => EstadoInventario::Disponible->value,
            'aprobado' => true,
            'estado_registro' => 'Aprobado',
            'tipo_propiedad' => 'Propio',
            'fecha_registro' => now(),
        ], $overrides));
    }

    // =========================================================================
    // BLOQUE 2: Motivo de rechazo obligatorio y visible + Pestañas "Historial"
    // =========================================================================

    public function test_rechazar_solicitud_pide_motivo_obligatorio_y_lo_guarda(): void
    {
        $sol = Solicitud::create([
            'id_usuario' => $this->ssUser->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::RentaExterna->value,
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoSolicitud::Pendiente->value,
        ]);
        DetalleSolicitud::create([
            'id_solicitud' => $sol->id_solicitud,
            'id_producto' => $this->material->id_producto,
            'cantidad' => 1,
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Sin motivo falla validación del formulario
        Livewire::test(ListSolicituds::class)
            ->callTableAction('rechazar', $sol, data: ['motivo_rechazo' => ''])
            ->assertHasTableActionErrors(['motivo_rechazo' => 'required']);

        // Con motivo obligatorio guarda el rechazo y notifica a SS
        Livewire::test(ListSolicituds::class)
            ->callTableAction('rechazar', $sol, data: ['motivo_rechazo' => 'Falta autorización del jefe de departamento'])
            ->assertHasNoTableActionErrors();

        $sol->refresh();
        $this->assertSame(EstadoSolicitud::Rechazado->value, $sol->estado);
        $this->assertSame('Falta autorización del jefe de departamento', $sol->obtenerMotivoRechazo());
        $this->assertGreaterThan(0, $this->ssUser->fresh()->notifications()->count());
    }

    public function test_rechazar_mantenimiento_pide_motivo_obligatorio_y_lo_guarda(): void
    {
        $eq = $this->crearEquipo();
        $mant = Mantenimiento::create([
            'id_inventario' => $eq->id_inventario,
            'id_usuario_solicita' => $this->ssUser->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Servicio Social',
            'nombre_tecnico' => 'Técnico SS',
            'num_control_tecnico' => '21020001',
            'descripcion_falla' => 'No enciende',
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoMantenimiento::PendienteRevisionAdmin->value,
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Sin motivo falla validación
        Livewire::test(ListMantenimientos::class)
            ->callTableAction('cancelar', $mant, data: ['motivo_rechazo' => ''])
            ->assertHasTableActionErrors(['motivo_rechazo' => 'required']);

        // Con motivo obligatorio guarda y notifica a SS
        Livewire::test(ListMantenimientos::class)
            ->callTableAction('cancelar', $mant, data: ['motivo_rechazo' => 'El equipo solo estaba desconectado'])
            ->assertHasNoTableActionErrors();

        $mant->refresh();
        $this->assertSame(EstadoMantenimiento::Cancelado->value, $mant->estado);
        $this->assertSame('El equipo solo estaba desconectado', $mant->obtenerMotivoRechazo());
        $this->assertGreaterThan(0, $this->ssUser->fresh()->notifications()->count());
    }

    public function test_motivo_de_rechazo_es_visible_para_ss_en_solicitud(): void
    {
        $sol = Solicitud::create([
            'id_usuario' => $this->ssUser->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::RentaExterna->value,
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoSolicitud::Pendiente->value,
        ]);

        $this->actingAs($this->admin);
        SolicitudAcciones::rechazar($sol, $this->admin->id, 'Sin presupuesto asignado');

        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        Livewire::test(SSListSolicituds::class)
            ->set('activeTab', 'historial')
            ->mountTableAction('view', $sol)
            ->assertSee('Sin presupuesto asignado')
            ->assertSee('(Servicio Social)');
    }

    public function test_motivo_de_rechazo_es_visible_para_ss_en_mantenimiento(): void
    {
        $eq = $this->crearEquipo();
        $mant = Mantenimiento::create([
            'id_inventario' => $eq->id_inventario,
            'id_usuario_solicita' => $this->ssUser->id,
            'tipo_mantenimiento' => 'Preventivo',
            'tipo_servicio' => 'Servicio Social',
            'nombre_tecnico' => 'Alumno SS',
            'num_control_tecnico' => '21020002',
            'descripcion_falla' => 'Limpieza general',
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoMantenimiento::PendienteRevisionAdmin->value,
        ]);

        $this->actingAs($this->admin);
        MantenimientoAcciones::rechazarMantenimiento($mant, 'Programado para próximo semestre');

        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        Livewire::test(SSListMantenimientos::class)
            ->set('activeTab', 'historial')
            ->mountTableAction('view', $mant)
            ->assertSee('Programado para próximo semestre')
            ->assertSee($this->ssUser->name)
            ->assertSee('Servicio Social');
    }

    public function test_pestana_solicitudes_se_llama_historial_y_no_completadas(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $comp = Livewire::test(ListSolicituds::class);
        $tabs = $comp->instance()->getTabs();

        $this->assertArrayHasKey('historial', $tabs);
        $this->assertArrayNotHasKey('completadas', $tabs);
        $this->assertSame('Historial', $tabs['historial']->getLabel());
    }

    public function test_pestana_mantenimiento_se_llama_historial_y_no_completados(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $comp = Livewire::test(ListMantenimientos::class);
        $tabs = $comp->instance()->getTabs();

        $this->assertArrayHasKey('historial', $tabs);
        $this->assertArrayNotHasKey('completados', $tabs);
        $this->assertSame('Historial', $tabs['historial']->getLabel());
    }

    // =========================================================================
    // BLOQUE 3: Trazabilidad de quién solicitó + Rol en los 5 flujos
    // =========================================================================

    public function test_aprobar_baja_no_sobrescribe_id_usuario_baja_y_registra_aprobador(): void
    {
        $eq = $this->crearEquipo();
        $eq->solicitarBaja('Obsolescencia', 'Ya no sirve', $this->ssUser->id);

        $this->actingAs($this->admin);
        $eq->aprobarBaja($this->admin->id);

        $eq->refresh();
        $this->assertSame(EstadoInventario::DadoDeBaja->value, $eq->estado);
        $this->assertSame($this->ssUser->id, (int) $eq->id_usuario_baja);
        $this->assertSame($this->admin->id, (int) ($eq->especificaciones['baja_aprobada_por'] ?? 0));
        $this->assertNotEmpty($eq->especificaciones['baja_aprobada_at'] ?? null);
    }

    public function test_mantenimiento_muestra_usuario_solicita_y_tipo_servicio_en_tabla_e_infolist(): void
    {
        $eq = $this->crearEquipo();
        $mant = Mantenimiento::create([
            'id_inventario' => $eq->id_inventario,
            'id_usuario_solicita' => $this->ssUser->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Servicio Social',
            'nombre_tecnico' => 'Técnico Externo',
            'num_control_tecnico' => '21020099',
            'descripcion_falla' => 'Pantalla parpadea',
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoMantenimiento::PendienteRevisionAdmin->value,
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $comp = Livewire::test(ListMantenimientos::class);
        $html = $comp->html();

        $this->assertStringContainsString('Solicitó', $html);
        $this->assertStringContainsString('Tipo servicio', $html);
        $this->assertStringContainsString($this->ssUser->name, $html);
        $this->assertStringContainsString('Servicio Social', $html);

        $comp->mountTableAction('view', $mant)
            ->assertSee('Reportado por')
            ->assertSee("{$this->ssUser->name} (Servicio Social)");
    }

    public function test_flujos_inventario_muestran_rol_del_solicitante_y_fecha_solicitud_baja(): void
    {
        $eqBaja = $this->crearEquipo(['id_usuario' => $this->ssUser->id]);
        $eqBaja->solicitarBaja('Daño físico', 'Pantalla rota', $this->ssUser->id);

        $eqCambio = $this->crearEquipo(['id_usuario' => $this->ssUser->id]);
        $eqCambio->solicitarCambioArea(
            $this->deptoB->id_departamento,
            $this->areaB->id_area,
            'M-101',
            null,
            'Traslado laboratorio',
            $this->ssUser->id
        );

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Baja muestra solicitante + rol y fecha de solicitud
        Livewire::test(AdminDashboard::class)
            ->mountAction('verEquipo', ['id' => $eqBaja->id_inventario, 'record' => $eqBaja->id_inventario])
            ->assertSee('Fecha de solicitud')
            ->assertSee("{$this->ssUser->name} (Servicio Social)");

        // Cambio de área muestra solicitante + rol
        Livewire::test(AdminDashboard::class)
            ->mountAction('verEquipo', ['id' => $eqCambio->id_inventario, 'record' => $eqCambio->id_inventario])
            ->assertSee("{$this->ssUser->name} (Servicio Social)");
    }

    // =========================================================================
    // BLOQUE 1 & 4: Notificaciones persistentes (Admin & SS) + Visibilidad SS
    // =========================================================================

    public function test_notificacion_creada_al_solicitar_cambio_de_area(): void
    {
        $eq = $this->crearEquipo(['codigo' => 'NOTIF-CMB-1']);
        $this->actingAs($this->ssUser);

        $eq->solicitarCambioArea(
            $this->deptoB->id_departamento,
            $this->areaB->id_area,
            'M-202',
            null,
            'Reubicación',
            $this->ssUser->id
        );

        $notif = $this->admin->fresh()->notifications()->latest()->first();
        $this->assertNotNull($notif);
        $this->assertSame('solicitud_cambio_area', $notif->data['sigem_type'] ?? null);
        $this->assertSame('filament', $notif->data['format'] ?? null);
        $this->assertStringContainsString('NOTIF-CMB-1', (string) ($notif->data['body'] ?? ''));
    }

    public function test_notificacion_creada_al_solicitar_baja(): void
    {
        $eq = $this->crearEquipo(['codigo' => 'NOTIF-BAJA-1']);
        $this->actingAs($this->ssUser);

        $eq->solicitarBaja('Obsolescencia', 'Muy lento', $this->ssUser->id);

        $notif = $this->admin->fresh()->notifications()->latest()->first();
        $this->assertNotNull($notif);
        $this->assertSame('solicitud_baja', $notif->data['sigem_type'] ?? null);
        $this->assertStringContainsString('NOTIF-BAJA-1', (string) ($notif->data['body'] ?? ''));
    }

    public function test_notificacion_creada_al_registrar_equipo_ss(): void
    {
        $this->actingAs($this->ssUser);

        $eq = RegistrarMultiplesEquipos::ejecutar([
            'tipo_equipo' => 'mon',
            'marca' => 'HP F2',
            'modelo' => 'P22v',
            'num_serie' => 'SN-SS-NOTIF-01',
            'estado' => EstadoInventario::Disponible->value,
            'tipo_propiedad' => 'Propio',
            'departamento_id' => $this->deptoA->id_departamento,
            'area_id' => $this->areaA->id_area,
            'aprobado' => false,
            'estado_registro' => 'Pendiente',
            'id_usuario' => $this->ssUser->id,
        ]);

        $this->assertSame('Pendiente', $eq->estado_registro);
        $notif = $this->admin->fresh()->notifications()->latest()->first();
        $this->assertNotNull($notif);
        $this->assertSame('alta_equipo', $notif->data['sigem_type'] ?? null);
    }

    public function test_ss_recibe_notificacion_al_aprobar_o_rechazar_su_tramite(): void
    {
        $eq = $this->crearEquipo([
            'codigo' => 'SS-APR-01',
            'estado_registro' => 'Pendiente',
            'aprobado' => false,
            'id_usuario' => $this->ssUser->id,
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(AdminDashboard::class)
            ->call('aprobarAltaFila', $eq->id_inventario)
            ->callMountedAction();

        $notif = $this->ssUser->fresh()->notifications()->latest()->first();
        $this->assertNotNull($notif);
        $this->assertSame('alta_aprobada', $notif->data['sigem_type'] ?? null);
        $this->assertStringContainsString('SS-APR-01', (string) ($notif->data['body'] ?? ''));
    }

    public function test_ss_ve_badge_de_rechazo_reciente_y_toast_de_tramites_resueltos(): void
    {
        $eq = $this->crearEquipo(['codigo' => 'RECH-REC-01']);
        $eq->solicitarBaja('Otro', 'Prueba rechazo', $this->ssUser->id);

        $this->actingAs($this->admin);
        $eq->rechazarBaja('Aún tiene garantía vigente', $this->admin->id);

        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        $comp = Livewire::test(ServicioSocialDashboard::class);
        $comp->assertNotified('Tienes 1 trámite(s) resuelto(s)');

        $html = $comp->html();
        $this->assertStringContainsString('RECH-REC-01', $html);
        $this->assertStringContainsString('Baja rechazada', $html);
    }

    public function test_paneles_habilitan_database_notifications_con_polling_30s(): void
    {
        $adminPanel = Filament::getPanel('admin');
        $ssPanel = Filament::getPanel('servicio-social');

        $this->assertTrue($adminPanel->hasDatabaseNotifications());
        $this->assertSame('30s', $adminPanel->getDatabaseNotificationsPollingInterval());
        $this->assertTrue($ssPanel->hasDatabaseNotifications());
        $this->assertSame('30s', $ssPanel->getDatabaseNotificationsPollingInterval());
    }
}
