<?php

namespace Tests\Feature;

use App\Enums\EstadoInventario;
use App\Filament\Resources\SolicitudResource\Pages\ListSolicituds;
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
use App\Services\InventarioDashboardQuery;
use App\Support\SigemExcelExporter;
use App\Support\SigemPdfGenerator;
use App\Support\SigemReportExporter;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\ServicioSocialUserSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class BloqueBFuncionalTidbTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected User $ssUser;
    protected Departamento $depto;
    protected Area $area;
    protected Salon $salon;
    protected Material $material;
    protected Proveedor $proveedor;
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
            ['nombre' => 'Depto Bloque B'],
            ['encargado' => 'Ing. Bloque B']
        );
        $this->area = Area::firstOrCreate([
            'nombre' => 'Área Bloque B',
            'id_departamento' => $this->depto->id_departamento,
        ]);
        $this->salon = Salon::firstOrCreate([
            'nombre' => 'Aula B1',
            'area_id' => $this->area->id_area,
        ]);

        $marca = MarcaMaterial::firstOrCreate(['nombre' => 'Dell']);
        $tipo = TipoMaterial::firstOrCreate(['nombre' => 'Computadora']);
        $unidad = UnidadMedida::firstOrCreate(['nombre' => 'Pieza']);

        $this->material = Material::firstOrCreate(
            ['nombre' => 'OptiPlex Bloque B'],
            [
                'id_marca' => $marca->id_marca,
                'id_tipodematerial' => $tipo->id_tipodematerial,
                'id_unidad' => $unidad->id_unidad,
                'stock_minimo' => 1,
            ]
        );

        $this->proveedor = Proveedor::firstOrCreate(
            ['nombre_empresa' => 'Rentas Veracruz SA'],
            ['rfc' => 'RVE200101AB1', 'activo' => true]
        );

        $this->receptor = Receptor::firstOrCreate([
            'nombre' => 'Ana',
            'apellido_paterno' => 'García',
            'apellido_materno' => 'López',
            'id_area' => $this->area->id_area,
        ]);
    }

    protected function crearEquipo(array $overrides = []): Inventario
    {
        return Inventario::create(array_merge([
            'id_producto' => $this->material->id_producto,
            'id_usuario' => $this->adminUser->id,
            'codigo' => 'INV-BB-' . strtoupper(substr(uniqid(), -6)),
            'num_serie' => 'SN-BB-' . strtoupper(substr(uniqid(), -6)),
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
    // B1: Excel HTTP 500 + XML válido + CSV Formula Injection
    // =========================================================================

    public function test_b1_exportar_inventario_con_joins_de_ordenamiento_no_lanza_500(): void
    {
        $this->actingAs($this->adminUser);
        $this->crearEquipo();

        foreach (['departamento', 'equipo', 'categoria', 'area', 'aula'] as $sortCol) {
            $fakeLivewire = new class($sortCol) {
                public function __construct(private string $col) {}

                public function getFilteredTableQuery()
                {
                    return InventarioDashboardQuery::obtenerQuery([], $this->col, 'asc');
                }
            };

            $response = SigemExcelExporter::exportarInventario($fakeLivewire);
            $path = $response->getFile()->getPathname();
            $this->assertFileExists($path);

            $zip = new ZipArchive();
            $this->assertTrue($zip->open($path) === true, "El .xlsx ordenado por {$sortCol} debe ser un ZIP válido.");
            $this->assertNotFalse($zip->getFromName('xl/worksheets/sheet1.xml'));
            $zip->close();
            @unlink($path);
        }
    }

    public function test_b1_xlsx_con_comillas_dobles_y_caracteres_de_control_genera_xml_valido(): void
    {
        $response = SigemExcelExporter::export(
            'Reporte "Especial" 2026',
            ['Columna "A"', "Columna\x07B"],
            [['Monitor 24" HD', "Valor\x00Con\x1FControl"]],
            'test-xml-valido.xlsx'
        );

        $path = $response->getFile()->getPathname();
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path) === true);

        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($path);

        $this->assertNotFalse(simplexml_load_string($workbookXml), 'xl/workbook.xml debe ser XML bien formado.');
        $this->assertNotFalse(simplexml_load_string($sheetXml), 'xl/worksheets/sheet1.xml debe ser XML bien formado.');
        $this->assertStringContainsString('&quot;', $workbookXml);
        $this->assertStringContainsString('Monitor 24&quot; HD', $sheetXml);
        $this->assertStringContainsString('ValorConControl', $sheetXml);
    }

    public function test_b1_csv_neutraliza_formulas_peligrosas(): void
    {
        $this->assertSame("'=SUM(A1)", SigemReportExporter::sanitizeCsvCell('=SUM(A1)'));
        $this->assertSame("'+1+2", SigemReportExporter::sanitizeCsvCell('+1+2'));
        $this->assertSame("'-cmd|'/C calc'", SigemReportExporter::sanitizeCsvCell("-cmd|'/C calc'"));
        $this->assertSame("'@SUM(1,2)", SigemReportExporter::sanitizeCsvCell('@SUM(1,2)'));
        $this->assertSame('Texto normal', SigemReportExporter::sanitizeCsvCell('Texto normal'));

        // Verificar end-to-end en export CSV
        $matFormula = Material::create([
            'nombre' => '=SUM(A1:A5)',
            'id_marca' => $this->material->id_marca,
            'id_tipodematerial' => $this->material->id_tipodematerial,
            'id_unidad' => $this->material->id_unidad,
            'stock_minimo' => 0,
        ]);
        $this->crearEquipo(['id_producto' => $matFormula->id_producto]);
        SigemReportExporter::clearCache();

        $response = SigemReportExporter::export('inventario_general', [], 'csv');
        ob_start();
        $response->sendContent();
        $csv = (string) ob_get_clean();

        $this->assertStringContainsString("'=SUM(A1:A5)", $csv);
    }

    // =========================================================================
    // B2: Solicitudes rechazadas vs autorizadas
    // =========================================================================

    public function test_b2_rechazar_action_no_escribe_fecha_autorizacion(): void
    {
        $this->actingAs($this->adminUser);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $solicitud = Solicitud::create([
            'id_usuario' => $this->ssUser->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Permanente',
            'fecha_solicitud' => now(),
            'estado' => 'Pendiente',
        ]);

        Livewire::test(ListSolicituds::class)
            ->callTableAction('rechazar', $solicitud, data: [
                'motivo_rechazo' => 'Rechazada por falta de justificación',
            ]);

        $solicitud->refresh();
        $this->assertSame('Rechazado', $solicitud->estado);
        $this->assertNull($solicitud->fecha_autorizacion);
    }

    public function test_b2_historial_muestra_rechazada_para_rechazadas_y_autorizada_para_autorizadas(): void
    {
        $solRechazada = Solicitud::create([
            'id_usuario' => $this->ssUser->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Permanente',
            'fecha_solicitud' => now(),
            'estado' => 'Rechazado',
            'fecha_autorizacion' => now(), // Incluso con dato legacy previo
            'autorizado_por' => $this->adminUser->id,
        ]);

        $htmlRechazada = view('filament.infolists.components.solicitud-historial', [
            'getRecord' => fn () => $solRechazada,
        ])->render();

        $this->assertStringContainsString('Solicitud rechazada', $htmlRechazada);
        $this->assertStringNotContainsString('Solicitud autorizada', $htmlRechazada);

        $solAutorizada = Solicitud::create([
            'id_usuario' => $this->ssUser->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Permanente',
            'fecha_solicitud' => now(),
            'estado' => 'Autorizado',
            'fecha_autorizacion' => now(),
            'autorizado_por' => $this->adminUser->id,
        ]);

        $htmlAutorizada = view('filament.infolists.components.solicitud-historial', [
            'getRecord' => fn () => $solAutorizada,
        ])->render();

        $this->assertStringContainsString('Solicitud autorizada', $htmlAutorizada);
        $this->assertStringNotContainsString('Solicitud rechazada', $htmlAutorizada);
    }

    // =========================================================================
    // B3: MantenimientoPolicy — SS puede editar sus reportes recién creados
    // =========================================================================

    public function test_b3_mantenimiento_policy_permite_editar_pendiente_a_ss_y_bloquea_en_proceso(): void
    {
        $inv = $this->crearEquipo();

        $mantPendiente = Mantenimiento::create([
            'id_inventario' => $inv->id_inventario,
            'id_usuario_solicita' => $this->ssUser->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Servicio Social',
            'nombre_tecnico' => 'Alumno SS',
            'descripcion_falla' => 'No enciende',
            'fecha_solicitud' => now(),
            'estado' => 'Pendiente Revision Admin',
        ]);

        $mantEnProceso = Mantenimiento::create([
            'id_inventario' => $inv->id_inventario,
            'id_usuario_solicita' => $this->ssUser->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Servicio Social',
            'nombre_tecnico' => 'Alumno SS',
            'descripcion_falla' => 'En taller',
            'fecha_solicitud' => now(),
            'estado' => 'En proceso',
        ]);

        // SS SÍ puede editar su reporte recién creado ('Pendiente Revision Admin')
        $this->assertTrue($this->ssUser->can('update', $mantPendiente));
        // SS NO puede editar reporte ya autorizado / en proceso
        $this->assertFalse($this->ssUser->can('update', $mantEnProceso));
        // Admin siempre puede editar
        $this->assertTrue($this->adminUser->can('update', $mantPendiente));
        $this->assertTrue($this->adminUser->can('update', $mantEnProceso));
    }

    // =========================================================================
    // B4: Rentas — accessor renta_fecha_fin, sin costo ficticio, sin dados de baja
    // =========================================================================

    public function test_b4_rentas_usa_accessor_elimina_costo_ficticio_y_excluye_dados_de_baja(): void
    {
        // 1. Rentado activo con fecha fin en JSON (renta_fecha_fin) y SIN costo_renta
        $invPorVencer = $this->crearEquipo([
            'tipo_propiedad' => 'Rentado',
            'id_proveedor' => $this->proveedor->id_proveedor,
            'fecha_inicio_renta' => now()->subMonths(3),
            'fecha_fin_renta' => null,
            'especificaciones' => ['renta_fecha_fin' => now()->addDays(45)->toDateString()],
        ]);

        // 2. Rentado DADO DE BAJA — NO debe contarse
        $this->crearEquipo([
            'estado' => EstadoInventario::DadoDeBaja->value,
            'tipo_propiedad' => 'Rentado',
            'id_proveedor' => $this->proveedor->id_proveedor,
            'fecha_inicio_renta' => now()->subMonths(3),
            'fecha_fin_renta' => now()->addDays(20),
        ]);

        // 3. Rentado DEVUELTO A PROVEEDOR — NO debe contarse
        $this->crearEquipo([
            'estado' => EstadoInventario::DevueltoAProveedor->value,
            'tipo_propiedad' => 'Rentado',
            'id_proveedor' => $this->proveedor->id_proveedor,
            'fecha_inicio_renta' => now()->subMonths(3),
            'fecha_fin_renta' => now()->subDays(10),
        ]);

        SigemReportExporter::clearCache();

        // Resumen consolidado excluye Dado de baja y Devuelto a Proveedor
        $resumen = Inventario::resumenRentas();
        $this->assertSame(1, $resumen['total']);
        $this->assertSame(1, $resumen['por_vencer']);
        $this->assertSame(0, $resumen['vencidas']);

        // Reporte próximas a vencer detecta el equipo vía accessor renta_fecha_fin
        $proximas = SigemReportExporter::getReportData('rentas_proximas_vencer');
        $this->assertCount(1, $proximas['rows']);
        $this->assertSame($invPorVencer->codigo, $proximas['rows'][0][0]);

        // Reporte gasto mensual NO inventa $1,200.00 MXN
        $gasto = SigemReportExporter::getReportData('rentas_gasto_mensual');
        $this->assertCount(1, $gasto['rows']);
        $this->assertSame('No registrado', $gasto['rows'][0][2]);
        $this->assertStringNotContainsString('1,200', $gasto['rows'][0][2]);
    }

    // =========================================================================
    // B5: Migraciones TiDB Cloud & SQLite
    // =========================================================================

    public function test_b5_estados_nuevos_se_guardan_en_sqlite_y_familia_por_nombre_sin_ids_hardcodeados(): void
    {
        foreach (['Reasignado', 'Dado de baja', 'Solicitud de baja', 'Cambio de área'] as $estado) {
            $eq = $this->crearEquipo(['estado' => $estado]);
            $this->assertSame($estado, $eq->fresh()->estado);
        }

        // Simular ID no consecutivo de TiDB Cloud (ej. 300099)
        DB::table('tipo_material')->insert([
            'id_tipodematerial' => 300099,
            'nombre' => 'Disco duro',
            'familia' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_11_03_230004_populate_familia_in_tipo_material_table.php');
        $migration->up();

        $familia = DB::table('tipo_material')->where('id_tipodematerial', 300099)->value('familia');
        $this->assertSame('Componentes internos', $familia);

        // Verificar que la migración de baja dropea el índice antes de MODIFY COLUMN (TiDB Error 8200)
        $bajaMigCode = File::get(database_path('migrations/2026_11_05_020001_add_baja_fields_to_inventario_table.php'));
        $this->assertStringContainsString("dropIndex('inventario_estado_registro_idx')", $bajaMigCode);
        $this->assertLessThan(
            strpos($bajaMigCode, 'MODIFY COLUMN'),
            strpos($bajaMigCode, "dropIndex('inventario_estado_registro_idx')")
        );
    }

    // =========================================================================
    // B6: PDF Orden de Trabajo sin <style> anidado
    // =========================================================================

    public function test_b6_pdf_orden_trabajo_genera_html_sin_style_anidado(): void
    {
        $inv = $this->crearEquipo();
        $mant = Mantenimiento::create([
            'id_inventario' => $inv->id_inventario,
            'id_usuario_solicita' => $this->ssUser->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Servicio Social',
            'nombre_tecnico' => 'Técnico PDF',
            'descripcion_falla' => 'Falla prueba style',
            'fecha_solicitud' => now(),
            'estado' => 'Pendiente Revision Admin',
        ]);

        $datos = SigemPdfGenerator::datosOrdenTrabajo($mant);
        $html = view('pdf.formato-orden-trabajo', $datos)->render();

        $this->assertSame(1, substr_count(strtolower($html), '<style>'), 'No debe haber etiquetas <style> anidadas.');
        $this->assertSame(1, substr_count(strtolower($html), '</style>'), 'Debe existir una sola etiqueta </style>.');

        $pdfBytes = SigemPdfGenerator::generarOrdenTrabajo($mant)->output();
        $this->assertStringStartsWith('%PDF', $pdfBytes);
    }

    // =========================================================================
    // B7: Inventario::receptor sin columna inexistente
    // =========================================================================

    public function test_b7_inventario_receptor_se_resuelve_desde_json_sin_excepcion(): void
    {
        $invSinReceptor = $this->crearEquipo(['especificaciones' => []]);
        $this->assertNull($invSinReceptor->receptor);

        $invConReceptor = $this->crearEquipo([
            'especificaciones' => ['id_receptor' => $this->receptor->id_receptor],
        ]);

        $resuelto = $invConReceptor->receptor;
        $this->assertInstanceOf(Receptor::class, $resuelto);
        $this->assertSame($this->receptor->id_receptor, $resuelto->id_receptor);
        $this->assertStringContainsString('Ana', (string) $invConReceptor->receptor_nombre);
    }
}
