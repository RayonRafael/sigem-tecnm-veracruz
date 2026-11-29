<?php

namespace Tests\Feature;

use App\Enums\RoleEnum;
use App\Filament\Pages\ReportesPage;
use App\Models\User;
use App\Support\SigemReportExporter;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Reestructuracion8PestanasReportesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $perm = Permission::firstOrCreate(['name' => RoleEnum::PERM_ACCESS_ADMIN, 'guard_name' => 'web']);
        $role = Role::firstOrCreate(['name' => RoleEnum::ADMIN->value, 'guard_name' => 'web']);
        $role->givePermissionTo($perm);

        $this->admin = User::factory()->create([
            'name' => 'Admin 8Tabs',
            'tipo_usuario' => RoleEnum::ADMIN->value,
            'activo' => true,
        ]);
        $this->admin->assignRole($role);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        SigemReportExporter::clearCache();
    }

    public function test_nivel_1_tiene_exactamente_8_pestanas_sin_contenedor_nuevos_reportes(): void
    {
        $this->actingAs($this->admin);

        $page = new ReportesPage();
        $tabs = $page->getPestanasPrincipalesUi();

        $this->assertSame(
            ['principales', 'formatos', 'inventario', 'estadisticas', 'mantenimiento', 'rentas', 'historico', 'graficas'],
            array_keys($tabs)
        );
        $this->assertSame(6, $tabs['principales']['count']);
        $this->assertSame(5, $tabs['formatos']['count']);
        $this->assertSame(3, $tabs['inventario']['count']);
        $this->assertSame(3, $tabs['estadisticas']['count']);
        $this->assertSame(4, $tabs['mantenimiento']['count']);
        $this->assertSame(4, $tabs['rentas']['count']);
        $this->assertSame(3, $tabs['historico']['count']);
        $this->assertSame(12, $tabs['graficas']['count']);

        $html = Livewire::test(ReportesPage::class)
            ->assertSet('pestanaPrincipal', 'principales')
            ->html();

        $this->assertStringContainsString('sigem-level1-tabs', $html);
        $this->assertStringNotContainsString('Nuevos Reportes', $html);
        $this->assertStringNotContainsString('29 con gráficas', $html);
        $this->assertStringNotContainsString('sigem-rep-accordion', $html);
    }

    public function test_cada_seccion_renderiza_pestanas_nivel_2_sin_acordeon_y_solo_un_panel_activo(): void
    {
        $this->actingAs($this->admin);

        $secciones = [
            'inventario' => ['inventario_general', 'inventario_por_area', 'inventario_por_aula'],
            'estadisticas' => ['estadisticas_antiguos', 'estadisticas_sin_asignar', 'estadisticas_resumen_general'],
            'mantenimiento' => ['mantenimiento_tipo_mas_frecuente', 'mantenimiento_en_curso', 'mantenimiento_tiempo_promedio', 'mantenimiento_historial_equipo'],
            'rentas' => ['rentas_equipos', 'rentas_vencidas', 'rentas_por_proveedor', 'rent_seguimiento'],
            'historico' => ['historico_bajas', 'historico_entregas', 'historico_general'],
            'graficas' => [
                'inventario_por_departamento',
                'inventario_por_tipo',
                'inventario_por_estado',
                'estadisticas_depto_mas_equipos',
                'estadisticas_mas_movidos',
                'estadisticas_propio_vs_rentado',
                'mantenimiento_depto_pide_mas',
                'mantenimiento_por_mes',
                'rentas_proximas_vencer',
                'rentas_gasto_mensual',
                'historico_cambios_area',
                'historico_actividad_usuario',
            ],
        ];

        foreach ($secciones as $seccion => $esperados) {
            $component = Livewire::test(ReportesPage::class)
                ->call('cambiarPestanaPrincipal', $seccion)
                ->assertSet('pestanaPrincipal', $seccion);

            $html = $component->html();

            $this->assertStringContainsString('sigem-level2-tabs', $html);
            $this->assertStringNotContainsString('sigem-rep-accordion', $html);
            $this->assertStringNotContainsString('sigem-rep-acc-trigger', $html);
            $this->assertStringContainsString('sigem-principal-panel', $html);

            foreach ($esperados as $repId) {
                $this->assertStringContainsString("sigem-level2-tab-{$repId}", $html);
            }

            // Cambiar a la última pestaña nivel 2 de la sección
            $ultimoId = end($esperados);
            $htmlUltimo = $component
                ->call('cambiarReporteActivo', $ultimoId)
                ->assertSet('nuevoReporteActivo', $ultimoId)
                ->html();

            $this->assertStringContainsString("sigem-level2-active-{$seccion}-{$ultimoId}", $htmlUltimo);
            $this->assertStringContainsString('Visible para Servicio Social', $htmlUltimo);
            $this->assertStringContainsString('↓ Excel', $htmlUltimo);
            $this->assertStringContainsString('↓ CSV', $htmlUltimo);
        }
    }

    public function test_deeplinks_nuevos_y_legacy_y_css_scroll_movil_funcionan(): void
    {
        $this->actingAs($this->admin);

        // Deep-link legacy: ?pestana=nuevos&subpestana=rentas&reporte=rent_seguimiento
        Livewire::withQueryParams([
            'pestana' => 'nuevos',
            'subpestana' => 'rentas',
            'reporte' => 'rent_seguimiento',
        ])->test(ReportesPage::class)
            ->assertSet('pestanaPrincipal', 'rentas')
            ->assertSet('subpestanaReportes', 'rentas')
            ->assertSet('nuevoReporteActivo', 'rent_seguimiento')
            ->assertSee('Seguimiento de rentas');

        // Deep-link directo nuevo: ?pestana=graficas&reporte=inventario_por_tipo
        Livewire::withQueryParams([
            'pestana' => 'graficas',
            'reporte' => 'inventario_por_tipo',
        ])->test(ReportesPage::class)
            ->assertSet('pestanaPrincipal', 'graficas')
            ->assertSet('nuevoReporteActivo', 'inventario_por_tipo')
            ->assertSee('Equipos por tipo de material');

        // CSS responsive móvil (scroll horizontal en nivel 1 y nivel 2)
        $css = file_get_contents(public_path('css/sigem-reportes.css'));
        $this->assertIsString($css);
        $this->assertStringContainsString('.sigem-level2-bar', $css);
        $this->assertStringContainsString('.sigem-level2-breadcrumb', $css);
        $this->assertStringContainsString("content: '›';", $css);
        $this->assertStringContainsString('.sigem-level2-tabs', $css);
        $this->assertStringContainsString('overflow-x: auto;', $css);
    }

    public function test_submenu_nivel_2_aparece_antes_de_filtros_con_breadcrumb_y_colores_por_seccion(): void
    {
        $this->actingAs($this->admin);

        // Paleta exacta de los 8 módulos
        $paletaEsperada = [
            'principales' => ['#eff6ff', '#3b82f6'],
            'formatos' => ['#fdf2f8', '#ec4899'],
            'inventario' => ['#eff6ff', '#3b82f6'],
            'estadisticas' => ['#f0f9ff', '#0ea5e9'],
            'mantenimiento' => ['#fff7ed', '#f97316'],
            'rentas' => ['#fefce8', '#eab308'],
            'historico' => ['#f5f3ff', '#8b5cf6'],
            'graficas' => ['#f0fdf4', '#22c55e'],
        ];

        $page = new ReportesPage();
        foreach ($paletaEsperada as $seccion => [$bg, $color]) {
            $colores = $page->getColoresSeccion($seccion);
            $this->assertSame($bg, $colores['bg'], "Fondo incorrecto para {$seccion}");
            $this->assertSame($color, $colores['color'], "Color borde incorrecto para {$seccion}");
        }

        // En las 6 secciones con filtros: .sigem-level2-bar + breadcrumb ANTES de .sigem-filter-toolbar
        $seccionesConFiltros = [
            'inventario' => 'Inventario',
            'estadisticas' => 'Estadísticas',
            'mantenimiento' => 'Mantenimiento',
            'rentas' => 'Rentas',
            'historico' => 'Histórico',
            'graficas' => 'Gráficas',
        ];

        foreach ($seccionesConFiltros as $seccion => $nombreBreadcrumb) {
            $html = Livewire::test(ReportesPage::class)
                ->call('cambiarPestanaPrincipal', $seccion)
                ->html();

            [$bg, $color] = $paletaEsperada[$seccion];

            $posBar = strpos($html, 'sigem-level2-bar');
            $posBreadcrumb = strpos($html, 'sigem-level2-breadcrumb');
            $posFiltros = strpos($html, 'sigem-filter-toolbar');

            $this->assertNotFalse($posBar, "Debe existir .sigem-level2-bar en {$seccion}");
            $this->assertNotFalse($posBreadcrumb, "Debe existir .sigem-level2-breadcrumb en {$seccion}");
            $this->assertNotFalse($posFiltros, "Debe existir .sigem-filter-toolbar en {$seccion}");
            $this->assertTrue($posBar < $posFiltros, "El sub-menú nivel 2 debe renderizarse ANTES de los filtros en {$seccion}");
            $this->assertTrue($posBreadcrumb < $posFiltros, "El breadcrumb debe renderizarse ANTES de los filtros en {$seccion}");

            $this->assertStringContainsString("--sigem-section-bg: {$bg};", $html);
            $this->assertStringContainsString("--sigem-section-color: {$color};", $html);
            $this->assertStringContainsString("aria-label=\"Sección activa: {$nombreBreadcrumb}\"", $html);
        }
    }

    public function test_pulido_visual_grids_graficas_principales_sin_titulo_redundante_y_formatos_pdf(): void
    {
        $this->actingAs($this->admin);

        // 1. Principales: nombres completos en 1 sola línea SIN scroll + pill grande integrado en breadcrumb
        $htmlPrincipales = Livewire::test(ReportesPage::class)
            ->assertSet('pestanaPrincipal', 'principales')
            ->html();

        $this->assertStringNotContainsString('Reportes Principales del Inventario', $htmlPrincipales);
        $this->assertStringContainsString('sigem-level2-bar--single-row', $htmlPrincipales);
        $this->assertStringContainsString('sigem-level2-tabs--compact', $htmlPrincipales);
        $this->assertStringNotContainsString('sigem-level2-grid-3', $htmlPrincipales);
        $this->assertStringContainsString('sigem-level2-breadcrumb', $htmlPrincipales);
        $this->assertStringContainsString('sigem-level2-breadcrumb-pill', $htmlPrincipales);
        $this->assertStringContainsString('(6 de 6 visibles SS)', $htmlPrincipales);
        $this->assertStringNotContainsString('sigem-level2-meta-pill', $htmlPrincipales);
        $this->assertStringContainsString('📦 Inventario por categoría', $htmlPrincipales);
        $this->assertStringContainsString('🏢 Distribución por área', $htmlPrincipales);
        $this->assertStringContainsString('🔧 Equipos en mantenimiento', $htmlPrincipales);
        $this->assertStringContainsString('⚠️ Solicitudes de baja', $htmlPrincipales);
        $this->assertStringContainsString('📋 Solic. de material', $htmlPrincipales);
        $this->assertStringContainsString('📊 Mov. SS', $htmlPrincipales);
        $this->assertStringContainsString('--sigem-section-bg: #eff6ff;', $htmlPrincipales);
        $this->assertStringContainsString('--sigem-section-color: #3b82f6;', $htmlPrincipales);

        // 2. Gráficas: SIN CAMBIOS — 12 pestañas alineadas en grid 3x4 (sigem-level2-grid-4)
        $htmlGraficas = Livewire::test(ReportesPage::class)
            ->call('cambiarPestanaPrincipal', 'graficas')
            ->html();

        $this->assertStringContainsString('sigem-level2-bar-grid', $htmlGraficas);
        $this->assertStringContainsString('sigem-level2-grid-4', $htmlGraficas);
        $this->assertStringContainsString('--sigem-section-bg: #f0fdf4;', $htmlGraficas);
        $this->assertStringContainsString('--sigem-section-color: #22c55e;', $htmlGraficas);

        // 3. Formatos PDF: nombres medios en 1 sola línea SIN desbordar + pill legible integrado en breadcrumb + pastel rosa
        $htmlFormatos = Livewire::test(ReportesPage::class)
            ->call('cambiarPestanaPrincipal', 'formatos')
            ->html();

        $this->assertStringContainsString('sigem-section-formatos', $htmlFormatos);
        $this->assertStringContainsString('sigem-level2-bar--single-row', $htmlFormatos);
        $this->assertStringContainsString('sigem-level2-tabs--compact', $htmlFormatos);
        $this->assertStringNotContainsString('sigem-level2-grid-3', $htmlFormatos);
        $this->assertStringContainsString('sigem-level2-breadcrumb-pill', $htmlFormatos);
        $this->assertStringContainsString('(Oficiales TecNM)', $htmlFormatos);
        $this->assertStringNotContainsString('sigem-level2-meta-pill', $htmlFormatos);
        $this->assertStringContainsString('📋 Entrega de Equipo', $htmlFormatos);
        $this->assertStringContainsString('🔧 Orden de Trabajo', $htmlFormatos);
        $this->assertStringContainsString('✅ Lista de Verificación', $htmlFormatos);
        $this->assertStringContainsString('⚠️ Trámite de Baja', $htmlFormatos);
        $this->assertStringContainsString('🔄 Cambio de Área', $htmlFormatos);
        $this->assertStringContainsString('🔍 Filtrar', $htmlFormatos);
        $this->assertStringContainsString('aria-label="Sección activa: Formatos PDF"', $htmlFormatos);
        $this->assertStringContainsString('--sigem-section-bg: #fdf2f8;', $htmlFormatos);
        $this->assertStringContainsString('--sigem-section-color: #ec4899;', $htmlFormatos);

        // 4. CSS define 1 línea sin desbordar (padding 6px 10px, 12.5px, height 38px, gap 4px) + pill 12.5px semi-bold + grid 3x4 en Gráficas
        $css = file_get_contents(public_path('css/sigem-reportes.css'));
        $this->assertIsString($css);
        $this->assertStringContainsString('.sigem-level2-tabs--compact', $css);
        $this->assertStringContainsString('flex-wrap: nowrap !important;', $css);
        $this->assertStringContainsString('overflow: visible !important;', $css);
        $this->assertStringContainsString('padding: 6px 10px !important;', $css);
        $this->assertStringContainsString('font-size: 12.5px;', $css);
        $this->assertStringContainsString('height: 38px;', $css);
        $this->assertStringContainsString('gap: 4px;', $css);
        $this->assertStringContainsString('.sigem-level2-breadcrumb-pill', $css);
        $this->assertStringContainsString('font-weight: 600;', $css);
        $this->assertStringContainsString('opacity: 1;', $css);
        $this->assertStringContainsString('grid-template-columns: repeat(4, minmax(0, 1fr));', $css);
    }
}
