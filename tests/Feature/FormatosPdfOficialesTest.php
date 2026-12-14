<?php

namespace Tests\Feature;

use App\Enums\EstadoInventario;
use App\Enums\EstadoMantenimiento;
use App\Enums\RoleEnum;
use App\Enums\TipoSolicitud;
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
use App\Services\InventarioCambioAreaService;
use App\Services\ReportesFormatosQueryService;
use App\Support\Pdf\PdfActaGenerator;
use App\Support\Pdf\PdfBajaGenerator;
use App\Support\Pdf\PdfCambioAreaGenerator;
use App\Support\Pdf\PdfFormatoGenerator;
use App\Support\SigemBajaFormatHelper;
use App\Support\SigemPdfGenerator;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FormatosPdfOficialesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $ssUser;

    private User $ssOtro;

    private Departamento $depto;

    private Departamento $depto2;

    private Area $area;

    private Area $area2;

    private Material $material;

    private Receptor $receptor;

    private Proveedor $proveedor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create([
            'name' => 'Ing. Laura Admin',
            'email' => 'admin.pdf@tecnm.edu.mx',
            'activo' => true,
            'tipo_usuario' => 'Administrador',
        ]);
        $this->admin->assignRole(RoleEnum::ADMIN->value);

        $this->ssUser = User::factory()->create([
            'name' => 'Alumno Uno',
            'email' => 'ss1.pdf@tecnm.edu.mx',
            'activo' => true,
            'tipo_usuario' => 'Servicio',
        ]);
        $this->ssUser->assignRole(RoleEnum::SERVICIO_SOCIAL->value);

        $this->ssOtro = User::factory()->create([
            'name' => 'Alumno Dos',
            'email' => 'ss2.pdf@tecnm.edu.mx',
            'activo' => true,
            'tipo_usuario' => 'Servicio',
        ]);
        $this->ssOtro->assignRole(RoleEnum::SERVICIO_SOCIAL->value);

        $this->depto = Departamento::create([
            'nombre' => 'Sistemas y Computación',
            'encargado' => 'Dr. Roberto Jefe Sistemas',
        ]);
        $this->depto2 = Departamento::create([
            'nombre' => 'Ingeniería Industrial',
            'encargado' => 'Mtra. Elena Jefe Industrial',
        ]);
        $this->area = Area::create(['nombre' => 'Lab de Redes', 'id_departamento' => $this->depto->id_departamento]);
        $this->area2 = Area::create(['nombre' => 'Lab de Manufactura', 'id_departamento' => $this->depto2->id_departamento]);

        $unidad = UnidadMedida::create(['nombre' => 'Pieza', 'abreviatura' => 'pza']);
        $tipo = TipoMaterial::create(['nombre' => 'Equipo de Cómputo']);
        $marca = MarcaMaterial::create(['nombre' => 'Lenovo']);
        $this->material = Material::create([
            'nombre' => 'ThinkCentre M720',
            'modelo' => 'M720q',
            'id_unidad' => $unidad->id_unidad,
            'id_marca' => $marca->id_marca,
            'id_tipodematerial' => $tipo->id_tipodematerial,
        ]);

        $this->receptor = Receptor::create([
            'nombre' => 'Sofía',
            'apellido_paterno' => 'Morales',
            'apellido_materno' => 'Díaz',
            'id_area' => $this->area->id_area,
        ]);

        $this->proveedor = Proveedor::create([
            'nombre_empresa' => 'Arrendadora TecNM SA',
            'rfc' => 'ATC260101AAA',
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
            'codigo' => sprintf('PDF-EQ-%04d', $n),
            'num_serie' => sprintf('SN-PDF-%04d', $n),
            'modelo' => 'M720q',
            'estado' => EstadoInventario::Asignado->value,
            'estado_registro' => 'Aprobado',
            'aprobado' => true,
            'tipo_propiedad' => 'Propio',
            'fecha_registro' => '2026-01-10',
        ], $overrides));
    }

    private function crearSolicitud(array $solOverrides = [], int $cantidad = 1, ?Inventario $inv = null): Solicitud
    {
        $sol = Solicitud::create(array_merge([
            'id_usuario' => $this->ssUser->id,
            'id_receptor' => $this->receptor->id_receptor,
            'autorizado_por' => $this->admin->id,
            'tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value,
            'fecha_solicitud' => '2026-04-01',
            'fecha_autorizacion' => '2026-04-05',
            'estado' => 'Autorizado',
            'observaciones' => 'Entrega oficial',
        ], $solOverrides));

        DetalleSolicitud::create([
            'id_solicitud' => $sol->id_solicitud,
            'id_producto' => $this->material->id_producto,
            'id_inventario' => $inv?->id_inventario,
            'cantidad' => $cantidad,
        ]);

        return $sol;
    }

    private function crearMantenimiento(Inventario $inv, array $overrides = []): Mantenimiento
    {
        return Mantenimiento::create(array_merge([
            'id_inventario' => $inv->id_inventario,
            'id_usuario_solicita' => $this->ssUser->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Servicio Social',
            'nombre_tecnico' => 'Pedro Técnico',
            'num_control_tecnico' => '21020555',
            'descripcion_falla' => 'No enciende fuente de alimentación',
            'descripcion_trabajo' => 'Se reemplazó fuente ATX',
            'fecha_solicitud' => '2026-05-10',
            'fecha_inicio' => '2026-05-11',
            'fecha_fin' => '2026-05-12',
            'estado' => EstadoMantenimiento::Completado->value,
        ], $overrides));
    }

    // =========================================================================
    // GRUPO 1: VALIDACIONES PRE-GENERACIÓN (PDF-01, PDF-09, PDF-10)
    // =========================================================================

    public function test_pdf01_reportes_no_lista_solicitudes_pendiente_ni_cancelado(): void
    {
        $solPend = $this->crearSolicitud(['estado' => 'Pendiente']);
        $solCanc = $this->crearSolicitud(['estado' => 'Cancelado']);
        $solAut = $this->crearSolicitud(['estado' => 'Autorizado']);
        $solComp = $this->crearSolicitud(['estado' => 'Completado']);

        $ids = ReportesFormatosQueryService::getSolicitudes([], true, $this->admin->id)
            ->pluck('id_solicitud')
            ->all();

        $this->assertContains($solAut->id_solicitud, $ids);
        $this->assertContains($solComp->id_solicitud, $ids);
        $this->assertNotContains($solPend->id_solicitud, $ids);
        $this->assertNotContains($solCanc->id_solicitud, $ids);
    }

    public function test_pdf01_descargar_acta_de_solicitud_pendiente_retorna_422_json(): void
    {
        $solPend = $this->crearSolicitud(['estado' => 'Pendiente']);

        $response = $this->actingAs($this->admin)
            ->getJson(route('reportes.pdf', ['tipo' => 'entrega', 'id' => $solPend->id_solicitud]));

        $response->assertStatus(422)
            ->assertJsonStructure(['message']);
    }

    public function test_pdf09_orden_trabajo_cancelada_retorna_422_json_no_500_html(): void
    {
        $eq = $this->crearEquipo();
        $mantCanc = $this->crearMantenimiento($eq, ['estado' => EstadoMantenimiento::Cancelado->value]);

        $response = $this->actingAs($this->admin)
            ->getJson(route('reportes.pdf', ['tipo' => 'orden_trabajo', 'id' => $mantCanc->id_mantenimiento]));

        $response->assertStatus(422)
            ->assertJsonFragment(['message' => 'No se puede generar la Orden de Trabajo de un mantenimiento cancelado.']);
    }

    public function test_pdf09_lista_verificacion_cancelada_retorna_422_json(): void
    {
        $eq = $this->crearEquipo();
        $mantCanc = $this->crearMantenimiento($eq, ['estado' => EstadoMantenimiento::Cancelado->value]);

        $response = $this->actingAs($this->admin)
            ->getJson(route('reportes.pdf', ['tipo' => 'lista_verificacion', 'id' => $mantCanc->id_mantenimiento]));

        $response->assertStatus(422)
            ->assertJsonStructure(['message']);
    }

    public function test_pdf10_ss_no_ve_equipos_ajenos_en_lista_de_formatos_baja(): void
    {
        $eqPropio = $this->crearEquipo([
            'id_usuario' => $this->ssUser->id,
            'estado' => EstadoInventario::DadoDeBaja->value,
            'fecha_baja' => now(),
        ]);
        $eqAjeno = $this->crearEquipo([
            'id_usuario' => $this->ssOtro->id,
            'estado' => EstadoInventario::DadoDeBaja->value,
            'fecha_baja' => now(),
        ]);

        $ids = ReportesFormatosQueryService::getInventariosBaja([], false, $this->ssUser->id)
            ->pluck('id_inventario')
            ->all();

        $this->assertContains($eqPropio->id_inventario, $ids);
        $this->assertNotContains($eqAjeno->id_inventario, $ids);
    }

    public function test_pdf10_ss_no_ve_equipos_ajenos_en_lista_de_formato_cambio_area(): void
    {
        $eqPropio = $this->crearEquipo([
            'id_usuario' => $this->ssUser->id,
            'fecha_cambio_area' => now(),
        ]);
        $eqAjeno = $this->crearEquipo([
            'id_usuario' => $this->ssOtro->id,
            'fecha_cambio_area' => now(),
        ]);

        $ids = ReportesFormatosQueryService::getInventariosCambioArea([], false, $this->ssUser->id)
            ->pluck('id_inventario')
            ->all();

        $this->assertContains($eqPropio->id_inventario, $ids);
        $this->assertNotContains($eqAjeno->id_inventario, $ids);
    }

    // =========================================================================
    // GRUPO 2: ACTA DE ENTREGA (PDF-02, PDF-13)
    // =========================================================================

    public function test_pdf02_acta_imprime_folio_act_xxxxx(): void
    {
        $eq = $this->crearEquipo();
        $sol = $this->crearSolicitud([], 1, $eq);

        $datos = PdfActaGenerator::datosActaEntrega($sol);
        $html = view('pdf.formato-entrega', $datos)->render();

        $expectedFolio = 'ACT-' . str_pad((string) $sol->id_solicitud, 5, '0', STR_PAD_LEFT);
        $this->assertSame($expectedFolio, $datos['folio']);
        $this->assertStringContainsString("FOLIO: {$expectedFolio}", $html);
    }

    public function test_pdf02_acta_imprime_cantidad_de_detalle_solicitud_y_cantidad_5(): void
    {
        $eq = $this->crearEquipo();
        $sol = $this->crearSolicitud([], 5, $eq);

        $datos = PdfActaGenerator::datosActaEntrega($sol);
        $html = view('pdf.formato-entrega', $datos)->render();

        $this->assertSame(5, $datos['items'][0]['cantidad']);
        $this->assertSame(5, $datos['cantidadTotal']);
        $this->assertStringContainsString('>5<', $html);
    }

    public function test_pdf02_acta_imprime_tipo_movimiento_legible(): void
    {
        $sol = $this->crearSolicitud(['tipo_movimiento' => TipoSolicitud::AsignacionPermanente->value]);
        $html = view('pdf.formato-entrega', PdfActaGenerator::datosActaEntrega($sol))->render();

        $this->assertStringContainsString('Asignación Permanente', $html);
    }

    public function test_pdf02_acta_imprime_fecha_autorizacion_como_fecha_de_entrega(): void
    {
        $sol = $this->crearSolicitud([
            'fecha_solicitud' => '2026-04-01',
            'fecha_autorizacion' => '2026-04-09',
        ]);

        $datos = PdfActaGenerator::datosActaEntrega($sol);
        $html = view('pdf.formato-entrega', $datos)->render();

        $this->assertSame('09/04/2026', $datos['fechaEntrega']);
        $this->assertStringContainsString('09/04/2026', $html);
    }

    public function test_pdf02_acta_de_temporal_muestra_fecha_devolucion_estimada(): void
    {
        $sol = $this->crearSolicitud([
            'tipo_movimiento' => TipoSolicitud::AsignacionTemporal->value,
            'fecha_devolucion_estimada' => '2026-06-30',
        ]);

        $datos = PdfActaGenerator::datosActaEntrega($sol);
        $html = view('pdf.formato-entrega', $datos)->render();

        $this->assertSame('30/06/2026', $datos['fechaDevolucionEstimada']);
        $this->assertStringContainsString('Asignación Temporal', $html);
        $this->assertStringContainsString('30/06/2026', $html);
    }

    public function test_pdf02_acta_imprime_multiples_detalles(): void
    {
        $eq1 = $this->crearEquipo(['codigo' => 'MULTI-01']);
        $eq2 = $this->crearEquipo(['codigo' => 'MULTI-02']);
        $sol = $this->crearSolicitud([], 2, $eq1);
        DetalleSolicitud::create([
            'id_solicitud' => $sol->id_solicitud,
            'id_producto' => $this->material->id_producto,
            'id_inventario' => $eq2->id_inventario,
            'cantidad' => 3,
        ]);

        $datos = PdfActaGenerator::datosActaEntrega($sol->fresh());
        $html = view('pdf.formato-entrega', $datos)->render();

        $this->assertCount(2, $datos['items']);
        $this->assertSame(5, $datos['cantidadTotal']);
        $this->assertStringContainsString('MULTI-01', $html);
        $this->assertStringContainsString('MULTI-02', $html);
    }

    public function test_pdf13_acta_unidad_organica_muestra_departamento_y_area(): void
    {
        $eq = $this->crearEquipo();
        $sol = $this->crearSolicitud([], 1, $eq);

        $datos = PdfActaGenerator::datosActaEntrega($sol);
        $html = view('pdf.formato-entrega', $datos)->render();

        $this->assertSame('Sistemas y Computación / Lab de Redes', $datos['unidadOrganica']);
        $this->assertStringContainsString('Sistemas y Computación / Lab de Redes', $html);
        $this->assertStringContainsString('Sofía Morales Díaz', $html);
    }

    // =========================================================================
    // GRUPO 3: ORDEN DE TRABAJO (PDF-03, PDF-14, PDF-17)
    // =========================================================================

    public function test_pdf03_ot_imprime_codigo_nombre_marca_modelo_serie_del_equipo(): void
    {
        $eq = $this->crearEquipo(['codigo' => 'OT-EQ-99', 'num_serie' => 'SN-OT-99']);
        $mant = $this->crearMantenimiento($eq);

        $datos = PdfFormatoGenerator::datosOrdenTrabajo($mant);
        $html = view('pdf.formato-orden-trabajo', $datos)->render();

        $this->assertStringContainsString('OT-EQ-99', $html);
        $this->assertStringContainsString('ThinkCentre M720', $html);
        $this->assertStringContainsString('Lenovo', $html);
        $this->assertStringContainsString('M720q', $html);
        $this->assertStringContainsString('SN-OT-99', $html);
    }

    public function test_pdf03_ot_imprime_folio_mant_xxxx(): void
    {
        $eq = $this->crearEquipo();
        $mant = $this->crearMantenimiento($eq);

        $datos = PdfFormatoGenerator::datosOrdenTrabajo($mant);
        $html = view('pdf.formato-orden-trabajo', $datos)->render();

        $expected = 'MANT-' . str_pad((string) $mant->id_mantenimiento, 4, '0', STR_PAD_LEFT);
        $this->assertSame($expected, $datos['folio']);
        $this->assertStringContainsString($expected, $html);
    }

    public function test_pdf03_ot_imprime_tipo_mantenimiento_y_tipo_servicio(): void
    {
        $eq = $this->crearEquipo();
        $mant = $this->crearMantenimiento($eq, [
            'tipo_mantenimiento' => 'Preventivo',
            'tipo_servicio' => 'Personal Técnico',
        ]);

        $html = view('pdf.formato-orden-trabajo', PdfFormatoGenerator::datosOrdenTrabajo($mant))->render();
        $this->assertStringContainsString('Preventivo', $html);
        $this->assertStringContainsString('Personal Técnico', $html);
    }

    public function test_pdf03_ot_imprime_nombre_tecnico_y_num_control_cuando_existe(): void
    {
        $eq = $this->crearEquipo();
        $mant = $this->crearMantenimiento($eq, [
            'nombre_tecnico' => 'Carlos Técnico SS',
            'num_control_tecnico' => '21020999',
        ]);

        $html = view('pdf.formato-orden-trabajo', PdfFormatoGenerator::datosOrdenTrabajo($mant))->render();
        $this->assertStringContainsString('Carlos Técnico SS', $html);
        $this->assertStringContainsString('21020999', $html);
    }

    public function test_pdf03_ot_maneja_num_control_tecnico_null_sin_error(): void
    {
        $eq = $this->crearEquipo();
        $mant = $this->crearMantenimiento($eq, [
            'tipo_servicio' => 'Personal Técnico',
            'nombre_tecnico' => 'Ing. Admin Técnico',
            'num_control_tecnico' => null,
        ]);

        $datos = PdfFormatoGenerator::datosOrdenTrabajo($mant);
        $html = view('pdf.formato-orden-trabajo', $datos)->render();

        $this->assertNull($datos['numControlTecnico']);
        $this->assertStringContainsString('Ing. Admin Técnico', $html);
        $this->assertStringNotContainsString('No. Control:', $html);
    }

    public function test_pdf03_ot_bloquea_mantenimiento_cancelado(): void
    {
        $eq = $this->crearEquipo();
        $mant = $this->crearMantenimiento($eq, ['estado' => EstadoMantenimiento::Cancelado->value]);

        $this->expectException(\RuntimeException::class);
        PdfFormatoGenerator::datosOrdenTrabajo($mant);
    }

    public function test_pdf03_pdf14_pdf17_ot_tiene_3_firmas_y_celdas_iso_completas(): void
    {
        $eq = $this->crearEquipo();
        $mant = $this->crearMantenimiento($eq);

        $html = view('pdf.formato-orden-trabajo', PdfFormatoGenerator::datosOrdenTrabajo($mant))->render();

        $this->assertStringContainsString('Nombre y Firma Solicitante', $html);
        $this->assertStringContainsString('Nombre y Firma Técnico', $html);
        $this->assertStringContainsString('Vo.Bo. Jefe Centro de Cómputo', $html);
        $this->assertStringContainsString('F-CC-04', $html);
        $this->assertStringContainsString('min-height: 48px', $html);
    }

    // =========================================================================
    // GRUPO 4: LISTA DE VERIFICACIÓN (PDF-04)
    // =========================================================================

    public function test_pdf04_lv_imprime_datos_del_equipo_y_folio_mant_xxxx(): void
    {
        $eq = $this->crearEquipo(['codigo' => 'LV-EQ-77', 'num_serie' => 'SN-LV-77']);
        $mant = $this->crearMantenimiento($eq);

        $datos = PdfFormatoGenerator::datosListaVerificacion($mant);
        $html = view('pdf.formato-lista-verificacion', $datos)->render();

        $expected = 'MANT-' . str_pad((string) $mant->id_mantenimiento, 4, '0', STR_PAD_LEFT);
        $this->assertSame($expected, $datos['folio']);
        $this->assertStringContainsString($expected, $html);
        $this->assertStringContainsString('LV-EQ-77', $html);
        $this->assertStringContainsString('ThinkCentre M720', $html);
        $this->assertStringContainsString('SN-LV-77', $html);
    }

    public function test_pdf04_lv_usa_subdireccion_de_servicios_administrativos(): void
    {
        $eq = $this->crearEquipo();
        $mant = $this->crearMantenimiento($eq);

        $datos = PdfFormatoGenerator::datosListaVerificacion($mant);
        $html = view('pdf.formato-lista-verificacion', $datos)->render();

        $this->assertSame('Subdirección de Servicios Administrativos', $datos['subdireccion']);
        $this->assertStringContainsString('Subdirección de Servicios Administrativos', $html);
        $this->assertStringNotContainsString('Planeación y Vinculación', $html);
    }

    public function test_pdf04_lv_responsable_no_es_siempre_guion(): void
    {
        $eq = $this->crearEquipo();
        $mant = $this->crearMantenimiento($eq);

        $datos = PdfFormatoGenerator::datosListaVerificacion($mant);
        $this->assertNotSame('—', $datos['responsable']);
        $this->assertNotEmpty($datos['responsable']);
    }

    // =========================================================================
    // GRUPO 5: TRÁMITE DE BAJA (PDF-05, PDF-11, PDF-16)
    // =========================================================================

    public function test_pdf05_baja_marca_casilla_correcta_para_otro(): void
    {
        $causas = SigemBajaFormatHelper::mapearCausas('Otro');
        $this->assertArrayHasKey('otro', $causas);
        $this->assertTrue($causas['otro']['marcada']);
        $this->assertSame('Daño por variación eléctrica', SigemBajaFormatHelper::especificarCausa('Otro', 'Daño por variación eléctrica'));

        $eq = $this->crearEquipo([
            'estado' => EstadoInventario::DadoDeBaja->value,
            'motivo_baja' => 'Otro',
            'observaciones_baja' => 'Equipo reemplazado por donación',
            'fecha_baja' => Carbon::create(2026, 7, 15, 16, 45, 0),
            'id_usuario_baja' => $this->admin->id,
        ]);

        $html = view('pdf.formato-baja', PdfBajaGenerator::datosFormatosBaja([$eq]))->render();
        $this->assertStringContainsString('OTRO (ESPECIFICAR)', $html);
        $this->assertStringContainsString('Equipo reemplazado por donación', $html);
    }

    public function test_pdf05_baja_usa_hora_de_fecha_baja_no_created_at(): void
    {
        $eq = $this->crearEquipo([
            'estado' => EstadoInventario::DadoDeBaja->value,
            'motivo_baja' => 'Obsolescencia',
            'fecha_baja' => Carbon::create(2026, 9, 20, 17, 35, 0),
            'created_at' => Carbon::create(2026, 1, 5, 8, 10, 0),
        ]);

        $html = view('pdf.formato-baja', PdfBajaGenerator::datosFormatosBaja([$eq]))->render();
        $this->assertStringContainsString('20/09/2026', $html);
        $this->assertStringContainsString('17:35', $html);
        $this->assertStringNotContainsString('Hora: 08:10', $html);
    }

    public function test_pdf05_baja_valida_estado_de_baja(): void
    {
        $eqActivo = $this->crearEquipo(['estado' => EstadoInventario::Disponible->value]);

        $this->expectException(\RuntimeException::class);
        PdfBajaGenerator::datosFormatosBaja([$eqActivo]);
    }

    public function test_pdf05_baja_imprime_usuario_que_da_de_baja_y_estado_previo(): void
    {
        $eq = $this->crearEquipo([
            'estado' => EstadoInventario::DadoDeBaja->value,
            'estado_previo_baja' => EstadoInventario::Danado->value,
            'motivo_baja' => 'Daño irreparable',
            'fecha_baja' => now(),
            'id_usuario_baja' => $this->admin->id,
        ]);

        $html = view('pdf.formato-baja', PdfBajaGenerator::datosFormatosBaja([$eq]))->render();
        $this->assertStringContainsString('Ing. Laura Admin', $html);
        $this->assertStringContainsString('Dañado', $html);
    }

    public function test_pdf11_baja_en_lote_imprime_bien_x_de_n_y_no_trunca_codigo_largo(): void
    {
        $codigoLargo = 'ITV-DEPTO-SISTEMAS-COMP-LAB01-EQUIPO-99999';
        $eq1 = $this->crearEquipo([
            'codigo' => $codigoLargo,
            'estado' => EstadoInventario::DadoDeBaja->value,
            'fecha_baja' => now(),
        ]);
        $eq2 = $this->crearEquipo([
            'codigo' => 'BAJA-LOTE-02',
            'estado' => EstadoInventario::DadoDeBaja->value,
            'fecha_baja' => now(),
        ]);

        $html = view('pdf.formato-baja', PdfBajaGenerator::datosFormatosBaja([$eq1, $eq2]))->render();
        $this->assertStringContainsString('Bien 1 de 2', $html);
        $this->assertStringContainsString('Bien 2 de 2', $html);
        $this->assertStringContainsString($codigoLargo, $html);
    }

    public function test_pdf16_baja_titulos_con_tildes_correctas(): void
    {
        $eq = $this->crearEquipo([
            'estado' => EstadoInventario::DadoDeBaja->value,
            'fecha_baja' => now(),
        ]);

        $html = view('pdf.formato-baja', PdfBajaGenerator::datosFormatosBaja([$eq]))->render();
        $this->assertStringContainsString('TRÁMITE DE BAJA', $html);
        $this->assertStringContainsString('DESCRIPCIÓN ESPECÍFICA DEL BIEN', $html);
    }

    // =========================================================================
    // GRUPO 6: CAMBIO DE ÁREA (PDF-06, PDF-07, PDF-08, PDF-12, PDF-17)
    // =========================================================================

    public function test_pdf06_cambio_imprime_fecha_cambio_area_no_now(): void
    {
        $eq = $this->crearEquipo([
            'fecha_cambio_area' => '2026-02-14',
        ]);

        $datos = PdfCambioAreaGenerator::datosCambioArea($eq);
        $html = view('pdf.formato-cambio-area', $datos)->render();

        $this->assertSame('14/02/2026', $datos['fecha']);
        $this->assertStringContainsString('14/02/2026', $html);
    }

    public function test_pdf06_cambio_guarda_origen_antes_de_cambiar_en_flujo_directo_y_aprobado(): void
    {
        // Flujo directo
        $eq1 = $this->crearEquipo([
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
        ]);
        InventarioCambioAreaService::cambiarAreaDirecto(
            $eq1,
            $this->depto2->id_departamento,
            $this->area2->id_area,
            null,
            null,
            'Traslado directo',
            $this->admin->id
        );

        $datos1 = PdfCambioAreaGenerator::datosCambioArea($eq1->fresh());
        $this->assertSame('Sistemas y Computación', $datos1['origenDepto']);
        $this->assertSame('Lab de Redes', $datos1['origenArea']);
        $this->assertSame('Ingeniería Industrial', $datos1['destinoDepto']);

        // Flujo solicitar -> aprobar
        $eq2 = $this->crearEquipo([
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
        ]);
        InventarioCambioAreaService::solicitarCambioArea(
            $eq2,
            $this->depto2->id_departamento,
            $this->area2->id_area,
            null,
            null,
            'Traslado aprobado',
            $this->ssUser->id
        );
        InventarioCambioAreaService::aprobarCambioArea($eq2->fresh(), $this->admin->id);

        $datos2 = PdfCambioAreaGenerator::datosCambioArea($eq2->fresh());
        $this->assertSame('Sistemas y Computación', $datos2['origenDepto']);
        $this->assertSame('Lab de Redes', $datos2['origenArea']);
        $this->assertSame('Ingeniería Industrial', $datos2['destinoDepto']);
    }

    public function test_pdf06_reimprimir_cambio_area_en_otra_fecha_no_altera_fecha_impresa(): void
    {
        $eq = $this->crearEquipo([
            'fecha_cambio_area' => '2026-03-01',
            'especificaciones' => ['fecha_cambio' => '2026-03-01 11:25:00'],
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 25, 18, 0, 0));
        try {
            $datos = PdfCambioAreaGenerator::datosCambioArea($eq);
            $this->assertSame('01/03/2026', $datos['fecha']);
            $this->assertSame('11:25', $datos['hora']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_pdf07_firmante_es_persistente_y_no_depende_de_auth_user(): void
    {
        $eq = $this->crearEquipo();
        InventarioCambioAreaService::cambiarAreaDirecto(
            $eq,
            $this->depto2->id_departamento,
            $this->area2->id_area,
            null,
            null,
            'Reubicación',
            $this->admin->id
        );

        // Si otro usuario descarga después, el firmante sigue siendo quien ejecutó el cambio
        $this->actingAs($this->ssUser);
        $datos = PdfCambioAreaGenerator::datosCambioArea($eq->fresh());

        $this->assertStringContainsString('ING. LAURA ADMIN', $datos['nombreEntrega']);
        $this->assertStringNotContainsString('ALUMNO UNO', $datos['nombreEntrega']);
    }

    public function test_pdf07_no_imprime_departamento_de_duplicado(): void
    {
        $eq = $this->crearEquipo(['fecha_cambio_area' => '2026-04-10']);

        $html = view('pdf.formato-cambio-area', PdfCambioAreaGenerator::datosCambioArea($eq))->render();
        $this->assertStringNotContainsString('DEPARTAMENTO DE DEPARTAMENTO DE', $html);
    }

    public function test_pdf08_anchos_de_tabla_suman_100_y_margen_inferior_protege_footer(): void
    {
        $src = file_get_contents(resource_path('views/pdf/formato-cambio-area.blade.php'));
        $this->assertNotFalse($src);
        $this->assertStringContainsString('margin: 12mm 14mm 26mm 14mm;', $src);

        preg_match('/\.col-cant\s*\{\s*width:\s*(\d+)%/', $src, $mCant);
        preg_match('/\.col-desc\s*\{\s*width:\s*(\d+)%/', $src, $mDesc);
        preg_match('/\.col-marca\s*\{\s*width:\s*(\d+)%/', $src, $mMarca);
        preg_match('/\.col-modelo\s*\{\s*width:\s*(\d+)%/', $src, $mModelo);
        preg_match('/\.col-propiedad\s*\{\s*width:\s*(\d+)%/', $src, $mProp);
        preg_match('/\.col-serie\s*\{\s*width:\s*(\d+)%/', $src, $mSerie);

        $suma = (int) $mCant[1] + (int) $mDesc[1] + (int) $mMarca[1] + (int) $mModelo[1] + (int) $mProp[1] + (int) $mSerie[1];
        $this->assertSame(100, $suma);
    }

    public function test_pdf12_motivo_incluido_por_defecto_y_texto_propio_no_dice_reutilizacion(): void
    {
        $eqPropio = $this->crearEquipo([
            'tipo_propiedad' => 'Propio',
            'fecha_cambio_area' => '2026-04-15',
            'especificaciones' => ['cambio_motivo' => 'Ampliación de laboratorio'],
        ]);

        $datos = PdfCambioAreaGenerator::datosCambioArea($eqPropio);
        $html = view('pdf.formato-cambio-area', $datos)->render();

        $this->assertContains('motivo', $datos['camposSeleccionados']);
        $this->assertStringContainsString('Ampliación de laboratorio', $html);
        $this->assertStringNotContainsString('reutilización', $html);
        $this->assertStringContainsString('bien propio', $html);
        $this->assertStringContainsString('aclaración al respecto.', $html);
    }

    // =========================================================================
    // GRUPO 7: CONSISTENCIA Y GENERACIÓN BINARIA DE LOS 5 PDFs (PDF-15)
    // =========================================================================

    public function test_pdf15_los_5_formatos_usan_dd_mm_yyyy_y_generan_pdf_binario_valido(): void
    {
        $eqBaja = $this->crearEquipo([
            'estado' => EstadoInventario::DadoDeBaja->value,
            'fecha_baja' => Carbon::create(2026, 6, 15, 10, 30, 0),
            'motivo_baja' => 'Obsolescencia',
            'id_usuario_baja' => $this->admin->id,
        ]);
        $eqActivo = $this->crearEquipo([
            'fecha_cambio_area' => '2026-06-18',
        ]);
        $sol = $this->crearSolicitud(['fecha_autorizacion' => '2026-06-12'], 2, $eqActivo);
        $mant = $this->crearMantenimiento($eqActivo, ['fecha_solicitud' => '2026-06-14', 'fecha_fin' => '2026-06-16']);

        $d1 = PdfActaGenerator::datosActaEntrega($sol);
        $d2 = PdfFormatoGenerator::datosOrdenTrabajo($mant);
        $d3 = PdfFormatoGenerator::datosListaVerificacion($mant);
        $d5 = PdfCambioAreaGenerator::datosCambioArea($eqActivo);

        $regex = '/^\d{2}\/\d{2}\/\d{4}$/';
        $this->assertMatchesRegularExpression($regex, $d1['fecha']);
        $this->assertMatchesRegularExpression($regex, $d2['fecha']);
        $this->assertMatchesRegularExpression($regex, $d3['fecha']);
        $this->assertMatchesRegularExpression($regex, $d5['fecha']);

        // Verificar que los 5 generadores producen bytes PDF válidos (%PDF-)
        $pdfs = [
            SigemPdfGenerator::generarActaEntrega($sol)->output(),
            SigemPdfGenerator::generarOrdenTrabajo($mant)->output(),
            SigemPdfGenerator::generarListaVerificacion($mant)->output(),
            SigemPdfGenerator::generarFormatoBaja($eqBaja)->output(),
            SigemPdfGenerator::generarCambioArea($eqActivo)->output(),
        ];

        foreach ($pdfs as $idx => $bytes) {
            $this->assertStringStartsWith('%PDF-', $bytes, 'El formato #' . ($idx + 1) . ' no generó un PDF válido.');
            $this->assertGreaterThan(1500, strlen($bytes), 'El formato #' . ($idx + 1) . ' parece vacío.');
        }
    }

    public function test_pdf09_sigem_pdf_controller_y_con_reportes_formatos_manejan_errores_sin_500(): void
    {
        $eqActivo = $this->crearEquipo(['estado' => EstadoInventario::Disponible->value]);

        // SigemPdfController::formatoBaja retorna 404 limpio para equipo no dado de baja
        $this->actingAs($this->admin)
            ->get(route('sigem.pdf.baja', $eqActivo))
            ->assertStatus(404);

        // SigemPdfController::cambioArea genera PDF válido con Content-Type application/pdf
        $eqCambio = $this->crearEquipo(['fecha_cambio_area' => '2026-06-18']);
        $resp = $this->actingAs($this->admin)
            ->get(route('sigem.pdf.cambio-area', $eqCambio));

        $resp->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $resp->headers->get('Content-Type'));
    }
}
