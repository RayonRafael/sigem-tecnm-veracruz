<?php

namespace Tests\Feature;

use App\Enums\EstadoInventario;
use App\Enums\EstadoMantenimiento;
use App\Enums\RoleEnum;
use App\Enums\TipoSolicitud;
use App\Filament\Resources\MantenimientoResource\Pages\ListMantenimientos as AdminListMantenimientos;
use App\Filament\Resources\MantenimientoResource\Schemas\MantenimientoFormSchema;
use App\Filament\Resources\SolicitudResource\Pages\ListSolicituds as AdminListSolicituds;
use App\Filament\Resources\SolicitudResource\Schemas\SolicitudFormSchema;
use App\Filament\ServicioSocial\Resources\MantenimientoResource\Pages\ListMantenimientos as SSListMantenimientos;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\DetalleSolicitud;
use App\Models\Inventario;
use App\Models\Mantenimiento;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Receptor;
use App\Models\Salon;
use App\Models\Solicitud;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class FormulariosSolicitudMantenimientoTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $ssUser;

    protected Departamento $depto;

    protected Area $area;

    protected Salon $salon;

    protected Receptor $receptor;

    protected TipoMaterial $tipoMat;

    protected MarcaMaterial $marca;

    protected UnidadMedida $unidad;

    protected Material $materialConStock;

    protected Material $materialSinStock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create([
            'name' => 'Admin Formularios',
            'email' => 'admin.forms@tecnm.edu.mx',
            'password' => Hash::make('secret123'),
            'tipo_usuario' => RoleEnum::ADMIN->value,
            'activo' => true,
        ]);
        $this->admin->assignRole(RoleEnum::ADMIN->value);

        $this->ssUser = User::factory()->create([
            'name' => 'Alumno SS',
            'email' => 'ss.forms@tecnm.edu.mx',
            'password' => Hash::make('secret123'),
            'tipo_usuario' => RoleEnum::SERVICIO_TIPO->value,
            'activo' => true,
        ]);
        $this->ssUser->assignRole(RoleEnum::SERVICIO_SOCIAL->value);

        $this->depto = Departamento::create(['nombre' => 'Depto Sistemas']);
        $this->area = Area::create(['nombre' => 'Lab Redes', 'id_departamento' => $this->depto->id_departamento]);
        $this->salon = Salon::create(['nombre' => 'Aula 204', 'area_id' => $this->area->id_area]);
        $this->receptor = Receptor::create([
            'nombre' => 'Laura',
            'apellido_paterno' => 'Martínez',
            'tipo' => 'Docente',
            'id_area' => $this->area->id_area,
        ]);

        $this->tipoMat = TipoMaterial::create(['nombre' => 'Conectividad']);
        $this->marca = MarcaMaterial::create(['nombre' => 'Steren']);
        $this->unidad = UnidadMedida::create(['nombre' => 'Rollo']);

        $this->materialConStock = Material::create([
            'nombre' => 'Cable UTP Cat6',
            'id_tipodematerial' => $this->tipoMat->id_tipodematerial,
            'id_marca' => $this->marca->id_marca,
            'id_unidad' => $this->unidad->id_unidad,
            'stock_minimo' => 1,
        ]);

        $this->materialSinStock = Material::create([
            'nombre' => 'Pasta Térmica Agotada',
            'id_tipodematerial' => $this->tipoMat->id_tipodematerial,
            'id_marca' => $this->marca->id_marca,
            'id_unidad' => $this->unidad->id_unidad,
            'stock_minimo' => 2,
        ]);

        // 2 piezas disponibles para materialConStock
        for ($i = 1; $i <= 2; $i++) {
            $this->crearEquipo([
                'codigo' => "STEREN-UTPCAT6-00{$i}",
                'num_serie' => "SN-UTP-00{$i}",
                'id_producto' => $this->materialConStock->id_producto,
                'estado' => EstadoInventario::Disponible->value,
                'area_id' => null,
                'departamento_id' => null,
            ]);
        }

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->admin);
    }

    private function crearEquipo(array $attrs = []): Inventario
    {
        return Inventario::create(array_merge([
            'codigo' => 'DELL-OPTIPLEX-7010-' . random_int(100, 999),
            'num_serie' => 'SN-' . strtoupper(uniqid()),
            'modelo' => 'OptiPlex 7010',
            'id_producto' => $this->materialConStock->id_producto,
            'id_usuario' => $this->admin->id,
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
            'salon_id' => $this->salon->id,
            'estado' => EstadoInventario::Asignado->value,
            'estado_registro' => 'Aprobado',
            'tipo_propiedad' => 'Propio',
            'fecha_registro' => '2026-06-10',
        ], $attrs));
    }

    // =========================================================================
    // SOLICITUDES (BLOQUES 1, 2, 3, 6)
    // =========================================================================

    public function test_tipos_solicitud_enum_y_tarjetas_coinciden_con_bd(): void
    {
        $this->assertSame(
            ['Asignacion Permanente', 'Asignacion Temporal', 'Renta Externa'],
            TipoSolicitud::values()
        );
        $this->assertSame('Asignación Permanente', TipoSolicitud::AsignacionPermanente->label());
        $this->assertSame('📦', TipoSolicitud::AsignacionPermanente->icono());

        $html = view('filament.forms.components.tipo-solicitud-cards', [
            'getStatePath' => fn () => 'data.tipo_movimiento',
        ])->render();

        $this->assertStringContainsString('Asignación Permanente', $html);
        $this->assertStringContainsString('Asignación Temporal', $html);
        $this->assertStringContainsString('Renta Externa', $html);
        $this->assertStringContainsString('role="radiogroup"', $html);
        $this->assertStringContainsString('@keydown.enter.prevent', $html);
    }

    public function test_receptor_es_obligatorio_en_crear_solicitud(): void
    {
        Livewire::test(AdminListSolicituds::class)
            ->callAction('create', [
                'tipo_movimiento' => TipoSolicitud::AsignacionTemporal->value,
                'fecha_solicitud' => now()->toDateString(),
                'id_receptor' => null,
                'id_producto' => $this->materialConStock->id_producto,
                'cantidad' => 1,
            ])
            ->assertHasActionErrors(['id_receptor' => 'required']);

        $this->assertSame(0, Solicitud::count());
    }

    public function test_cantidad_minimo_uno_y_stock_insuficiente_bloquean_salida(): void
    {
        // Cantidad = 0 falla validación
        Livewire::test(AdminListSolicituds::class)
            ->callAction('create', [
                'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
                'fecha_solicitud' => now()->toDateString(),
                'id_receptor' => $this->receptor->id_receptor,
                'id_producto' => $this->materialConStock->id_producto,
                'cantidad' => 0,
            ])
            ->assertHasActionErrors(['cantidad']);

        // Material sin stock (0 disponibles) bloqueado en Asignacion Permanente
        Livewire::test(AdminListSolicituds::class)
            ->callAction('create', [
                'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
                'fecha_solicitud' => now()->toDateString(),
                'id_receptor' => $this->receptor->id_receptor,
                'id_producto' => $this->materialSinStock->id_producto,
                'cantidad' => 1,
            ])
            ->assertHasActionErrors(['id_producto']);

        // Material con 2 disponibles pidiendo 3 → bloqueado
        Livewire::test(AdminListSolicituds::class)
            ->callAction('create', [
                'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
                'fecha_solicitud' => now()->toDateString(),
                'id_receptor' => $this->receptor->id_receptor,
                'id_producto' => $this->materialConStock->id_producto,
                'cantidad' => 3,
            ])
            ->assertHasActionErrors(['id_producto']);

        // Material con 2 disponibles pidiendo 2 → éxito y guarda cantidad = 2
        Livewire::test(AdminListSolicituds::class)
            ->callAction('create', [
                'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
                'fecha_solicitud' => now()->toDateString(),
                'id_receptor' => $this->receptor->id_receptor,
                'id_producto' => $this->materialConStock->id_producto,
                'cantidad' => 2,
                'observaciones' => 'Entrega de 2 rollos',
            ])
            ->assertHasNoActionErrors();

        $sol = Solicitud::latest('id_solicitud')->first();
        $this->assertNotNull($sol);
        $this->assertSame('Asignacion Permanente', $sol->tipo_movimiento);
        $this->assertSame(2, $sol->detalles()->first()?->cantidad);
    }

    public function test_selector_material_filtra_por_stock_en_salida_y_busca_por_marca_y_tipo(): void
    {
        // Por defecto (Asignacion Permanente) excluye material sin stock
        $opcionesSalida = SolicitudFormSchema::buscarMateriales('');
        $this->assertArrayHasKey($this->materialConStock->id_producto, $opcionesSalida);
        $this->assertArrayNotHasKey($this->materialSinStock->id_producto, $opcionesSalida);
        $this->assertStringContainsString('Cable UTP Cat6 · Steren · Disponible: 2', $opcionesSalida[$this->materialConStock->id_producto]);

        // Búsqueda por marca y por tipo de material
        $porMarca = SolicitudFormSchema::buscarMateriales('Steren');
        $this->assertArrayHasKey($this->materialConStock->id_producto, $porMarca);

        $porTipo = SolicitudFormSchema::buscarMateriales('Conectividad');
        $this->assertArrayHasKey($this->materialConStock->id_producto, $porTipo);
    }

    public function test_preview_material_muestra_datos_y_stock(): void
    {
        $material = Material::withStockDerivado()->with(['marca', 'tipo', 'unidad'])->find($this->materialConStock->id_producto);
        $html = view('filament.forms.components.material-preview', ['material' => $material])->render();

        $this->assertStringContainsString('Cable UTP Cat6', $html);
        $this->assertStringContainsString('Steren', $html);
        $this->assertStringContainsString('Conectividad', $html);
        $this->assertStringContainsString('Disponible: 2 Rollo', $html);
    }

    public function test_create_option_material_no_restaura_catalogos_de_papelera(): void
    {
        $marcaBorrada = MarcaMaterial::create(['nombre' => 'Marca Borrada En Papelera']);
        $marcaBorrada->delete();

        // Verificar que la regla LOG-9 en SolicitudFormSchema no usa withTrashed()->restore()
        $codigoSchema = file_get_contents(app_path('Filament/Resources/SolicitudResource/Schemas/SolicitudFormSchema.php'));
        $this->assertNotFalse($codigoSchema);
        $this->assertStringNotContainsString('withTrashed()->first()', $codigoSchema);
        $this->assertStringNotContainsString('->restore()', $codigoSchema);
        $this->assertSoftDeleted('marca_material', ['id_marca' => $marcaBorrada->id_marca]);
    }

    public function test_creacion_solicitud_y_detalle_es_atomica_en_transaccion(): void
    {
        // Verificar que ListSolicituds y CreateSolicitud envuelven la creación en DB::transaction
        $listSrc = file_get_contents(app_path('Filament/Resources/SolicitudResource/Pages/ListSolicituds.php'));
        $createSrc = file_get_contents(app_path('Filament/Resources/SolicitudResource/Pages/CreateSolicitud.php'));
        $this->assertStringContainsString('DB::transaction', (string) $listSrc);
        $this->assertStringContainsString('DB::transaction', (string) $createSrc);

        // Si DetalleSolicitud falla por FK inválida dentro de la transacción, Solicitud hace rollback
        try {
            DB::transaction(function (): void {
                $sol = Solicitud::create([
                    'fecha_solicitud' => now(),
                    'id_usuario' => $this->admin->id,
                    'id_receptor' => $this->receptor->id_receptor,
                    'tipo_movimiento' => TipoSolicitud::AsignacionTemporal->value,
                    'estado' => 'Pendiente',
                ]);

                DetalleSolicitud::create([
                    'id_solicitud' => $sol->id_solicitud,
                    'id_producto' => 999999,
                    'cantidad' => 1,
                ]);
            });
            $this->fail('Se esperaba excepción de llave foránea.');
        } catch (\Throwable) {
            // Rollback esperado
        }

        $this->assertSame(0, Solicitud::count());
    }

    // =========================================================================
    // MANTENIMIENTO (BLOQUES 4, 5, 6)
    // =========================================================================

    public function test_equipo_dado_de_baja_no_puede_recibir_mantenimiento(): void
    {
        $equipoBaja = $this->crearEquipo([
            'codigo' => 'EQ-BAJA-001',
            'estado' => EstadoInventario::DadoDeBaja->value,
        ]);

        Livewire::test(AdminListMantenimientos::class)
            ->callAction('create', [
                'id_inventario' => $equipoBaja->id_inventario,
                'tipo_mantenimiento' => 'Correctivo',
                'nombre_tecnico' => 'Técnico Admin',
                'descripcion_falla' => 'Intento de reporte sobre equipo dado de baja',
            ])
            ->assertHasActionErrors(['id_inventario']);

        $this->assertSame(0, Mantenimiento::count());
    }

    public function test_equipo_con_mantenimiento_activo_no_puede_tener_doble_reporte(): void
    {
        $equipo = $this->crearEquipo(['codigo' => 'EQ-UNICO-001']);

        // Primer reporte: éxito
        Livewire::test(AdminListMantenimientos::class)
            ->callAction('create', [
                'id_inventario' => $equipo->id_inventario,
                'tipo_mantenimiento' => 'Correctivo',
                'nombre_tecnico' => 'Técnico Admin',
                'descripcion_falla' => 'Fuente de poder quemada en laboratorio',
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(1, Mantenimiento::count());

        // Segundo reporte sobre el mismo equipo (ya tiene Pendiente Revision Admin): BLOQUEADO inmediatamente
        Livewire::test(AdminListMantenimientos::class)
            ->callAction('create', [
                'id_inventario' => $equipo->id_inventario,
                'tipo_mantenimiento' => 'Preventivo',
                'nombre_tecnico' => 'Otro Técnico',
                'descripcion_falla' => 'Segundo reporte duplicado que debe bloquearse',
            ])
            ->assertHasActionErrors(['id_inventario']);

        $this->assertSame(1, Mantenimiento::count());
    }

    public function test_selector_equipo_excluye_no_elegibles_y_busca_por_serie_y_area(): void
    {
        $elegible = $this->crearEquipo([
            'codigo' => 'DELL-OPTIPLEX-7010-PRO-001',
            'num_serie' => 'SERIE-UNICA-9988',
            'estado' => EstadoInventario::Asignado->value,
        ]);
        $baja = $this->crearEquipo(['codigo' => 'EQ-BAJA-SEL', 'estado' => EstadoInventario::DadoDeBaja->value]);
        $enMant = $this->crearEquipo(['codigo' => 'EQ-ENMANT-SEL', 'estado' => EstadoInventario::EnMantenimiento->value]);
        $pendienteReg = $this->crearEquipo(['codigo' => 'EQ-PEND-SEL', 'estado_registro' => 'Pendiente']);
        $conReporte = $this->crearEquipo(['codigo' => 'EQ-CONREP-SEL', 'estado' => EstadoInventario::Disponible->value]);

        Mantenimiento::create([
            'id_inventario' => $conReporte->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_servicio' => 'Personal Técnico',
            'tipo_mantenimiento' => 'Correctivo',
            'nombre_tecnico' => 'Tech',
            'descripcion_falla' => 'Reporte pendiente bloqueante',
            'fecha_solicitud' => now(),
            'estado' => EstadoMantenimiento::PendienteRevisionAdmin->value,
        ]);

        $todos = MantenimientoFormSchema::buscarEquiposElegibles('');
        $this->assertArrayHasKey($elegible->id_inventario, $todos);
        $this->assertArrayNotHasKey($baja->id_inventario, $todos);
        $this->assertArrayNotHasKey($enMant->id_inventario, $todos);
        $this->assertArrayNotHasKey($pendienteReg->id_inventario, $todos);
        $this->assertArrayNotHasKey($conReporte->id_inventario, $todos);

        // Formato corto: primeras 3 partes del código + material + área
        $this->assertSame('DELL-OPTIPLEX-7010 · Cable UTP Cat6 (Lab Redes)', $todos[$elegible->id_inventario]);

        // Búsqueda por número de serie y por área
        $porSerie = MantenimientoFormSchema::buscarEquiposElegibles('SERIE-UNICA-9988');
        $this->assertArrayHasKey($elegible->id_inventario, $porSerie);

        $porArea = MantenimientoFormSchema::buscarEquiposElegibles('Lab Redes');
        $this->assertArrayHasKey($elegible->id_inventario, $porArea);
    }

    public function test_preview_equipo_muestra_datos_completos(): void
    {
        $equipo = $this->crearEquipo([
            'codigo' => 'HP-ELITEDESK-800',
            'num_serie' => 'SN-HP-800',
            'modelo' => 'EliteDesk 800 G6',
        ]);
        $equipo->load(['material.marca', 'area', 'salon']);

        $html = view('filament.forms.components.equipo-preview', ['inventario' => $equipo])->render();
        $this->assertStringContainsString('HP-ELITEDESK-800', $html);
        $this->assertStringContainsString('SN-HP-800', $html);
        $this->assertStringContainsString('EliteDesk 800 G6', $html);
        $this->assertStringContainsString('Lab Redes', $html);
        $this->assertStringContainsString('Aula 204', $html);
    }

    public function test_completar_mantenimiento_restaura_asignado_si_tiene_area_y_disponible_si_no(): void
    {
        // 1. Equipo CON área asignada → al completar vuelve a 'Asignado'
        $eqConArea = $this->crearEquipo([
            'codigo' => 'EQ-AREA-COMP-01',
            'area_id' => $this->area->id_area,
            'estado' => EstadoInventario::EnMantenimiento->value,
        ]);
        $mantConArea = Mantenimiento::create([
            'id_inventario' => $eqConArea->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_servicio' => 'Personal Técnico',
            'tipo_mantenimiento' => 'Correctivo',
            'nombre_tecnico' => 'Tech',
            'descripcion_falla' => 'Falla en disco duro del laboratorio',
            'fecha_solicitud' => now(),
            'estado' => EstadoMantenimiento::EnProceso->value,
        ]);

        $mantConArea->update(['estado' => EstadoMantenimiento::Completado->value, 'fecha_fin' => now()]);
        $this->assertSame(EstadoInventario::Asignado->value, $eqConArea->fresh()->estado);

        // 2. Equipo SIN área asignada → al completar vuelve a 'Disponible'
        $eqSinArea = $this->crearEquipo([
            'codigo' => 'EQ-LIBRE-COMP-02',
            'departamento_id' => null,
            'area_id' => null,
            'salon_id' => null,
            'estado' => EstadoInventario::EnMantenimiento->value,
        ]);
        $mantSinArea = Mantenimiento::create([
            'id_inventario' => $eqSinArea->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_servicio' => 'Personal Técnico',
            'tipo_mantenimiento' => 'Preventivo',
            'nombre_tecnico' => 'Tech',
            'descripcion_falla' => 'Limpieza preventiva en almacén general',
            'fecha_solicitud' => now(),
            'estado' => EstadoMantenimiento::EnProceso->value,
        ]);

        $mantSinArea->update(['estado' => EstadoMantenimiento::Completado->value, 'fecha_fin' => now()]);
        $this->assertSame(EstadoInventario::Disponible->value, $eqSinArea->fresh()->estado);
    }

    public function test_tipo_servicio_y_num_control_tecnico_son_condicionales_segun_rol(): void
    {
        // Admin: num_control_tecnico es OPCIONAL y tipo_servicio = 'Personal Técnico'
        $eqAdmin = $this->crearEquipo(['codigo' => 'EQ-ROL-ADM-01']);
        Livewire::test(AdminListMantenimientos::class)
            ->callAction('create', [
                'id_inventario' => $eqAdmin->id_inventario,
                'tipo_mantenimiento' => 'Correctivo',
                'nombre_tecnico' => 'Ing. Admin',
                'num_control_tecnico' => null,
                'descripcion_falla' => 'Tarjeta madre dañada sin señal de video',
            ])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('mantenimiento', [
            'id_inventario' => $eqAdmin->id_inventario,
            'tipo_servicio' => 'Personal Técnico',
        ]);

        // Servicio Social: num_control_tecnico es OBLIGATORIO y tipo_servicio = 'Servicio Social'
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));
        $this->actingAs($this->ssUser);
        $eqSS = $this->crearEquipo(['codigo' => 'EQ-ROL-SS-01']);

        Livewire::test(SSListMantenimientos::class)
            ->callAction('create', [
                'id_inventario' => $eqSS->id_inventario,
                'tipo_mantenimiento' => 'Preventivo',
                'nombre_tecnico' => 'Alumno SS',
                'num_control_tecnico' => '',
                'descripcion_falla' => 'Limpieza general y cambio de pasta térmica',
            ])
            ->assertHasActionErrors(['num_control_tecnico']);

        // Con formato inválido (espacios/símbolos) falla regex
        Livewire::test(SSListMantenimientos::class)
            ->callAction('create', [
                'id_inventario' => $eqSS->id_inventario,
                'tipo_mantenimiento' => 'Preventivo',
                'nombre_tecnico' => 'Alumno SS',
                'num_control_tecnico' => '2024 @#$',
                'descripcion_falla' => 'Limpieza general y cambio de pasta térmica',
            ])
            ->assertHasActionErrors(['num_control_tecnico']);

        // Con formato válido guarda 'Servicio Social'
        Livewire::test(SSListMantenimientos::class)
            ->callAction('create', [
                'id_inventario' => $eqSS->id_inventario,
                'tipo_mantenimiento' => 'Preventivo',
                'nombre_tecnico' => 'Alumno SS',
                'num_control_tecnico' => '21020099',
                'descripcion_falla' => 'Limpieza general y cambio de pasta térmica',
            ])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('mantenimiento', [
            'id_inventario' => $eqSS->id_inventario,
            'tipo_servicio' => 'Servicio Social',
            'num_control_tecnico' => '21020099',
        ]);
    }

    public function test_id_inventario_se_bloquea_al_editar_mantenimiento_en_proceso_y_descripcion_min_10(): void
    {
        $eq1 = $this->crearEquipo(['codigo' => 'EQ-EDIT-LOCK-01']);
        $eq2 = $this->crearEquipo(['codigo' => 'EQ-EDIT-LOCK-02']);

        // Descripción menor a 10 caracteres falla validación
        Livewire::test(AdminListMantenimientos::class)
            ->callAction('create', [
                'id_inventario' => $eq1->id_inventario,
                'tipo_mantenimiento' => 'Correctivo',
                'nombre_tecnico' => 'Técnico',
                'descripcion_falla' => 'Corta',
            ])
            ->assertHasActionErrors(['descripcion_falla']);

        // Mantenimiento en proceso: intentar cambiar id_inventario mantiene el original
        $mantEnProceso = Mantenimiento::create([
            'id_inventario' => $eq1->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_servicio' => 'Personal Técnico',
            'tipo_mantenimiento' => 'Correctivo',
            'nombre_tecnico' => 'Técnico',
            'descripcion_falla' => 'Falla en proceso que no debe cambiar de equipo',
            'fecha_solicitud' => now(),
            'estado' => EstadoMantenimiento::EnProceso->value,
        ]);

        Livewire::test(AdminListMantenimientos::class)
            ->callTableAction('edit', $mantEnProceso, [
                'id_inventario' => $eq2->id_inventario,
                'tipo_mantenimiento' => 'Correctivo',
                'nombre_tecnico' => 'Técnico Actualizado',
                'descripcion_falla' => 'Descripción actualizada manteniendo el equipo original',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame($eq1->id_inventario, $mantEnProceso->fresh()->id_inventario);
        $this->assertSame('Técnico Actualizado', $mantEnProceso->fresh()->nombre_tecnico);
    }
}
