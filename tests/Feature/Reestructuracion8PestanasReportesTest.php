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
        $this->assertStringContainsString('.sigem-level2-tabs', $css);
        $this->assertStringContainsString('overflow-x: auto;', $css);
    }
}
