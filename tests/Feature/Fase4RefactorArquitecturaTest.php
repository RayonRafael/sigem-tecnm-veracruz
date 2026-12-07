<?php

namespace Tests\Feature;

use App\Filament\Concerns\ConAccionesDashboard;
use App\Filament\Concerns\ConDashboardComun;
use App\Filament\Concerns\ConEstadisticasDashboard;
use App\Filament\Concerns\ConReportesFormatos;
use App\Services\Cambio\CambioAsignacionService;
use App\Services\Cambio\CambioEstadoService;
use App\Services\Cambio\ValidacionCambioService;
use App\Services\InventarioCambioService;
use App\Services\ReportesFormatosQueryService;
use App\Support\Pdf\PdfActaGenerator;
use App\Support\Pdf\PdfBajaGenerator;
use App\Support\Pdf\PdfCambioAreaGenerator;
use App\Support\Pdf\PdfFormatoGenerator;
use App\Support\Reports\Legacy\LegacyActividadReportsBuilder;
use App\Support\Reports\Legacy\LegacyInventarioReportsBuilder;
use App\Support\Reports\Legacy\LegacyOperacionReportsBuilder;
use App\Support\Reports\SigemReportMetadataHelper;
use App\Support\Reports\SigemReportRowResolver;
use App\Support\SigemLegacyReportBuilder;
use App\Support\SigemPdfGenerator;
use App\Support\SigemReportCatalog;
use App\Support\SigemReportExporter;
use App\Support\SigemUniqueValidator;
use App\Support\Validation\CatalogSimilarityAnalyzer;
use App\Support\Validation\ReceptorSimilarityAnalyzer;
use App\Support\Validation\SerieSimilarityAnalyzer;
use App\Support\Validation\SimilarityAlertRenderer;
use App\Support\Validation\TextNormalizer;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class Fase4RefactorArquitecturaTest extends TestCase
{
    public function test_bloque_0_backstopjs_configuracion_y_scripts_existen(): void
    {
        $configPath = base_path('backstop.json');
        $this->assertFileExists($configPath);

        $config = json_decode(File::get($configPath), true);
        $this->assertIsArray($config);
        $this->assertSame('puppeteer', $config['engine'] ?? null);
        $this->assertGreaterThanOrEqual(2, count($config['viewports'] ?? []));
        $this->assertGreaterThanOrEqual(15, count($config['scenarios'] ?? []));

        $this->assertFileExists(base_path('backstop_data/engine_scripts/puppet/loginAdmin.cjs'));
        $this->assertFileExists(base_path('backstop_data/engine_scripts/puppet/loginSS.cjs'));
        $this->assertFileExists(base_path('backstop_data/engine_scripts/puppet/onReady.cjs'));
    }

    public function test_bloque_1a_sigem_report_catalog_usa_config_y_es_conciso(): void
    {
        $this->assertFileExists(config_path('sigem_reports.php'));
        $this->assertLessThan(60, count(file(app_path('Support/SigemReportCatalog.php'))));

        $subpestanas = SigemReportCatalog::getSubpestanas();
        $catalogo = SigemReportCatalog::getCatalogo();

        $this->assertCount(5, $subpestanas);
        $this->assertCount(5, $catalogo);
        $totalReportes = array_sum(array_map('count', $catalogo));
        $this->assertSame(29, $totalReportes);
    }

    public function test_bloque_1b_sigem_pdf_generator_delega_en_4_generadores_dedicados(): void
    {
        $this->assertTrue(class_exists(PdfFormatoGenerator::class));
        $this->assertTrue(class_exists(PdfActaGenerator::class));
        $this->assertTrue(class_exists(PdfBajaGenerator::class));
        $this->assertTrue(class_exists(PdfCambioAreaGenerator::class));
        $this->assertLessThan(260, count(file(app_path('Support/SigemPdfGenerator.php'))));

        $this->assertTrue(method_exists(SigemPdfGenerator::class, 'generarOrdenTrabajo'));
        $this->assertTrue(method_exists(SigemPdfGenerator::class, 'generarListaVerificacion'));
        $this->assertTrue(method_exists(SigemPdfGenerator::class, 'generarActaEntrega'));
        $this->assertTrue(method_exists(SigemPdfGenerator::class, 'generarFormatoBaja'));
        $this->assertTrue(method_exists(SigemPdfGenerator::class, 'generarCambioArea'));
    }

    public function test_bloque_1c_inventario_cambio_service_delega_en_3_servicios(): void
    {
        $this->assertTrue(class_exists(ValidacionCambioService::class));
        $this->assertTrue(class_exists(CambioAsignacionService::class));
        $this->assertTrue(class_exists(CambioEstadoService::class));
        $this->assertLessThan(200, count(file(app_path('Services/InventarioCambioService.php'))));

        $service = app(InventarioCambioService::class);
        $this->assertInstanceOf(InventarioCambioService::class, $service);
    }

    public function test_bloque_1d_con_dashboard_comun_dividido_en_acciones_y_estadisticas(): void
    {
        $this->assertTrue(trait_exists(ConAccionesDashboard::class));
        $this->assertTrue(trait_exists(ConEstadisticasDashboard::class));
        $this->assertTrue(trait_exists(ConDashboardComun::class));
        $this->assertLessThan(150, count(file(app_path('Filament/Concerns/ConDashboardComun.php'))));
    }

    public function test_bloque_1e_con_reportes_formatos_extrae_query_service(): void
    {
        $this->assertTrue(class_exists(ReportesFormatosQueryService::class));
        $this->assertTrue(trait_exists(ConReportesFormatos::class));
        $this->assertLessThan(250, count(file(app_path('Filament/Concerns/ConReportesFormatos.php'))));
    }

    public function test_bloque_1f_sigem_unique_validator_delega_en_5_clases_de_validacion(): void
    {
        $this->assertTrue(class_exists(TextNormalizer::class));
        $this->assertTrue(class_exists(CatalogSimilarityAnalyzer::class));
        $this->assertTrue(class_exists(SerieSimilarityAnalyzer::class));
        $this->assertTrue(class_exists(ReceptorSimilarityAnalyzer::class));
        $this->assertTrue(class_exists(SimilarityAlertRenderer::class));
        $this->assertLessThan(240, count(file(app_path('Support/SigemUniqueValidator.php'))));

        $this->assertSame('autocad', SigemUniqueValidator::normalizar('  AutoCAD.  '));
        $this->assertSame('XAXX010101000', SigemUniqueValidator::normalizarRfc(' xaxx-010101-000 '));
    }

    public function test_bloque_1g_sigem_legacy_report_builder_dividido_en_3_builders(): void
    {
        $this->assertTrue(class_exists(LegacyInventarioReportsBuilder::class));
        $this->assertTrue(class_exists(LegacyOperacionReportsBuilder::class));
        $this->assertTrue(class_exists(LegacyActividadReportsBuilder::class));
        $this->assertLessThan(220, count(file(app_path('Support/SigemLegacyReportBuilder.php'))));
        $this->assertTrue(method_exists(SigemLegacyReportBuilder::class, 'generar'));
        $this->assertCount(6, SigemLegacyReportBuilder::getMetadataPrincipales());
        $this->assertSame('Creado', SigemLegacyReportBuilder::traducirEvento('created'));
    }

    public function test_bloque_1h_sigem_report_exporter_extrae_metadata_y_row_resolver(): void
    {
        $this->assertTrue(class_exists(SigemReportMetadataHelper::class));
        $this->assertTrue(class_exists(SigemReportRowResolver::class));
        $this->assertLessThan(350, count(file(app_path('Support/SigemReportExporter.php'))));

        $empty = SigemReportExporter::getEmptyState('inventario_general');
        $this->assertSame('No hay equipos registrados aún', $empty['titulo']);
        $this->assertSame('· 2 tipos', SigemReportExporter::computeResumenInline('inventario_por_tipo', [], [['Monitor', 3], ['CPU', 2]]));
        $this->assertSame('Totales: 5 equipos | 2 tipos', SigemReportExporter::computeTotalesLabel('inventario_por_tipo', [['Monitor', 3], ['CPU', 2]]));
    }

    public function test_bloques_2_y_3_css_usa_layer_reduce_important_y_limpia_animations(): void
    {
        $scssEntry = File::get(public_path('css/sigem-theme.scss'));
        $compiledCss = File::get(public_path('css/sigem-theme.css'));
        $animationsScss = File::get(public_path('css/scss/_animations.scss'));

        // CSS-01: Cascade Layers presentes en SCSS y CSS compilado
        $this->assertStringContainsString('@layer sigem-tokens', $scssEntry);
        $this->assertStringContainsString('@layer sigem-tokens', $compiledCss);

        // CSS-01: Reducción real de !important respecto al baseline (2,738)
        $importantCount = substr_count($compiledCss, '!important');
        $this->assertLessThan(2300, $importantCount, "Se esperaban < 2300 !important, encontrados: {$importantCount}");

        // CSS-02: _animations.scss solo contiene animaciones/skeletons/spinners/reduced-motion
        $this->assertLessThan(250, count(file(public_path('css/scss/_animations.scss'))));
        $this->assertStringNotContainsString('.sigem-rep-table', $animationsScss);
        $this->assertStringNotContainsString('.sigem-dash-filter', $animationsScss);
        $this->assertStringNotContainsString('.fi-modal-slide-over-window', $animationsScss);
        $this->assertStringContainsString('@keyframes sigem-skeleton-pulse', $animationsScss);
        $this->assertStringContainsString('prefers-reduced-motion: reduce', $animationsScss);

        // Tamaño del bundle compilado reducido respecto al baseline (300,691 bytes)
        $bundleBytes = filesize(public_path('css/sigem-theme.css'));
        $this->assertLessThan(292000, $bundleBytes, "Se esperaba bundle < 292KB, actual: {$bundleBytes} bytes");
    }
}
