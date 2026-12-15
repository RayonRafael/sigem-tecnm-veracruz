<?php

namespace Tests\Feature;

use App\Enums\EstadoInventario;
use App\Enums\EstadoMantenimiento;
use App\Enums\RoleEnum;
use App\Enums\TipoSolicitud;
use App\Filament\Resources\AreaResource\Pages\CreateArea;
use App\Filament\Resources\InventarioResource\Actions\EditarEquipoAction;
use App\Filament\Resources\MantenimientoResource\Actions\MantenimientoAcciones;
use App\Filament\Resources\ReceptorResource\Pages\CreateReceptor;
use App\Filament\Resources\SolicitudResource\Actions\SolicitudAcciones;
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
use App\Services\Cambio\CambioAsignacionService;
use App\Services\Cambio\CambioEstadoService;
use App\Services\InventarioBajaService;
use App\Services\InventarioCambioAreaService;
use App\Services\PapeleraService;
use App\Services\SafeDeleteService;
use App\Support\Pdf\PdfActaGenerator;
use App\Support\Pdf\PdfCambioAreaGenerator;
use App\Support\Pdf\PdfFormatoGenerator;
use App\Support\SigemUniqueValidator;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class FlujosNegocioE2ETest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $ssUser;

    private Departamento $depto;

    private Departamento $depto2;

    private Area $area;

    private Area $area2;

    private UnidadMedida $unidad;

    private TipoMaterial $tipo;

    private MarcaMaterial $marca;

    private Material $material;

    private Receptor $receptor;

    private Proveedor $proveedor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create([
            'name' => 'Admin E2E',
            'email' => 'admin.e2e@tecnm.edu.mx',
            'activo' => true,
            'tipo_usuario' => 'Administrador',
        ]);
        $this->admin->assignRole(RoleEnum::ADMIN->value);

        $this->ssUser = User::factory()->create([
            'name' => 'Servicio E2E',
            'email' => 'ss.e2e@tecnm.edu.mx',
            'activo' => true,
            'tipo_usuario' => 'Servicio',
        ]);
        $this->ssUser->assignRole(RoleEnum::SERVICIO_SOCIAL->value);

        $this->depto = Departamento::create(['nombre' => 'Sistemas E2E']);
        $this->depto2 = Departamento::create(['nombre' => 'Industrial E2E']);
        $this->area = Area::create(['nombre' => 'Lab A E2E', 'id_departamento' => $this->depto->id_departamento]);
        $this->area2 = Area::create(['nombre' => 'Lab B E2E', 'id_departamento' => $this->depto2->id_departamento]);

        $this->unidad = UnidadMedida::create(['nombre' => 'Pieza', 'abreviatura' => 'pza']);
        $this->tipo = TipoMaterial::create(['nombre' => 'Equipo de Cómputo']);
        $this->marca = MarcaMaterial::create(['nombre' => 'Dell']);
        $this->material = Material::create([
            'nombre' => 'OptiPlex 7090 E2E',
            'id_unidad' => $this->unidad->id_unidad,
            'id_marca' => $this->marca->id_marca,
            'id_tipodematerial' => $this->tipo->id_tipodematerial,
            'stock_minimo' => 1,
        ]);

        $this->receptor = Receptor::create([
            'nombre' => 'Carlos',
            'apellido_paterno' => 'Mendoza',
            'apellido_materno' => 'Ruiz',
            'id_area' => $this->area->id_area,
            'email' => 'carlos.e2e@veracruz.tecnm.mx',
            'num_control' => 'E2E-1001',
        ]);

        $this->proveedor = Proveedor::create([
            'nombre_empresa' => 'Rentas Tech E2E',
            'rfc' => 'RTE260101AAA',
            'activo' => true,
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
            'codigo' => sprintf('E2E-%05d', $n),
            'num_serie' => sprintf('SN-E2E-%05d', $n),
            'estado' => EstadoInventario::Disponible->value,
            'estado_registro' => 'Aprobado',
            'aprobado' => true,
            'tipo_propiedad' => 'Propio',
            'fecha_registro' => now()->toDateString(),
        ], $overrides));
    }

    private function crearSolicitudConDetalle(string $tipo, int $cantidad, string $estado = 'Pendiente'): Solicitud
    {
        $sol = Solicitud::create([
            'id_usuario' => $this->ssUser->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => $tipo,
            'fecha_solicitud' => now()->toDateString(),
            'estado' => $estado,
        ]);

        DetalleSolicitud::create([
            'id_solicitud' => $sol->id_solicitud,
            'id_producto' => $this->material->id_producto,
            'cantidad' => $cantidad,
        ]);

        return $sol;
    }

    // =========================================================================
    // GRUPO 1: SOLICITUD (FN-01 a FN-04, FN-20)
    // =========================================================================

    public function test_fn01_autorizar_revalida_stock_y_bloquea_cuando_insuficiente(): void
    {
        $this->crearEquipo(); // 1 disponible
        $sol = $this->crearSolicitudConDetalle(TipoSolicitud::AsignacionPermanente->value, 3);

        $this->expectException(ValidationException::class);
        SolicitudAcciones::autorizar($sol, $this->admin->id);
    }

    public function test_fn01_dos_solicitudes_pendientes_no_sobre_autorizan_stock(): void
    {
        $this->crearEquipo();
        $this->crearEquipo();
        $this->crearEquipo();
        $this->crearEquipo(); // 4 disponibles

        $sol1 = $this->crearSolicitudConDetalle(TipoSolicitud::AsignacionPermanente->value, 3);
        $sol2 = $this->crearSolicitudConDetalle(TipoSolicitud::AsignacionPermanente->value, 3);

        // Primera pasa (quedan 1 disponible)
        $res1 = SolicitudAcciones::autorizar($sol1, $this->admin->id);
        $this->assertSame('Autorizado', $res1->estado);
        $this->assertSame(1, $this->material->calcularStockActual());

        // Segunda falla porque solo queda 1 disponible y pide 3
        try {
            SolicitudAcciones::autorizar($sol2, $this->admin->id);
            $this->fail('Debió bloquear sobre-autorización de stock.');
        } catch (ValidationException) {
            $this->assertSame('Pendiente', $sol2->fresh()->estado);
            $this->assertSame(1, $this->material->calcularStockActual());
        }
    }

    public function test_fn02_completar_cambia_estado_y_registra_fecha_devolucion_real(): void
    {
        $this->crearEquipo();
        $sol = $this->crearSolicitudConDetalle(TipoSolicitud::AsignacionTemporal->value, 1);
        SolicitudAcciones::autorizar($sol, $this->admin->id);

        $completada = SolicitudAcciones::completar($sol);
        $this->assertSame('Completado', $completada->estado);
        $this->assertNotNull($completada->fecha_devolucion_real);

        // No puede completarse una solicitud que no está Autorizada
        $this->expectException(ValidationException::class);
        SolicitudAcciones::completar($completada);
    }

    public function test_fn02_cancelar_funciona_desde_pendiente_y_autorizado_y_bloquea_cerradas(): void
    {
        $this->crearEquipo();
        $this->crearEquipo();

        $solPend = $this->crearSolicitudConDetalle(TipoSolicitud::AsignacionPermanente->value, 1);
        $solAut = $this->crearSolicitudConDetalle(TipoSolicitud::AsignacionPermanente->value, 1);
        SolicitudAcciones::autorizar($solAut, $this->admin->id);

        $this->assertSame('Cancelado', SolicitudAcciones::cancelar($solPend)->estado);
        $this->assertSame('Cancelado', SolicitudAcciones::cancelar($solAut)->estado);

        // Al cancelar la autorizada, el stock regresa completo (2)
        $this->assertSame(2, $this->material->calcularStockActual());

        $this->expectException(ValidationException::class);
        SolicitudAcciones::cancelar($solAut->fresh());
    }

    public function test_fn02_stock_derivado_descuenta_en_autorizado_y_completado_permanente(): void
    {
        $this->crearEquipo();
        $this->crearEquipo();
        $this->crearEquipo(); // 3 disponibles

        $sol = $this->crearSolicitudConDetalle(TipoSolicitud::AsignacionPermanente->value, 2);
        $this->assertSame(3, $this->material->calcularStockActual());

        SolicitudAcciones::autorizar($sol, $this->admin->id);
        $this->assertSame(1, $this->material->calcularStockActual());

        // Al completar una Asignación Permanente, el stock sigue descontado (no sube de vuelta)
        SolicitudAcciones::completar($sol);
        $this->assertSame(1, $this->material->calcularStockActual());
    }

    public function test_fn02_fn15_stock_derivado_temporal_descuenta_autorizado_y_devuelve_al_completar(): void
    {
        $this->crearEquipo();
        $this->crearEquipo(); // 2 disponibles

        $sol = $this->crearSolicitudConDetalle(TipoSolicitud::AsignacionTemporal->value, 1);
        $this->assertSame(2, $this->material->calcularStockActual());

        // Autorizado: comprometido (baja a 1)
        SolicitudAcciones::autorizar($sol, $this->admin->id);
        $this->assertSame(1, $this->material->calcularStockActual());

        // Completado (devuelto): vuelve a 2
        SolicitudAcciones::completar($sol);
        $this->assertSame(2, $this->material->calcularStockActual());
    }

    public function test_fn03_admin_no_puede_editar_solicitud_autorizada_rechazada_o_completada(): void
    {
        $this->crearEquipo();
        $solPend = $this->crearSolicitudConDetalle(TipoSolicitud::AsignacionPermanente->value, 1, 'Pendiente');
        $solAut = $this->crearSolicitudConDetalle(TipoSolicitud::AsignacionPermanente->value, 1, 'Autorizado');
        $solRech = $this->crearSolicitudConDetalle(TipoSolicitud::AsignacionPermanente->value, 1, 'Rechazado');
        $solComp = $this->crearSolicitudConDetalle(TipoSolicitud::AsignacionPermanente->value, 1, 'Completado');

        $this->assertTrue($this->admin->can('update', $solPend));
        $this->assertFalse($this->admin->can('update', $solAut));
        $this->assertFalse($this->admin->can('update', $solRech));
        $this->assertFalse($this->admin->can('update', $solComp));

        $this->expectException(ValidationException::class);
        SolicitudAcciones::actualizarConDetalle($solAut, ['observaciones' => 'Intento post-autorización']);
    }

    public function test_fn04_edicion_solicitud_y_detalle_es_atomica_en_transaccion(): void
    {
        $this->crearEquipo();
        $this->crearEquipo();

        $sol = $this->crearSolicitudConDetalle(TipoSolicitud::AsignacionPermanente->value, 1);

        $actualizada = SolicitudAcciones::actualizarConDetalle($sol, [
            'observaciones' => 'Actualización atómica',
            'id_producto' => $this->material->id_producto,
            'cantidad' => 2,
        ]);

        $this->assertSame('Actualización atómica', $actualizada->observaciones);
        $this->assertSame(2, (int) $actualizada->detalles()->first()->cantidad);

        // Si cantidad supera stock disponible, toda la transacción hace rollback (ni observaciones ni detalle cambian)
        try {
            SolicitudAcciones::actualizarConDetalle($actualizada, [
                'observaciones' => 'Debe revertirse',
                'id_producto' => $this->material->id_producto,
                'cantidad' => 99,
            ]);
            $this->fail('Debió fallar por stock insuficiente.');
        } catch (ValidationException) {
            $this->assertSame('Actualización atómica', $sol->fresh()->observaciones);
            $this->assertSame(2, (int) $sol->detalles()->first()->cantidad);
        }
    }

    public function test_fn20_crear_solicitud_valida_stock_con_lock_for_update(): void
    {
        $this->crearEquipo(); // 1 disponible

        // Crear con cantidad = 1 funciona
        $sol = SolicitudAcciones::crearConDetalle([
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
            'fecha_solicitud' => now()->toDateString(),
            'id_producto' => $this->material->id_producto,
            'cantidad' => 1,
        ]);
        $this->assertDatabaseHas('detalle_solicitud', [
            'id_solicitud' => $sol->id_solicitud,
            'id_producto' => $this->material->id_producto,
            'cantidad' => 1,
        ]);

        // Crear con cantidad > stock disponible bloquea y no deja solicitud huérfana
        $conteoAntes = Solicitud::count();
        try {
            SolicitudAcciones::crearConDetalle([
                'id_receptor' => $this->receptor->id_receptor,
                'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
                'fecha_solicitud' => now()->toDateString(),
                'id_producto' => $this->material->id_producto,
                'cantidad' => 5,
            ]);
            $this->fail('Debió bloquear por stock insuficiente.');
        } catch (ValidationException) {
            $this->assertSame($conteoAntes, Solicitud::count());
        }
    }

    // =========================================================================
    // GRUPO 2: MANTENIMIENTO (FN-05 a FN-07, FN-13)
    // =========================================================================

    public function test_fn05_cancelar_mantenimiento_restaura_asignado_si_tiene_area(): void
    {
        $eq = $this->crearEquipo(['area_id' => $this->area->id_area, 'estado' => EstadoInventario::Asignado->value]);

        $mant = Mantenimiento::create([
            'id_inventario' => $eq->id_inventario,
            'id_usuario_solicita' => $this->ssUser->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Servicio Social',
            'nombre_tecnico' => 'Técnico',
            'descripcion_falla' => 'Falla en pantalla al encender',
            'fecha_solicitud' => now(),
            'estado' => EstadoMantenimiento::PendienteRevisionAdmin->value,
        ]);

        MantenimientoAcciones::cancelarMantenimiento($mant);
        $this->assertSame(EstadoInventario::Asignado->value, $eq->fresh()->estado);
    }

    public function test_fn05_cancelar_mantenimiento_restaura_disponible_si_no_tiene_area(): void
    {
        $eq = $this->crearEquipo(['area_id' => null, 'estado' => EstadoInventario::Disponible->value]);

        $mant = Mantenimiento::create([
            'id_inventario' => $eq->id_inventario,
            'id_usuario_solicita' => $this->ssUser->id,
            'tipo_mantenimiento' => 'Preventivo',
            'tipo_servicio' => 'Servicio Social',
            'nombre_tecnico' => 'Técnico',
            'descripcion_falla' => 'Mantenimiento preventivo general',
            'fecha_solicitud' => now(),
            'estado' => EstadoMantenimiento::PendienteRevisionAdmin->value,
        ]);

        MantenimientoAcciones::cancelarMantenimiento($mant);
        $this->assertSame(EstadoInventario::Disponible->value, $eq->fresh()->estado);
    }

    public function test_fn06_crear_mantenimiento_pendiente_bloquea_equipo_en_mantenimiento(): void
    {
        $eq = $this->crearEquipo(['estado' => EstadoInventario::Asignado->value]);

        Mantenimiento::create([
            'id_inventario' => $eq->id_inventario,
            'id_usuario_solicita' => $this->ssUser->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Servicio Social',
            'nombre_tecnico' => 'Técnico',
            'descripcion_falla' => 'No enciende fuente de poder',
            'fecha_solicitud' => now(),
            'estado' => EstadoMantenimiento::PendienteRevisionAdmin->value,
        ]);

        $this->assertSame(EstadoInventario::EnMantenimiento->value, $eq->fresh()->estado);
    }

    public function test_fn06_cambio_estado_service_valida_doble_mantenimiento_y_estado_elegible(): void
    {
        $eq = $this->crearEquipo(['estado' => EstadoInventario::Disponible->value]);

        // Primer envío masivo a mantenimiento crea en Pendiente Revision Admin SIN fecha_inicio
        CambioEstadoService::enviarAMantenimiento($eq, [
            'tipo_servicio' => 'Correctivo',
            'descripcion_falla' => 'Falla de disco duro masivo',
            'motivo' => 'Revisión',
            'user_model' => $this->admin,
        ], $this->admin->id, EstadoInventario::Disponible->value);

        $mant = Mantenimiento::where('id_inventario', $eq->id_inventario)->firstOrFail();
        // G-10: Cuando el Admin envía a mantenimiento, pasa directamente a En proceso con fecha_inicio
        $this->assertSame(EstadoMantenimiento::EnProceso->value, $mant->estado);
        $this->assertNotNull($mant->fecha_inicio);
        $this->assertSame(EstadoInventario::EnMantenimiento->value, $eq->fresh()->estado);

        // Segundo envío sobre el mismo equipo falla por doble mantenimiento
        try {
            CambioEstadoService::enviarAMantenimiento($eq->fresh(), [
                'tipo_servicio' => 'Preventivo',
                'descripcion_falla' => 'Intento duplicado',
                'motivo' => 'Duplicado',
                'user_model' => $this->admin,
            ], $this->admin->id, EstadoInventario::EnMantenimiento->value);
            $this->fail('Debió bloquear doble mantenimiento.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('estado', $e->errors());
        }

        // Equipo dado de baja tampoco puede enviarse a mantenimiento
        $eqBaja = $this->crearEquipo(['estado' => EstadoInventario::DadoDeBaja->value]);
        $this->expectException(ValidationException::class);
        CambioEstadoService::enviarAMantenimiento($eqBaja, [
            'tipo_servicio' => 'Correctivo',
            'descripcion_falla' => 'Intento en baja',
        ], $this->admin->id, EstadoInventario::DadoDeBaja->value);
    }

    public function test_fn07_admin_no_puede_editar_mantenimiento_completado_o_cancelado(): void
    {
        $eq1 = $this->crearEquipo();
        $eq2 = $this->crearEquipo();
        $eq3 = $this->crearEquipo();

        $mantPend = Mantenimiento::create([
            'id_inventario' => $eq1->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_mantenimiento' => 'Preventivo',
            'tipo_servicio' => 'Personal Técnico',
            'nombre_tecnico' => 'Téc',
            'descripcion_falla' => 'Revisión preventiva inicial',
            'fecha_solicitud' => now(),
            'estado' => EstadoMantenimiento::PendienteRevisionAdmin->value,
        ]);

        $mantComp = Mantenimiento::create([
            'id_inventario' => $eq2->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_mantenimiento' => 'Preventivo',
            'tipo_servicio' => 'Personal Técnico',
            'nombre_tecnico' => 'Téc',
            'descripcion_falla' => 'Revisión completada',
            'fecha_solicitud' => now(),
            'estado' => EstadoMantenimiento::Completado->value,
        ]);

        $mantCanc = Mantenimiento::create([
            'id_inventario' => $eq3->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Personal Técnico',
            'nombre_tecnico' => 'Téc',
            'descripcion_falla' => 'Revisión cancelada',
            'fecha_solicitud' => now(),
            'estado' => EstadoMantenimiento::Cancelado->value,
        ]);

        $this->assertTrue($this->admin->can('update', $mantPend));
        $this->assertFalse($this->admin->can('update', $mantComp));
        $this->assertFalse($this->admin->can('update', $mantCanc));
    }

    public function test_fn07_accion_cancelar_funciona_para_mantenimiento_en_proceso(): void
    {
        $eq = $this->crearEquipo(['area_id' => $this->area->id_area, 'estado' => EstadoInventario::Asignado->value]);

        $mant = Mantenimiento::create([
            'id_inventario' => $eq->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Personal Técnico',
            'nombre_tecnico' => 'Téc',
            'descripcion_falla' => 'Falla en curso',
            'fecha_solicitud' => now(),
            'estado' => EstadoMantenimiento::PendienteRevisionAdmin->value,
        ]);

        MantenimientoAcciones::autorizarMantenimiento($mant);
        $this->assertSame(EstadoMantenimiento::EnProceso->value, $mant->fresh()->estado);

        // Cancelar desde En proceso
        MantenimientoAcciones::cancelarMantenimiento($mant->fresh());
        $this->assertSame(EstadoMantenimiento::Cancelado->value, $mant->fresh()->estado);
        $this->assertSame(EstadoInventario::Asignado->value, $eq->fresh()->estado);
    }

    public function test_fn13_acciones_mantenimiento_ejecutan_en_transaccion_atomica(): void
    {
        $eq = $this->crearEquipo(['area_id' => $this->area->id_area, 'estado' => EstadoInventario::Asignado->value]);

        $mant = Mantenimiento::create([
            'id_inventario' => $eq->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_mantenimiento' => 'Preventivo',
            'tipo_servicio' => 'Personal Técnico',
            'nombre_tecnico' => 'Téc',
            'descripcion_falla' => 'Flujo completo atómico',
            'fecha_solicitud' => now(),
            'estado' => EstadoMantenimiento::PendienteRevisionAdmin->value,
        ]);

        // No puede completarse directamente desde Pendiente Revision Admin
        try {
            MantenimientoAcciones::completarMantenimiento($mant);
            $this->fail('Debió rechazar completar sin autorizar primero.');
        } catch (ValidationException) {
            $this->assertSame(EstadoMantenimiento::PendienteRevisionAdmin->value, $mant->fresh()->estado);
        }

        // Autorizar -> Completar funciona atómicamente
        MantenimientoAcciones::autorizarMantenimiento($mant);
        MantenimientoAcciones::completarMantenimiento($mant->fresh(), ['descripcion_trabajo' => 'Limpieza finalizada']);
        $this->assertSame(EstadoMantenimiento::Completado->value, $mant->fresh()->estado);
        $this->assertSame(EstadoInventario::Asignado->value, $eq->fresh()->estado);
    }

    // =========================================================================
    // GRUPO 3: BAJA DE EQUIPO (FN-08)
    // =========================================================================

    public function test_fn08_no_permite_baja_con_mantenimiento_activo(): void
    {
        $eq = $this->crearEquipo();
        Mantenimiento::create([
            'id_inventario' => $eq->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Personal Técnico',
            'nombre_tecnico' => 'Téc',
            'descripcion_falla' => 'En reparación activa',
            'fecha_solicitud' => now(),
            'estado' => EstadoMantenimiento::EnProceso->value,
        ]);

        $this->expectException(ValidationException::class);
        InventarioBajaService::darBajaDirecta($eq->fresh(), 'Obsolescencia', 'Intento con mantto', $this->admin->id);
    }

    public function test_fn08_no_permite_baja_equipo_rentado_sin_devolver(): void
    {
        $eq = $this->crearEquipo([
            'tipo_propiedad' => 'Rentado',
            'id_proveedor' => $this->proveedor->id_proveedor,
            'estado' => EstadoInventario::Asignado->value,
        ]);

        $this->expectException(ValidationException::class);
        InventarioBajaService::darBajaDirecta($eq, 'Obsolescencia', 'Intento rentado', $this->admin->id);
    }

    public function test_fn08_aprobar_baja_valida_estado_solicitud_de_baja(): void
    {
        $eq = $this->crearEquipo(['estado' => EstadoInventario::Disponible->value]);

        $this->expectException(ValidationException::class);
        InventarioBajaService::aprobarBaja($eq, $this->admin->id);
    }

    public function test_fn08_rechazar_baja_valida_estado_solicitud_de_baja(): void
    {
        $eq = $this->crearEquipo(['estado' => EstadoInventario::Disponible->value]);

        $this->expectException(ValidationException::class);
        InventarioBajaService::rechazarBaja($eq, 'Motivo', $this->admin->id);
    }

    public function test_fn08_reactivar_valida_estado_dado_de_baja(): void
    {
        $eq = $this->crearEquipo(['estado' => EstadoInventario::Disponible->value]);

        $this->expectException(ValidationException::class);
        InventarioBajaService::reactivar($eq, $this->admin->id);
    }

    // =========================================================================
    // GRUPO 4: CAMBIO DE ÁREA (FN-09, FN-16)
    // =========================================================================

    public function test_fn09_no_permite_cambio_area_en_mantenimiento_devuelto_o_baja(): void
    {
        foreach ([
            EstadoInventario::EnMantenimiento->value,
            EstadoInventario::DevueltoAProveedor->value,
            EstadoInventario::DadoDeBaja->value,
        ] as $estadoBloqueado) {
            $eq = $this->crearEquipo(['estado' => $estadoBloqueado]);
            try {
                InventarioCambioAreaService::cambiarAreaDirecto($eq, $this->depto2->id_departamento, $this->area2->id_area);
                $this->fail("Debió bloquear cambio de área en estado {$estadoBloqueado}.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('estado', $e->errors());
            }
        }
    }

    public function test_fn09_aprobar_y_rechazar_cambio_area_validan_estado_origen(): void
    {
        $eq = $this->crearEquipo(['estado' => EstadoInventario::Disponible->value]);

        try {
            InventarioCambioAreaService::aprobarCambioArea($eq, $this->admin->id);
            $this->fail('Debió bloquear aprobarCambioArea si no está en Cambio de área.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('estado', $e->errors());
        }

        $this->expectException(ValidationException::class);
        InventarioCambioAreaService::rechazarCambioArea($eq, 'No aplica', $this->admin->id);
    }

    public function test_fn09_aprobar_cambio_area_valida_que_destino_siga_activo(): void
    {
        $areaTemp = Area::create(['nombre' => 'Area Destino Temporal', 'id_departamento' => $this->depto2->id_departamento]);
        $eq = $this->crearEquipo(['estado' => EstadoInventario::Asignado->value]);

        InventarioCambioAreaService::solicitarCambioArea(
            $eq,
            $this->depto2->id_departamento,
            $areaTemp->id_area,
            null,
            null,
            'Traslado pendiente',
            $this->ssUser->id
        );

        // Simular eliminación forzada en BD del área destino antes de aprobar
        Area::whereKey($areaTemp->id_area)->update(['deleted_at' => now()]);

        $this->expectException(ValidationException::class);
        InventarioCambioAreaService::aprobarCambioArea($eq->fresh(), $this->admin->id);
    }

    public function test_fn09_cambio_masivo_departamento_limpia_area_y_salon(): void
    {
        $salon = Salon::create(['nombre' => 'E101', 'area_id' => $this->area->id_area]);
        $eq = $this->crearEquipo([
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
            'salon_id' => $salon->id,
        ]);

        CambioEstadoService::aplicarModificacionCampo(
            $eq,
            'departamento',
            ['nuevo_departamento_id' => $this->depto2->id_departamento],
            true,
            $this->admin->id,
            null,
            null,
            $this->depto2
        );

        $fresh = $eq->fresh();
        $this->assertSame($this->depto2->id_departamento, $fresh->departamento_id);
        $this->assertNull($fresh->area_id);
        $this->assertNull($fresh->salon_id);
    }

    public function test_fn16_cambio_area_masivo_registra_origen_antes_de_cambiar(): void
    {
        $eq = $this->crearEquipo([
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
            'estado' => EstadoInventario::Asignado->value,
        ]);

        // Usar instancia sin relaciones precargadas para demostrar que lee origen ANTES de mutar
        $eqSinRelaciones = Inventario::findOrFail($eq->id_inventario);

        CambioAsignacionService::aplicarCambioArea($eqSinRelaciones, [
            'depto_destino_id' => $this->depto2->id_departamento,
            'nueva_area_id' => $this->area2->id_area,
            'depto_model' => $this->depto2,
            'area_model' => $this->area2,
            'nueva_aula' => null,
            'motivo' => 'Reubicación masiva',
        ], true, $this->admin->id);

        $fresh = $eq->fresh();
        $this->assertSame('Sistemas E2E', $fresh->especificaciones['cambio_origen_depto'] ?? null);
        $this->assertSame('Lab A E2E', $fresh->especificaciones['cambio_origen_area'] ?? null);
        $this->assertSame('Industrial E2E', $fresh->especificaciones['cambio_destino_depto'] ?? null);
        $this->assertSame('Lab B E2E', $fresh->especificaciones['cambio_destino_area'] ?? null);
    }

    public function test_fn16_asignacion_masiva_usa_mutator_para_id_receptor(): void
    {
        $eq = $this->crearEquipo(['estado' => EstadoInventario::Disponible->value]);

        CambioAsignacionService::aplicarAsignacion($eq, [
            'receptor_model' => $this->receptor,
            'nueva_area_id' => null,
            'depto_destino_id' => null,
            'nuevo_estado' => EstadoInventario::Asignado->value,
            'motivo' => 'Asignación a docente',
        ], true, $this->admin->id, EstadoInventario::Disponible->value);

        $fresh = $eq->fresh();
        $this->assertSame($this->receptor->id_receptor, $fresh->id_receptor);
        $this->assertSame(EstadoInventario::Asignado->value, $fresh->estado);
    }

    // =========================================================================
    // GRUPO 5: PAPELERA (FN-10, FN-11)
    // =========================================================================

    public function test_fn10_restaurar_bloquea_colision_unique_ip_y_mac(): void
    {
        $eqBorrado = $this->crearEquipo([
            'area_id' => null,
            'ip_address' => '192.168.50.10',
            'mac_address' => 'AA:BB:CC:DD:EE:10',
        ]);
        $eqBorrado->delete();

        // Otro equipo activo ocupa la misma IP
        $this->crearEquipo([
            'ip_address' => '192.168.50.10',
            'mac_address' => 'AA:BB:CC:DD:EE:99',
        ]);

        try {
            PapeleraService::restaurar('inventario', $eqBorrado->id_inventario);
            $this->fail('Debió bloquear restauración por colisión de IP.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('ip_address', $e->errors());
            $this->assertSoftDeleted('inventario', ['id_inventario' => $eqBorrado->id_inventario]);
        }

        // Probar colisión de MAC también
        $eqBorradoMac = $this->crearEquipo([
            'area_id' => null,
            'ip_address' => '192.168.50.20',
            'mac_address' => 'AA:BB:CC:DD:EE:20',
        ]);
        $eqBorradoMac->delete();
        $this->crearEquipo([
            'ip_address' => '192.168.50.21',
            'mac_address' => 'AA:BB:CC:DD:EE:20',
        ]);

        $this->expectException(ValidationException::class);
        PapeleraService::restaurar('inventario', $eqBorradoMac->id_inventario);
    }

    public function test_fn10_restaurar_bloquea_si_padre_esta_en_papelera(): void
    {
        $deptoTemp = Departamento::create(['nombre' => 'Depto Papelera E2E']);
        $areaTemp = Area::create(['nombre' => 'Area Papelera E2E', 'id_departamento' => $deptoTemp->id_departamento]);

        // Primero borrar el área, luego el departamento
        $areaTemp->delete();
        $deptoTemp->delete();

        // Intentar restaurar el área mientras su departamento sigue en Papelera debe bloquearse
        try {
            PapeleraService::restaurar('area', $areaTemp->id_area);
            $this->fail('Debió bloquear restaurar un área cuyo departamento está en Papelera.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('restaurar', $e->errors());
            $this->assertSoftDeleted('area', ['id_area' => $areaTemp->id_area]);
        }
    }

    public function test_fn10_restaurar_funciona_cuando_padre_activo_y_sin_colisiones(): void
    {
        $deptoTemp = Departamento::create(['nombre' => 'Depto Ok E2E']);
        $areaTemp = Area::create(['nombre' => 'Area Ok E2E', 'id_departamento' => $deptoTemp->id_departamento]);

        $areaTemp->delete();
        $deptoTemp->delete();

        // Restaurar en orden correcto: primero padre, luego hijo
        $this->assertTrue(PapeleraService::restaurar('departamento', $deptoTemp->id_departamento));
        $this->assertTrue(PapeleraService::restaurar('area', $areaTemp->id_area));
        $this->assertDatabaseHas('area', ['id_area' => $areaTemp->id_area, 'deleted_at' => null]);
    }

    public function test_fn11_auto_match_material_no_restaura_registros_de_papelera(): void
    {
        $marcaPapelera = MarcaMaterial::create(['nombre' => 'MarcaFantasmaE2E']);
        $marcaPapelera->delete();

        try {
            Inventario::create([
                'id_usuario' => $this->admin->id,
                'codigo' => 'E2E-AUTO-01',
                'num_serie' => 'SN-AUTO-01',
                'especificaciones' => ['marca' => 'MarcaFantasmaE2E', 'tipo_equipo' => 'Equipo de Cómputo'],
                'estado' => EstadoInventario::Disponible->value,
                'estado_registro' => 'Aprobado',
                'tipo_propiedad' => 'Propio',
                'fecha_registro' => now()->toDateString(),
            ]);
            $this->fail('autoMatchMaterial no debe restaurar silenciosamente una marca en Papelera.');
        } catch (ValidationException) {
            $this->assertSoftDeleted('marca_material', ['id_marca' => $marcaPapelera->id_marca]);
        }
    }

    // =========================================================================
    // GRUPO 6: UNIQUE Y FKS (FN-12, FN-18, FN-19)
    // =========================================================================

    public function test_fn12_safe_delete_protege_area_y_departamento_en_ubicacion_solicitada(): void
    {
        $deptoDestino = Departamento::create(['nombre' => 'Depto Destino Pendiente']);
        $areaDestino = Area::create(['nombre' => 'Area Destino Pendiente', 'id_departamento' => $deptoDestino->id_departamento]);
        $eq = $this->crearEquipo(['estado' => EstadoInventario::Asignado->value]);

        InventarioCambioAreaService::solicitarCambioArea(
            $eq,
            $deptoDestino->id_departamento,
            $areaDestino->id_area,
            null,
            null,
            'Cambio pendiente',
            $this->ssUser->id
        );

        $motivoArea = SafeDeleteService::verificar($areaDestino);
        $this->assertNotNull($motivoArea);
        $this->assertStringContainsString('solicitud(es) de cambio de área pendiente(s)', $motivoArea);

        $motivoDepto = SafeDeleteService::verificar($deptoDestino);
        $this->assertNotNull($motivoDepto);
    }

    public function test_fn12_receptor_nombre_refleja_cambio_de_nombre_en_bd(): void
    {
        $eq = $this->crearEquipo();
        $eq->id_receptor = $this->receptor->id_receptor;
        $specs = $eq->especificaciones ?? [];
        $specs['receptor_nombre'] = 'Nombre Viejo Cacheado';
        $eq->especificaciones = $specs;
        $eq->save();

        // Actualizar nombre real del receptor en BD
        $this->receptor->update(['nombre' => 'Carlos Alberto']);

        $fresh = $eq->fresh();
        $this->assertStringContainsString('Carlos Alberto', (string) $fresh->receptor_nombre);
    }

    public function test_fn18_area_permite_mismo_nombre_en_distinto_departamento_y_bloquea_en_mismo(): void
    {
        Area::create(['nombre' => 'Coordinación', 'id_departamento' => $this->depto->id_departamento]);

        // Mismo nombre en OTRO departamento: PERMITIDO
        $errOtroDepto = SigemUniqueValidator::validarCatalogoUnico(
            Area::class,
            'nombre',
            'Coordinación',
            'un área',
            null,
            ['id_departamento' => $this->depto2->id_departamento]
        );
        $this->assertNull($errOtroDepto);

        // Mismo nombre en MISMO departamento: BLOQUEADO
        $errMismoDepto = SigemUniqueValidator::validarCatalogoUnico(
            Area::class,
            'nombre',
            'Coordinación',
            'un área',
            null,
            ['id_departamento' => $this->depto->id_departamento]
        );
        $this->assertNotNull($errMismoDepto);

        // Validación en Livewire CreateArea
        Livewire::test(CreateArea::class)
            ->fillForm([
                'nombre' => 'Coordinación',
                'id_departamento' => $this->depto2->id_departamento,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        Livewire::test(CreateArea::class)
            ->fillForm([
                'nombre' => 'Coordinación',
                'id_departamento' => $this->depto->id_departamento,
            ])
            ->call('create')
            ->assertHasFormErrors(['nombre']);
    }

    public function test_fn18_receptor_valida_email_y_num_control_unicos(): void
    {
        // Email duplicado bloqueado
        Livewire::test(CreateReceptor::class)
            ->fillForm([
                'nombre' => 'Luis',
                'apellido_paterno' => 'Ramírez',
                'apellido_materno' => 'Soto',
                'id_area' => $this->area->id_area,
                'email' => 'carlos.e2e@veracruz.tecnm.mx',
                'num_control' => 'E2E-2002',
            ])
            ->call('create')
            ->assertHasFormErrors(['email']);

        // num_control duplicado bloqueado
        Livewire::test(CreateReceptor::class)
            ->fillForm([
                'nombre' => 'Ana',
                'apellido_paterno' => 'Torres',
                'apellido_materno' => 'Luna',
                'id_area' => $this->area->id_area,
                'email' => 'ana.e2e@veracruz.tecnm.mx',
                'num_control' => 'E2E-1001',
            ])
            ->call('create')
            ->assertHasFormErrors(['num_control']);
    }

    public function test_fn18_ip_y_mac_en_edit_form_tabs_incluyen_papelera_sin_where_null(): void
    {
        $src = file_get_contents(app_path('Filament/Resources/InventarioResource/Schemas/EditFormTabs.php'));
        $this->assertNotFalse($src);
        $this->assertStringNotContainsString("column: 'ip_address',\n                                    ignoreRecord: true,\n                                    modifyRuleUsing", $src);
        $this->assertStringNotContainsString("column: 'mac_address',\n                                    ignoreRecord: true,\n                                    modifyRuleUsing", $src);
    }

    public function test_fn19_resolver_salon_no_duplica_salon_en_papelera(): void
    {
        $salonPapelera = Salon::create(['nombre' => 'AULA-TRASH', 'area_id' => $this->area2->id_area]);
        $salonPapelera->delete();

        $eq = $this->crearEquipo(['estado' => EstadoInventario::Disponible->value]);

        try {
            InventarioCambioAreaService::cambiarAreaDirecto(
                $eq,
                $this->depto2->id_departamento,
                $this->area2->id_area,
                'AULA-TRASH',
                null,
                'Mover a salón borrado',
                $this->admin->id
            );
            $this->fail('Debió bloquear crear/duplicar un salón que existe en Papelera.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('aula', $e->errors());
            $this->assertSame(1, Salon::withTrashed()->where('nombre', 'AULA-TRASH')->where('area_id', $this->area2->id_area)->count());
        }
    }

    // =========================================================================
    // GRUPO 7: RENTAS Y PDFS (FN-14, FN-15, FN-17)
    // =========================================================================

    public function test_fn14_devolver_a_proveedor_valida_tipo_propiedad_rentado(): void
    {
        $eqPropio = $this->crearEquipo(['tipo_propiedad' => 'Propio']);

        try {
            CambioEstadoService::devolverAProveedor($eqPropio, ['motivo_devolucion' => 'Prueba'], $this->admin->id);
            $this->fail('Debió bloquear devolver a proveedor un equipo Propio.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('estado', $e->errors());
        }

        // Equipo Rentado sí procede
        $eqRentado = $this->crearEquipo([
            'tipo_propiedad' => 'Rentado',
            'id_proveedor' => $this->proveedor->id_proveedor,
        ]);
        CambioEstadoService::devolverAProveedor($eqRentado, ['motivo_devolucion' => 'Fin de contrato'], $this->admin->id);
        $this->assertSame(EstadoInventario::DevueltoAProveedor->value, $eqRentado->fresh()->estado);
    }

    public function test_fn14_editar_equipo_bloquea_devuelto_a_proveedor_para_propio(): void
    {
        $eqPropio = $this->crearEquipo(['tipo_propiedad' => 'Propio']);

        $this->expectException(ValidationException::class);
        EditarEquipoAction::guardarCambiosEquipo($eqPropio, [
            'estado' => EstadoInventario::DevueltoAProveedor->value,
        ]);
    }

    public function test_fn14_create_form_schema_filtra_proveedores_activos(): void
    {
        $src = file_get_contents(app_path('Filament/Resources/InventarioResource/Schemas/CreateFormSchema.php'));
        $this->assertNotFalse($src);
        $this->assertStringContainsString("Proveedor::where('activo', true)", $src);
    }

    public function test_fn15_renta_externa_no_descuenta_stock_derivado(): void
    {
        $this->crearEquipo();
        $this->crearEquipo(); // 2 disponibles

        $sol = $this->crearSolicitudConDetalle(TipoSolicitud::RentaExterna->value, 1);
        SolicitudAcciones::autorizar($sol, $this->admin->id);

        $this->assertSame(2, $this->material->calcularStockActual());
    }

    public function test_fn17_acta_entrega_bloquea_solicitud_pendiente_o_rechazada(): void
    {
        $solPend = $this->crearSolicitudConDetalle(TipoSolicitud::AsignacionPermanente->value, 1, 'Pendiente');
        $solRech = $this->crearSolicitudConDetalle(TipoSolicitud::AsignacionPermanente->value, 1, 'Rechazado');

        $this->assertFalse(SolicitudAcciones::puedeDescargarActaEntrega($solPend));
        $this->assertFalse(SolicitudAcciones::puedeDescargarActaEntrega($solRech));

        try {
            PdfActaGenerator::datosActaEntrega($solPend);
            $this->fail('Debió bloquear generar Acta de Entrega en estado Pendiente.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Autorizadas o Completadas', $e->getMessage());
        }

        $this->expectException(\RuntimeException::class);
        PdfActaGenerator::datosActaEntrega($solRech);
    }

    public function test_fn17_acta_entrega_usa_autorizado_por_como_firmante(): void
    {
        $otroAdmin = User::factory()->create([
            'name' => 'Jefe Autorizador Real',
            'email' => 'jefe.autoriza@tecnm.edu.mx',
            'activo' => true,
            'tipo_usuario' => 'Administrador',
        ]);
        $otroAdmin->assignRole(RoleEnum::ADMIN->value);

        $this->crearEquipo();
        $sol = $this->crearSolicitudConDetalle(TipoSolicitud::AsignacionPermanente->value, 1);
        SolicitudAcciones::autorizar($sol, $otroAdmin->id);

        // Aunque otro usuario (ssUser o admin) genere el PDF, el firmante debe ser autorizadoPor
        $this->actingAs($this->admin);
        $datos = PdfActaGenerator::datosActaEntrega($sol->fresh());
        $this->assertStringContainsString('Jefe Autorizador Real', $datos['nombreEntrega']);
    }

    public function test_fn17_cambio_area_pdf_excluye_dados_de_baja_y_lista_verificacion_bloquea_cancelado(): void
    {
        $eqActivo = $this->crearEquipo(['estacion' => 'EST-E2E-1', 'estado' => EstadoInventario::Asignado->value]);
        $eqBaja = $this->crearEquipo(['estacion' => 'EST-E2E-1', 'estado' => EstadoInventario::DadoDeBaja->value]);

        $datosCambio = PdfCambioAreaGenerator::datosCambioArea($eqActivo);
        $idsEstacion = $datosCambio['equipos']->pluck('id_inventario')->all();

        $this->assertContains($eqActivo->id_inventario, $idsEstacion);
        $this->assertNotContains($eqBaja->id_inventario, $idsEstacion);

        // Lista de verificación bloquea mantenimiento cancelado
        $mantCanc = Mantenimiento::create([
            'id_inventario' => $eqActivo->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Personal Técnico',
            'nombre_tecnico' => 'Téc',
            'descripcion_falla' => 'Falla cancelada',
            'fecha_solicitud' => now(),
            'estado' => EstadoMantenimiento::Cancelado->value,
        ]);

        $this->expectException(\RuntimeException::class);
        PdfFormatoGenerator::datosListaVerificacion($mantCanc);
    }
}
