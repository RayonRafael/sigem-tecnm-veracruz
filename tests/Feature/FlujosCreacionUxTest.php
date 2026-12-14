<?php

namespace Tests\Feature;

use App\Enums\EstadoInventario;
use App\Enums\EstadoMantenimiento;
use App\Enums\RoleEnum;
use App\Enums\TipoSolicitud;
use App\Filament\Pages\Dashboard as AdminDashboard;
use App\Filament\Resources\InventarioResource;
use App\Filament\Resources\InventarioResource\Actions\EditarEquipoAction;
use App\Filament\Resources\InventarioResource\Schemas\CreateFormSchema;
use App\Filament\Resources\InventarioResource\Schemas\InfolistSchema;
use App\Filament\Resources\SolicitudResource\Pages\ListSolicituds as AdminListSolicituds;
use App\Filament\Resources\SolicitudResource\Schemas\SolicitudFormSchema;
use App\Filament\Resources\SolicitudResource\Schemas\SolicitudInfolistSchema;
use App\Filament\ServicioSocial\Pages\Dashboard as SSDashboard;
use App\Livewire\CommandPalette;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\DetalleSolicitud;
use App\Models\Inventario;
use App\Models\Mantenimiento;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Proveedor;
use App\Models\Receptor;
use App\Models\Solicitud;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Filament\Forms\ComponentContainer;
use Filament\Forms\Components\Section;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class FlujosCreacionUxTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $ssUser;

    protected Departamento $depto;

    protected Area $area;

    protected Receptor $receptor;

    protected Proveedor $proveedor;

    protected Material $materialConStock;

    protected Material $materialSinStock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create([
            'name' => 'Admin UX Flujos',
            'email' => 'admin.uxflujos@tecnm.edu.mx',
            'password' => Hash::make('secret123'),
            'tipo_usuario' => RoleEnum::ADMIN->value,
            'activo' => true,
        ]);
        $this->admin->assignRole(RoleEnum::ADMIN->value);

        $this->ssUser = User::factory()->create([
            'name' => 'Alumno UX Flujos',
            'email' => 'ss.uxflujos@tecnm.edu.mx',
            'password' => Hash::make('secret123'),
            'tipo_usuario' => RoleEnum::SERVICIO_TIPO->value,
            'activo' => true,
        ]);
        $this->ssUser->assignRole(RoleEnum::SERVICIO_SOCIAL->value);

        $this->depto = Departamento::create(['nombre' => 'Depto Sistemas UX']);
        $this->area = Area::create(['nombre' => 'Lab Redes UX', 'id_departamento' => $this->depto->id_departamento]);
        $this->receptor = Receptor::create([
            'nombre' => 'Carlos',
            'apellido_paterno' => 'Ramírez',
            'apellido_materno' => 'Soto',
            'id_area' => $this->area->id_area,
        ]);
        $this->proveedor = Proveedor::create([
            'nombre_empresa' => 'TecProveedores SA',
            'activo' => true,
        ]);

        $marca = MarcaMaterial::create(['nombre' => 'Dell']);
        $tipo = TipoMaterial::create(['nombre' => 'Periférico', 'familia' => 'General']);
        $unidad = UnidadMedida::create(['nombre' => 'Pieza', 'abreviatura' => 'pza']);

        $this->materialConStock = Material::create([
            'nombre' => 'Cable HDMI 2m',
            'id_marca' => $marca->id_marca,
            'id_tipodematerial' => $tipo->id_tipodematerial,
            'id_unidad' => $unidad->id_unidad,
            'stock_minimo' => 1,
            'requiere_control_individual' => 0,
        ]);

        $this->materialSinStock = Material::create([
            'nombre' => 'Adaptador Sin Stock',
            'id_marca' => $marca->id_marca,
            'id_tipodematerial' => $tipo->id_tipodematerial,
            'id_unidad' => $unidad->id_unidad,
            'stock_minimo' => 1,
            'requiere_control_individual' => 0,
        ]);

        for ($i = 1; $i <= 2; $i++) {
            Inventario::create([
                'codigo' => "HDMI-UX-00{$i}",
                'num_serie' => "SN-HDMI-UX-00{$i}",
                'id_producto' => $this->materialConStock->id_producto,
                'id_usuario' => $this->admin->id,
                'estado' => EstadoInventario::Disponible->value,
                'estado_registro' => 'Aprobado',
                'tipo_propiedad' => 'Propio',
                'fecha_registro' => now(),
            ]);
        }

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->admin);
    }

    // =========================================================================
    // BLOQUE 1: Receptor persiste en FK y se muestra en Ver detalle / Editar
    // =========================================================================

    public function test_b1_id_receptor_se_guarda_en_columna_inventario_al_crear_equipo(): void
    {
        $equipo = InventarioResource::registrarMultiplesEquipos([
            'tipo_equipo' => 'lap',
            'num_serie' => 'SN-REC-FK-001',
            'modelo' => 'Latitude 5430',
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
            'id_receptor' => $this->receptor->id_receptor,
            'fecha_registro' => now()->toDateString(),
            'especificaciones' => ['marca' => 'Dell'],
        ]);

        $equipo->refresh();
        $this->assertSame($this->receptor->id_receptor, (int) $equipo->id_receptor);
        $this->assertSame($this->receptor->id_receptor, (int) ($equipo->especificaciones['id_receptor'] ?? 0));
    }

    public function test_b1_ver_detalle_de_equipo_muestra_receptor_y_editar_lo_hidrata(): void
    {
        $equipo = InventarioResource::registrarMultiplesEquipos([
            'tipo_equipo' => 'lap',
            'num_serie' => 'SN-REC-DET-001',
            'modelo' => 'Latitude 5440',
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
            'id_receptor' => $this->receptor->id_receptor,
            'fecha_registro' => now()->toDateString(),
            'especificaciones' => ['marca' => 'Dell'],
        ]);

        // Hidratación de Editar preserva id_receptor incluso si se lee desde fallback JSON
        $hidratado = EditarEquipoAction::hidratarDatosEdicion([], $equipo);
        $this->assertSame($this->receptor->id_receptor, (int) $hidratado['id_receptor']);

        // Infolist incluye entrada de Receptor
        $infolistSrc = file_get_contents(app_path('Filament/Resources/InventarioResource/Schemas/InfolistSchema.php'));
        $this->assertNotFalse($infolistSrc);
        $this->assertStringContainsString("TextEntry::make('receptor_display')", $infolistSrc);
        $this->assertStringContainsString("->label('Receptor')", $infolistSrc);
    }

    // =========================================================================
    // BLOQUE 2: Cambiar equipo en mantenimiento libera el anterior y bloquea el nuevo
    // =========================================================================

    public function test_b2_cambiar_equipo_en_mantenimiento_pendiente_libera_el_anterior_y_bloquea_el_nuevo(): void
    {
        $equipoA = Inventario::create([
            'codigo' => 'EQ-MANT-A-001',
            'num_serie' => 'SN-MANT-A-001',
            'id_producto' => $this->materialConStock->id_producto,
            'id_usuario' => $this->admin->id,
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
            'estado' => EstadoInventario::Asignado->value,
            'estado_registro' => 'Aprobado',
            'tipo_propiedad' => 'Propio',
            'fecha_registro' => now(),
        ]);

        $equipoB = Inventario::create([
            'codigo' => 'EQ-MANT-B-001',
            'num_serie' => 'SN-MANT-B-001',
            'id_producto' => $this->materialConStock->id_producto,
            'id_usuario' => $this->admin->id,
            'departamento_id' => null,
            'area_id' => null,
            'estado' => EstadoInventario::Disponible->value,
            'estado_registro' => 'Aprobado',
            'tipo_propiedad' => 'Propio',
            'fecha_registro' => now(),
        ]);

        $mant = Mantenimiento::create([
            'id_inventario' => $equipoA->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Personal Técnico',
            'nombre_tecnico' => 'Técnico Prueba',
            'descripcion_falla' => 'Falla eléctrica intermitente en fuente',
            'fecha_solicitud' => now()->toDateString(),
            'estado' => EstadoMantenimiento::PendienteRevisionAdmin->value,
        ]);

        $this->assertSame(EstadoInventario::EnMantenimiento->value, $equipoA->fresh()->estado);

        // Cambiar a equipoB en estado Pendiente Revision Admin
        $mant->update(['id_inventario' => $equipoB->id_inventario]);

        // equipoA (tenía área) queda Asignado; equipoB queda En Mantenimiento
        $this->assertSame(EstadoInventario::Asignado->value, $equipoA->fresh()->estado);
        $this->assertSame(EstadoInventario::EnMantenimiento->value, $equipoB->fresh()->estado);
    }

    // =========================================================================
    // BLOQUE 3: Asignación Temporal + stock + preview en vivo + ocultar +Agregar
    // =========================================================================

    public function test_b3_asignacion_temporal_describe_prestamo_temporal_y_badge_no_dice_entrada(): void
    {
        $desc = TipoSolicitud::AsignacionTemporal->descripcion();
        $this->assertStringContainsString('Préstamo temporal', $desc);
        $this->assertStringNotContainsString('entra al almacén', $desc);

        $tableSrc = file_get_contents(app_path('Filament/Resources/SolicitudResource/Schemas/SolicitudTableSchema.php'));
        $infolistSrc = file_get_contents(app_path('Filament/Resources/SolicitudResource/Schemas/SolicitudInfolistSchema.php'));
        $this->assertNotFalse($tableSrc);
        $this->assertNotFalse($infolistSrc);

        $this->assertStringContainsString("'Préstamo temporal'", $tableSrc);
        $this->assertStringContainsString("'Préstamo temporal'", $infolistSrc);
        $this->assertStringNotContainsString("'Asignacion Temporal', 'Entrada' => 'Entrada'", $tableSrc);
    }

    public function test_b3_stock_se_valida_en_asignacion_temporal_y_preview_alerta_si_excede(): void
    {
        // Solicitud temporal con material sin stock es rechazada al crear
        Livewire::test(AdminListSolicituds::class)
            ->callAction('create', [
                'tipo_movimiento' => TipoSolicitud::AsignacionTemporal->value,
                'fecha_solicitud' => now()->toDateString(),
                'id_receptor' => $this->receptor->id_receptor,
                'id_producto' => $this->materialSinStock->id_producto,
                'cantidad' => 1,
            ])
            ->assertHasActionErrors(['id_producto']);

        // Preview en vivo muestra alerta roja cuando cantidad > stock
        $mat = Material::withStockDerivado()->with(['marca', 'tipo', 'unidad'])->find($this->materialConStock->id_producto);
        $html = view('filament.forms.components.material-preview', [
            'material' => $mat,
            'cantidad' => 5,
            'requiereStock' => true,
        ])->render();

        $this->assertStringContainsString('excede el stock disponible', $html);
        $this->assertStringContainsString('(5)', $html);
    }

    public function test_b3_boton_agregar_material_se_oculta_en_tipos_con_stock(): void
    {
        $this->assertTrue(TipoSolicitud::AsignacionPermanente->requiereStock());
        $this->assertTrue(TipoSolicitud::AsignacionTemporal->requiereStock());
        $this->assertFalse(TipoSolicitud::RentaExterna->requiereStock());

        $formSrc = file_get_contents(app_path('Filament/Resources/SolicitudResource/Schemas/SolicitudFormSchema.php'));
        $this->assertNotFalse($formSrc);
        $this->assertStringContainsString('return ! $requiereStock &&', $formSrc);
    }

    // =========================================================================
    // BLOQUE 4: Validaciones IP/MAC/Proveedor y estados válidos al crear equipo
    // =========================================================================

    public function test_b4_crear_equipo_valida_ip_y_mac_igual_que_editar(): void
    {
        Livewire::test(AdminDashboard::class)
            ->callAction('registrarEquipo', [
                'tipo_equipo' => 'lap',
                'num_serie' => 'SN-IP-INVALID-001',
                'estado' => 'Disponible',
                'tipo_propiedad' => 'Propio',
                'departamento_id' => $this->depto->id_departamento,
                'area_id' => $this->area->id_area,
                'fecha_registro' => now()->toDateString(),
                'ip_address' => '999.999.999.999',
                'mac_address' => 'NO-ES-UNA-MAC',
                'especificaciones' => ['marca' => 'Dell'],
            ])
            ->assertHasActionErrors(['ip_address', 'mac_address']);
    }

    public function test_b4_crear_equipo_rentado_exige_proveedor(): void
    {
        Livewire::test(AdminDashboard::class)
            ->callAction('registrarEquipo', [
                'tipo_equipo' => 'lap',
                'num_serie' => 'SN-RENT-NOPROV-001',
                'estado' => 'Disponible',
                'tipo_propiedad' => 'Rentado',
                'id_proveedor' => null,
                'departamento_id' => $this->depto->id_departamento,
                'area_id' => $this->area->id_area,
                'fecha_registro' => now()->toDateString(),
                'especificaciones' => ['marca' => 'Dell'],
            ])
            ->assertHasActionErrors(['id_proveedor']);
    }

    public function test_b4_crear_equipo_no_ofrece_dado_de_baja_ni_en_mantenimiento(): void
    {
        $schemaSrc = file_get_contents(app_path('Filament/Resources/InventarioResource/Schemas/CreateFormSchema.php'));
        $this->assertNotFalse($schemaSrc);

        $this->assertStringContainsString('unset($opciones[EstadoInventario::DadoDeBaja->value]);', $schemaSrc);
        $this->assertStringContainsString('unset($opciones[EstadoInventario::EnMantenimiento->value]);', $schemaSrc);
    }

    // =========================================================================
    // BLOQUE 5: Estación automática en PC/AIO + toast con códigos + UX SS
    // =========================================================================

    public function test_b5_crear_pc_autogenera_estacion_compartida_y_toast_muestra_codigos(): void
    {
        $cpu = InventarioResource::registrarMultiplesEquipos([
            'tipo_equipo' => 'pc',
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
            'num_serie' => 'SN-PC-AUTO-CPU',
            'modelo' => 'OptiPlex 7090',
            'fecha_registro' => now()->toDateString(),
            'especificaciones' => [
                'cpu_marca' => 'Dell',
                'monitor_sn' => 'SN-PC-AUTO-MON',
                'monitor_marca' => 'Dell',
                'teclado_marca' => 'Dell', // sin num_serie (opcional!)
                'mouse_marca' => 'Dell',   // sin num_serie (opcional!)
            ],
        ]);

        $this->assertNotNull($cpu->estacion);
        $this->assertStringStartsWith('EST-', $cpu->estacion);

        $componentes = Inventario::where('estacion', $cpu->estacion)->get();
        $this->assertCount(4, $componentes);

        $toast = InventarioResource::obtenerMensajeExito($cpu);
        $this->assertStringContainsString('4 equipos registrados', $toast);
        $this->assertStringContainsString($cpu->estacion, $toast);
        $this->assertStringContainsString($cpu->codigo, $toast);
    }

    public function test_b5_ss_recibe_aviso_pendiente_de_aprobacion_badge_y_no_ve_boton_modificar(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));
        $this->actingAs($this->ssUser);

        $equipoSS = InventarioResource::registrarMultiplesEquipos([
            'tipo_equipo' => 'lap',
            'num_serie' => 'SN-SS-PEND-001',
            'modelo' => 'ProBook 450',
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
            'fecha_registro' => now()->toDateString(),
            'especificaciones' => ['marca' => 'HP'],
        ]);

        $toast = InventarioResource::obtenerMensajeExito($equipoSS);
        $this->assertStringContainsString('Pendiente de aprobación por el administrador', $toast);

        Livewire::test(SSDashboard::class)
            ->assertSee('Pendiente de aprobación')
            ->assertDontSee('title="Modificar"', false);
    }

    // =========================================================================
    // BLOQUE 6: Receptor, Cantidad y fecha_devolucion_estimada en Solicitud
    // =========================================================================

    public function test_b6_ver_detalle_solicitud_muestra_receptor_cantidad_y_fecha_devolucion(): void
    {
        $infolistSrc = file_get_contents(app_path('Filament/Resources/SolicitudResource/Schemas/SolicitudInfolistSchema.php'));
        $this->assertNotFalse($infolistSrc);

        $this->assertStringContainsString("TextEntry::make('receptor.nombre_completo')", $infolistSrc);
        $this->assertStringContainsString("TextEntry::make('cantidad_total')", $infolistSrc);
        $this->assertStringContainsString("TextEntry::make('fecha_devolucion_estimada')", $infolistSrc);
    }

    public function test_b6_form_solicitud_temporal_incluye_fecha_devolucion_estimada(): void
    {
        $fechaDevolucion = now()->addDays(7)->toDateString();

        Livewire::test(AdminListSolicituds::class)
            ->callAction('create', [
                'tipo_movimiento' => TipoSolicitud::AsignacionTemporal->value,
                'fecha_solicitud' => now()->toDateString(),
                'fecha_devolucion_estimada' => $fechaDevolucion,
                'id_receptor' => $this->receptor->id_receptor,
                'id_producto' => $this->materialConStock->id_producto,
                'cantidad' => 1,
                'observaciones' => 'Préstamo para clase',
            ])
            ->assertHasNoActionErrors();

        $sol = Solicitud::latest('id_solicitud')->first();
        $this->assertNotNull($sol);
        $this->assertSame($fechaDevolucion, $sol->fecha_devolucion_estimada?->toDateString());
    }

    // =========================================================================
    // BLOQUE 7: Secciones colapsables + num_serie opcional teclado/mouse + Condición física
    // =========================================================================

    public function test_b7_secciones_tecnicas_y_administrativas_inician_colapsadas_en_crear(): void
    {
        $container = ComponentContainer::make(new AdminDashboard())->components(CreateFormSchema::make());
        $sections = collect($container->getComponents(withHidden: true))
            ->filter(fn ($c) => $c instanceof Section)
            ->keyBy(fn (Section $s) => (string) $s->getHeading());

        $this->assertTrue($sections['🔧 Especificaciones técnicas']->isCollapsible());
        $this->assertTrue($sections['🔧 Especificaciones técnicas']->isCollapsed());
        $this->assertTrue($sections['💰 Datos administrativos']->isCollapsible());
        $this->assertTrue($sections['💰 Datos administrativos']->isCollapsed());
    }

    public function test_b7_num_serie_es_opcional_para_teclado_y_mouse_y_condicion_fisica_renombrada(): void
    {
        // Crear teclado individual SIN número de serie pasa validación
        Livewire::test(AdminDashboard::class)
            ->callAction('registrarEquipo', [
                'tipo_equipo' => 'tec',
                'num_serie' => null,
                'modelo' => 'KB216',
                'estado' => 'Disponible',
                'tipo_propiedad' => 'Propio',
                'departamento_id' => $this->depto->id_departamento,
                'area_id' => $this->area->id_area,
                'fecha_registro' => now()->toDateString(),
                'especificaciones' => ['marca' => 'Dell'],
            ])
            ->assertHasNoActionErrors();

        $fieldsSrc = file_get_contents(app_path('Filament/Resources/InventarioResource/Schemas/InventarioFormFields.php'));
        $this->assertNotFalse($fieldsSrc);
        $this->assertStringContainsString("->label('Condición física')", $fieldsSrc);
    }

    // =========================================================================
    // BLOQUE 8: Labels consistentes, clic en fila, no cerrar fuera, limpiar URL y aviso Mantto
    // =========================================================================

    public function test_b8_labels_submit_clic_en_fila_no_cerrar_fuera_limpieza_url_y_banner_mantto(): void
    {
        $listSol = file_get_contents(app_path('Filament/Resources/SolicitudResource/Pages/ListSolicituds.php'));
        $listMant = file_get_contents(app_path('Filament/Resources/MantenimientoResource/Pages/ListMantenimientos.php'));
        $tableSol = file_get_contents(app_path('Filament/Resources/SolicitudResource/Schemas/SolicitudTableSchema.php'));
        $tableMant = file_get_contents(app_path('Filament/Resources/MantenimientoResource/Schemas/MantenimientoTableSchema.php'));
        $mantForm = file_get_contents(app_path('Filament/Resources/MantenimientoResource/Schemas/MantenimientoFormSchema.php'));
        $conSlideOver = file_get_contents(app_path('Filament/Concerns/ConSlideOver.php'));
        $conPanel = file_get_contents(app_path('Providers/Filament/Concerns/ConPanelConfig.php'));

        $this->assertStringContainsString("->modalSubmitActionLabel('Enviar solicitud')", (string) $listSol);
        $this->assertStringContainsString("->modalSubmitActionLabel('Enviar reporte')", (string) $listMant);
        $this->assertStringContainsString("->recordAction('view')", (string) $tableSol);
        $this->assertStringContainsString("->recordAction('view')", (string) $tableMant);
        $this->assertStringContainsString('aviso_bloqueo', (string) $mantForm);
        $this->assertStringContainsString('En Mantenimiento', (string) $mantForm);
        $this->assertStringContainsString('closeModalByClickingAway(false)', (string) $conSlideOver);
        $this->assertStringContainsString('history.replaceState', (string) $conPanel);
    }

    public function test_b8_textos_de_solicitud_y_mantenimiento_se_adaptan_al_rol(): void
    {
        $solForm = file_get_contents(app_path('Filament/Resources/SolicitudResource/Schemas/SolicitudFormSchema.php'));
        $mantForm = file_get_contents(app_path('Filament/Resources/MantenimientoResource/Schemas/MantenimientoFormSchema.php'));

        $this->assertStringContainsString('Información complementaria para la solicitud', (string) $solForm);
        $this->assertStringContainsString('->visible(fn (): bool => ! (bool) auth()->user()?->esAdmin())', (string) $solForm);
        $this->assertStringContainsString('mínimo 10 caracteres', (string) $mantForm);
    }

    // =========================================================================
    // BLOQUE 9: CommandPalette no abre /edit (403) y errores transaccionales notifican
    // =========================================================================

    public function test_b9_command_palette_no_enlaza_a_edit_en_solicitudes_y_errores_transaccionales_notifican(): void
    {
        $sol = Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
            'fecha_solicitud' => now(),
            'estado' => 'Completado',
        ]);
        DetalleSolicitud::create([
            'id_solicitud' => $sol->id_solicitud,
            'id_producto' => $this->materialConStock->id_producto,
            'cantidad' => 1,
        ]);

        $folio = 'FOLIO-' . str_pad((string) $sol->id_solicitud, 5, '0', STR_PAD_LEFT);

        $component = Livewire::test(CommandPalette::class)
            ->set('abierto', true)
            ->set('q', $folio);

        $resultados = $component->instance()->gruposResultados;
        $this->assertArrayHasKey('SOLICITUDES', $resultados);
        $url = $resultados['SOLICITUDES'][0]['url'] ?? '';
        $this->assertStringContainsString('tableSearch=', $url);
        $this->assertStringNotContainsString('/edit', $url);

        // Verificar captura amigable de ValidationException en ListSolicituds y SolicitudAcciones
        $listSol = file_get_contents(app_path('Filament/Resources/SolicitudResource/Pages/ListSolicituds.php'));
        $accionesSol = file_get_contents(app_path('Filament/Resources/SolicitudResource/Actions/SolicitudAcciones.php'));
        $this->assertStringContainsString('Error al crear la solicitud', (string) $listSol);
        $this->assertStringContainsString('Error al actualizar la solicitud', (string) $accionesSol);
    }
}
