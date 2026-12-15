<?php

namespace Tests\Feature;

use App\Enums\EstadoInventario;
use App\Enums\EstadoMantenimiento;
use App\Enums\EstadoSolicitud;
use App\Enums\TipoSolicitud;
use App\Filament\Resources\MantenimientoResource\Actions\MantenimientoAcciones;
use App\Filament\Resources\MantenimientoResource\Pages\ListMantenimientos;
use App\Filament\Resources\MantenimientoResource\Schemas\MantenimientoFormSchema;
use App\Filament\Resources\SolicitudResource\Actions\SolicitudAcciones;
use App\Filament\ServicioSocial\Pages\Dashboard as ServicioSocialDashboard;
use App\Filament\ServicioSocial\Resources\MantenimientoResource\Pages\ListMantenimientos as SSListMantenimientos;
use App\Filament\ServicioSocial\Resources\SolicitudResource\Pages\ListSolicituds as SSListSolicituds;
use App\Models\Area;
use App\Models\Departamento;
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
use App\Services\Cambio\CambioEstadoService;
use App\Services\InventarioCambioService;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServicioSocialUserSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class Fase3ReglasFlujoTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $ssUser;

    protected User $otroSs;

    protected Departamento $deptoA;

    protected Departamento $deptoB;

    protected Area $areaA;

    protected Area $areaB;

    protected Material $material;

    protected Receptor $receptor;

    protected Proveedor $proveedor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AdminUserSeeder::class);
        $this->seed(ServicioSocialUserSeeder::class);

        $this->admin = User::where('email', 'admin@tecnm.edu.mx')->firstOrFail();
        $this->ssUser = User::where('email', 'servicio@tecnm.edu.mx')->firstOrFail();
        $this->otroSs = User::create([
            'name' => 'Otro SS Fase3',
            'email' => 'otross.f3@tecnm.edu.mx',
            'password' => bcrypt('Password123'),
            'tipo_usuario' => 'Servicio',
            'activo' => true,
        ]);
        $this->otroSs->assignRole('Servicio Social');

        $this->deptoA = Departamento::create(['nombre' => 'Depto. Sistemas F3']);
        $this->deptoB = Departamento::create(['nombre' => 'Depto. Eléctrica F3']);
        $this->areaA = Area::create(['nombre' => 'Lab A F3', 'id_departamento' => $this->deptoA->id_departamento]);
        $this->areaB = Area::create(['nombre' => 'Lab B F3', 'id_departamento' => $this->deptoB->id_departamento]);

        $unidad = UnidadMedida::create(['nombre' => 'Pieza F3', 'abreviatura' => 'pz3']);
        $tipo = TipoMaterial::create(['nombre' => 'Equipo F3']);
        $marca = MarcaMaterial::create(['nombre' => 'Lenovo F3']);

        $this->material = Material::create([
            'nombre' => 'ThinkCentre F3',
            'id_tipodematerial' => $tipo->id_tipodematerial,
            'id_marca' => $marca->id_marca,
            'id_unidad' => $unidad->id_unidad,
        ]);

        $this->receptor = Receptor::create([
            'nombre' => 'Laura',
            'apellido_paterno' => 'Mendoza',
            'apellido_materno' => 'Ruiz',
            'tipo' => 'Docente',
            'id_area' => $this->areaA->id_area,
        ]);

        $this->proveedor = Proveedor::create([
            'nombre_empresa' => 'Rentas Tech F3',
            'activo' => true,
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
            'codigo' => "F3-EQ-{$n}",
            'num_serie' => "SN-F3-{$n}",
            'estado' => EstadoInventario::Disponible->value,
            'aprobado' => true,
            'estado_registro' => 'Aprobado',
            'tipo_propiedad' => 'Propio',
            'fecha_registro' => now(),
        ], $overrides));
    }

    // =========================================================================
    // BLOQUE 1: Bloquear baja/cambio/mantenimiento sobre equipos sin aprobar
    // =========================================================================

    public function test_no_se_puede_solicitar_baja_de_equipo_sin_aprobar(): void
    {
        $eqPendiente = $this->crearEquipo([
            'estado_registro' => 'Pendiente',
            'aprobado' => false,
            'id_usuario' => $this->ssUser->id,
        ]);

        $this->expectException(ValidationException::class);
        $eqPendiente->solicitarBaja('Obsolescencia', 'Intento inválido', $this->ssUser->id);
    }

    public function test_no_se_puede_solicitar_cambio_de_area_de_equipo_sin_aprobar(): void
    {
        $eqRechazado = $this->crearEquipo([
            'estado_registro' => 'Rechazado',
            'aprobado' => false,
            'id_usuario' => $this->ssUser->id,
        ]);

        $this->expectException(ValidationException::class);
        $eqRechazado->solicitarCambioArea(
            $this->deptoB->id_departamento,
            $this->areaB->id_area,
            'B-101',
            null,
            'Traslado inválido',
            $this->ssUser->id
        );
    }

    public function test_mantenimiento_solo_lista_equipos_aprobados(): void
    {
        $eqAprobado = $this->crearEquipo(['codigo' => 'MANT-OK-1']);
        $eqPendiente = $this->crearEquipo([
            'codigo' => 'MANT-PEND-1',
            'estado_registro' => 'Pendiente',
            'aprobado' => false,
            'id_usuario' => $this->ssUser->id,
        ]);
        $eqSinFlagAprobado = $this->crearEquipo([
            'codigo' => 'MANT-NOFLAG-1',
            'estado_registro' => 'Aprobado',
            'aprobado' => false,
        ]);

        $opciones = MantenimientoFormSchema::buscarEquiposElegibles();

        $this->assertArrayHasKey($eqAprobado->id_inventario, $opciones);
        $this->assertArrayNotHasKey($eqPendiente->id_inventario, $opciones);
        $this->assertArrayNotHasKey($eqSinFlagAprobado->id_inventario, $opciones);
    }

    // =========================================================================
    // BLOQUE 2: Admin auto-autoriza lo suyo (G-10)
    // =========================================================================

    public function test_admin_crea_solicitud_y_se_auto_autoriza(): void
    {
        $this->crearEquipo(); // 1 en stock
        $this->actingAs($this->admin);

        $sol = SolicitudAcciones::crearConDetalle([
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
            'fecha_solicitud' => now()->toDateString(),
            'id_producto' => $this->material->id_producto,
            'cantidad' => 1,
        ]);

        $this->assertSame(EstadoSolicitud::Autorizado->value, $sol->estado);
        $this->assertSame($this->admin->id, (int) $sol->autorizado_por);
        $this->assertNotNull($sol->fecha_autorizacion);
        $this->assertSame(0, $this->material->calcularStockActual());
    }

    public function test_admin_crea_mantenimiento_y_pasa_directo_a_en_proceso(): void
    {
        $eq = $this->crearEquipo();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ListMantenimientos::class)
            ->callAction('create', data: [
                'id_inventario' => $eq->id_inventario,
                'tipo_mantenimiento' => 'Correctivo',
                'nombre_tecnico' => 'Admin Tec',
                'descripcion_falla' => 'Falla en fuente de poder del gabinete',
            ])
            ->assertHasNoActionErrors();

        $mant = Mantenimiento::where('id_inventario', $eq->id_inventario)->latest('id_mantenimiento')->first();
        $this->assertNotNull($mant);
        $this->assertSame(EstadoMantenimiento::EnProceso->value, $mant->estado);
        $this->assertNotNull($mant->fecha_inicio);

        // También en cambio masivo "En Mantenimiento" por Admin
        $eq2 = $this->crearEquipo();
        CambioEstadoService::enviarAMantenimiento($eq2, ['motivo' => 'Preventivo masivo'], $this->admin->id, 'Disponible');
        $mant2 = Mantenimiento::where('id_inventario', $eq2->id_inventario)->latest('id_mantenimiento')->first();
        $this->assertSame(EstadoMantenimiento::EnProceso->value, $mant2->estado);
        $this->assertNotNull($mant2->fecha_inicio);
    }

    public function test_ss_crea_solicitud_y_queda_pendiente(): void
    {
        $this->crearEquipo();
        $this->actingAs($this->ssUser);

        $sol = SolicitudAcciones::crearConDetalle([
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
            'fecha_solicitud' => now()->toDateString(),
            'id_producto' => $this->material->id_producto,
            'cantidad' => 1,
        ]);

        $this->assertSame(EstadoSolicitud::Pendiente->value, $sol->estado);
        $this->assertNull($sol->autorizado_por);
    }

    // =========================================================================
    // BLOQUE 3: SS cancela sus propias solicitudes y mantenimientos (G-11)
    // =========================================================================

    public function test_ss_cancela_su_solicitud_con_motivo_obligatorio(): void
    {
        $this->crearEquipo();
        $this->actingAs($this->ssUser);

        $sol = SolicitudAcciones::crearConDetalle([
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::RentaExterna->value,
            'fecha_solicitud' => now()->toDateString(),
            'id_producto' => $this->material->id_producto,
            'cantidad' => 1,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        Livewire::test(SSListSolicituds::class)
            ->callTableAction('cancelar_solicitud', $sol, data: ['motivo_cancelacion' => ''])
            ->assertHasTableActionErrors(['motivo_cancelacion' => 'required']);

        Livewire::test(SSListSolicituds::class)
            ->callTableAction('cancelar_solicitud', $sol, data: ['motivo_cancelacion' => 'Me equivoqué de material'])
            ->assertHasNoTableActionErrors();

        $sol->refresh();
        $this->assertSame(EstadoSolicitud::Cancelado->value, $sol->estado);
        $this->assertSame('Me equivoqué de material', $sol->obtenerMotivoRechazo());
    }

    public function test_ss_cancela_su_mantenimiento_y_libera_equipo(): void
    {
        $eq = $this->crearEquipo();
        $this->actingAs($this->ssUser);

        $mant = Mantenimiento::create([
            'id_inventario' => $eq->id_inventario,
            'id_usuario_solicita' => $this->ssUser->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Servicio Social',
            'nombre_tecnico' => 'Alumno SS',
            'num_control_tecnico' => '21020010',
            'descripcion_falla' => 'Teclado no responde',
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoMantenimiento::PendienteRevisionAdmin->value,
        ]);

        $eq->refresh();
        $this->assertSame(EstadoInventario::EnMantenimiento->value, $eq->estado);

        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        Livewire::test(SSListMantenimientos::class)
            ->callTableAction('cancelar_mantenimiento', $mant, data: ['motivo_cancelacion' => 'Era problema del cable USB'])
            ->assertHasNoTableActionErrors();

        $mant->refresh();
        $eq->refresh();
        $this->assertSame(EstadoMantenimiento::Cancelado->value, $mant->estado);
        $this->assertSame(EstadoInventario::Asignado->value, $eq->estado);
    }

    public function test_ss_no_puede_cancelar_solicitud_ni_mantenimiento_ajeno(): void
    {
        $solAjena = Solicitud::create([
            'id_usuario' => $this->otroSs->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::RentaExterna->value,
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoSolicitud::Pendiente->value,
        ]);

        $eq = $this->crearEquipo();
        $mantAjeno = Mantenimiento::create([
            'id_inventario' => $eq->id_inventario,
            'id_usuario_solicita' => $this->otroSs->id,
            'tipo_mantenimiento' => 'Preventivo',
            'tipo_servicio' => 'Servicio Social',
            'nombre_tecnico' => 'Otro SS',
            'descripcion_falla' => 'Mantenimiento ajeno',
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoMantenimiento::PendienteRevisionAdmin->value,
        ]);

        $this->actingAs($this->ssUser);

        try {
            SolicitudAcciones::cancelarPropia($solAjena, 'Intento no autorizado');
            $this->fail('Debió responder 403 al cancelar solicitud ajena.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        try {
            MantenimientoAcciones::cancelarPropioMantenimiento($mantAjeno, 'Intento no autorizado');
            $this->fail('Debió responder 403 al cancelar mantenimiento ajeno.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    // =========================================================================
    // BLOQUE 4: Catálogos implícitos y creación diferida de Salon (G-08)
    // =========================================================================

    public function test_salon_no_se_crea_al_solicitar_cambio_y_solo_se_crea_al_aprobar(): void
    {
        $eq = $this->crearEquipo();
        $this->actingAs($this->ssUser);

        $eq->solicitarCambioArea(
            $this->deptoB->id_departamento,
            $this->areaB->id_area,
            'SALON-DIFERIDO-99',
            null,
            'Mover a aula nueva',
            $this->ssUser->id
        );

        // NO existe el Salon todavía mientras está pendiente
        $this->assertDatabaseMissing('salones', [
            'nombre' => 'SALON-DIFERIDO-99',
            'area_id' => $this->areaB->id_area,
        ]);

        // Si se rechaza, sigue sin existir
        $eq->rechazarCambioArea('No procede', $this->admin->id);
        $this->assertDatabaseMissing('salones', [
            'nombre' => 'SALON-DIFERIDO-99',
            'area_id' => $this->areaB->id_area,
        ]);

        // Si se vuelve a solicitar y Admin APRUEBA, entonces sí se crea el Salon
        $eq->solicitarCambioArea(
            $this->deptoB->id_departamento,
            $this->areaB->id_area,
            'SALON-DIFERIDO-99',
            null,
            'Mover aprobado',
            $this->ssUser->id
        );
        $eq->aprobarCambioArea($this->admin->id);

        $this->assertDatabaseHas('salones', [
            'nombre' => 'SALON-DIFERIDO-99',
            'area_id' => $this->areaB->id_area,
        ]);
        $eq->refresh();
        $this->assertNotNull($eq->salon_id);
        $this->assertSame('SALON-DIFERIDO-99', $eq->aula);
    }

    public function test_auto_match_material_marca_descripcion_y_notifica_admin(): void
    {
        $this->actingAs($this->ssUser);

        $eq = Inventario::create([
            'id_usuario' => $this->ssUser->id,
            'departamento_id' => $this->deptoA->id_departamento,
            'area_id' => $this->areaA->id_area,
            'codigo' => 'AUTO-CAT-01',
            'subtipo' => 'ProyectorLaserF3',
            'modelo' => 'X99-UNICO',
            'estado' => EstadoInventario::Disponible->value,
            'aprobado' => false,
            'estado_registro' => 'Pendiente',
            'especificaciones' => ['marca' => 'EpsonF3Nueva'],
            'fecha_registro' => now(),
        ]);

        $materialAuto = Material::find($eq->id_producto);
        $this->assertNotNull($materialAuto);
        $this->assertStringContainsString('Auto-creado por registro de equipo', (string) $materialAuto->descripcion);

        $notif = $this->admin->fresh()->notifications()
            ->get()
            ->first(fn ($n) => ($n->data['sigem_type'] ?? null) === 'catalogo_implicito');
        $this->assertNotNull($notif);
    }

    // =========================================================================
    // BLOQUE 5: Detección de solicitudes duplicadas (G-13)
    // =========================================================================

    public function test_solicitud_duplicada_muestra_warning_con_folio_y_bloquea(): void
    {
        $this->crearEquipo();
        $this->crearEquipo();
        $this->actingAs($this->ssUser);

        $primera = SolicitudAcciones::crearConDetalle([
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
            'fecha_solicitud' => now()->toDateString(),
            'id_producto' => $this->material->id_producto,
            'cantidad' => 1,
        ]);

        $folioEsperado = 'FOLIO-' . str_pad((string) $primera->id_solicitud, 5, '0', STR_PAD_LEFT);

        try {
            SolicitudAcciones::crearConDetalle([
                'id_receptor' => $this->receptor->id_receptor,
                'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
                'fecha_solicitud' => now()->toDateString(),
                'id_producto' => $this->material->id_producto,
                'cantidad' => 1,
            ]);
            $this->fail('Debió bloquear la solicitud duplicada.');
        } catch (ValidationException $e) {
            $msg = collect($e->errors())->flatten()->first();
            $this->assertStringContainsString($folioEsperado, (string) $msg);
        }

        // Una vez resuelta la primera (rechazada/autorizada), sí permite crear otra
        SolicitudAcciones::rechazar($primera, $this->admin->id, 'Corregir cantidad');
        $segunda = SolicitudAcciones::crearConDetalle([
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
            'fecha_solicitud' => now()->toDateString(),
            'id_producto' => $this->material->id_producto,
            'cantidad' => 1,
        ]);
        $this->assertNotNull($segunda->id_solicitud);
    }

    // =========================================================================
    // BLOQUE 6: Baja masiva consistente + Toast correcto para SS (G-14)
    // =========================================================================

    public function test_baja_masiva_incluye_devuelto_a_proveedor_para_equipos_rentados(): void
    {
        $eqRentadoDevuelto = $this->crearEquipo([
            'tipo_propiedad' => 'Rentado',
            'id_proveedor' => $this->proveedor->id_proveedor,
            'estado' => EstadoInventario::DevueltoAProveedor->value,
        ]);

        $this->actingAs($this->admin);
        $res = InventarioCambioService::aplicarBajaMasiva(
            [$eqRentadoDevuelto->id_inventario],
            ['motivo_baja' => 'Fin de contrato', 'observaciones_baja' => 'Devuelto y cerrado'],
            true,
            $this->admin->id
        );

        $this->assertSame(1, $res['aplicados']);
        $this->assertSame(0, $res['omitidos']);
        $this->assertSame(EstadoInventario::DadoDeBaja->value, $eqRentadoDevuelto->fresh()->estado);
    }

    public function test_toast_correcto_para_ss_en_baja_masiva_y_omite_no_aprobados(): void
    {
        $eqAprobado = $this->crearEquipo();
        $eqPendiente = $this->crearEquipo([
            'estado_registro' => 'Pendiente',
            'aprobado' => false,
            'id_usuario' => $this->ssUser->id,
        ]);

        $this->actingAs($this->ssUser);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        Livewire::test(ServicioSocialDashboard::class)
            ->set('selectedRows', [(string) $eqAprobado->id_inventario, (string) $eqPendiente->id_inventario])
            ->call('procesarBajaMasiva', [
                'motivo_baja' => 'Obsolescencia',
                'observaciones_baja' => 'Baja masiva desde SS',
            ])
            ->assertNotified('Solicitud de baja enviada para 1 equipos (1 omitidos por estar en baja, sin aprobar o con solicitud)');

        $this->assertSame(EstadoInventario::SolicitudDeBaja->value, $eqAprobado->fresh()->estado);
        $this->assertSame(EstadoInventario::Disponible->value, $eqPendiente->fresh()->estado);
    }
}
