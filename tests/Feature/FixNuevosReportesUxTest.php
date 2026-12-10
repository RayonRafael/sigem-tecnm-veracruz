<?php

namespace Tests\Feature;

use App\Enums\RoleEnum;
use App\Filament\Pages\ReportesPage;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\Inventario;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Support\SigemLegacyReportBuilder;
use App\Support\SigemReportCatalog;
use App\Support\SigemReportExporter;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FixNuevosReportesUxTest extends TestCase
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
            'name' => 'Admin NuevosUX',
            'tipo_usuario' => RoleEnum::ADMIN->value,
            'activo' => true,
        ]);
        $this->admin->assignRole($role);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        SigemReportExporter::clearCache();
    }

    public function test_6_subpestanas_tienen_nombres_ultra_descriptivos_tooltip_y_css_responsivo(): void
    {
        $this->actingAs($this->admin);

        $page = new ReportesPage();
        $tabs = $page->getSubpestanasUi();

        $this->assertSame(
            ['inventario', 'estadisticas', 'mantenimiento', 'rentas', 'historico', 'graficas'],
            array_keys($tabs)
        );

        $esperados = [
            'inventario' => ['🏢 Inventario — Equipos registrados, estado actual y ubicación física', 3],
            'estadisticas' => ['📊 Estadísticas — Antigüedad, distribución y comparativas del parque', 3],
            'mantenimiento' => ['🔧 Mantenimiento — Solicitudes, reparaciones y tiempos de atención', 4],
            'rentas' => ['💰 Rentas — Contratos activos, vencimientos y gasto mensual', 4],
            'historico' => ['📉 Histórico — Bajas, entregas y registro de movimientos', 3],
            'graficas' => ['📊 Gráficas — Visualización interactiva de todos los datos', 12],
        ];

        foreach ($esperados as $clave => [$labelEsperado, $conteoEsperado]) {
            $this->assertSame($labelEsperado, $tabs[$clave]['label']);
            $this->assertSame($conteoEsperado, $tabs[$clave]['count']);
        }

        $html = Livewire::test(ReportesPage::class)
            ->call('cambiarPestanaPrincipal', 'inventario')
            ->html();

        $this->assertStringContainsString('sigem-level1-tabs', $html);
        $this->assertStringContainsString('title="🏢 Inventario — Equipos registrados, estado actual y ubicación física (3)"', $html);
        $this->assertStringContainsString('title="📊 Estadísticas — Antigüedad, distribución y comparativas del parque (3)"', $html);
        $this->assertStringContainsString('title="🔧 Mantenimiento — Solicitudes, reparaciones y tiempos de atención (4)"', $html);
        $this->assertStringContainsString('title="💰 Rentas — Contratos activos, vencimientos y gasto mensual (4)"', $html);
        $this->assertStringContainsString('title="📉 Histórico — Bajas, entregas y registro de movimientos (3)"', $html);
        $this->assertStringContainsString('title="📊 Gráficas — Visualización interactiva de todos los datos (12)"', $html);

        $css = file_get_contents(public_path('css/sigem-reportes.css'));
        $this->assertIsString($css);
        $this->assertStringContainsString('@media (max-width: 1200px) and (min-width: 768px)', $css);
        $this->assertStringContainsString('@media (max-width: 767px)', $css);
        $this->assertStringContainsString('.sigem-empty-state', $css);
    }

    public function test_tablas_nuevos_reportes_muestran_ids_secuenciales_por_pagina_y_ocultan_ids_tidb(): void
    {
        $this->actingAs($this->admin);

        $depto = Departamento::create(['nombre' => 'Sistemas Seq']);
        $area = Area::create(['nombre' => 'Lab Seq', 'id_departamento' => $depto->id_departamento]);
        $unidad = UnidadMedida::create(['nombre' => 'Pieza']);
        $marca = MarcaMaterial::create(['nombre' => 'Dell']);
        $tipo = TipoMaterial::create(['nombre' => 'Laptop']);
        $material = Material::create([
            'nombre' => 'Latitude 5430',
            'id_unidad' => $unidad->id_unidad,
            'id_marca' => $marca->id_marca,
            'id_tipodematerial' => $tipo->id_tipodematerial,
            'requiere_control_individual' => true,
        ]);

        // Insertar 12 equipos con IDs TiDB con saltos grandes y SIN código (forzando fallback #ID)
        $idsTiDb = [150002, 30002, 150012, 120002, 150020, 150021, 150022, 150023, 150024, 150025, 150026, 150027];
        foreach ($idsTiDb as $idx => $idTiDb) {
            DB::table('inventario')->insert([
                'id_inventario' => $idTiDb,
                'num_serie' => sprintf('SN-TIDB-%03d', $idx + 1),
                'codigo' => null,
                'id_producto' => $material->id_producto,
                'id_usuario' => $this->admin->id,
                'departamento_id' => $depto->id_departamento,
                'area_id' => $area->id_area,
                'estado' => 'Disponible',
                'estado_registro' => 'Aprobado',
                'tipo_propiedad' => 'Propio',
                'fecha_registro' => now()->subDays($idx),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        SigemReportExporter::clearCache();

        // Página 1 (1-10)
        $component = Livewire::test(ReportesPage::class)
            ->call('cambiarPestanaPrincipal', 'nuevos')
            ->assertSet('subpestanaReportes', 'inventario');

        $htmlP1 = $component->html();
        $this->assertStringContainsString('<span class="sigem-td-folio">#1</span>', $htmlP1);
        $this->assertStringContainsString('<span class="sigem-td-folio">#10</span>', $htmlP1);
        $this->assertStringNotContainsString('>#150002<', $htmlP1);
        $this->assertStringNotContainsString('>#30002<', $htmlP1);
        $this->assertStringNotContainsString('>#120002<', $htmlP1);

        // Página 2 (11-12)
        $htmlP2 = $component
            ->call('cambiarPaginaNuevoReporte', 'inventario_general', 2)
            ->html();

        $this->assertStringContainsString('<span class="sigem-td-folio">#11</span>', $htmlP2);
        $this->assertStringContainsString('<span class="sigem-td-folio">#12</span>', $htmlP2);
        $this->assertStringNotContainsString('>#150026<', $htmlP2);
        $this->assertStringNotContainsString('>#150027<', $htmlP2);

        // También en sub-pestaña Gráficas (tabla debajo de gráfica)
        $htmlGraf = $component
            ->call('cambiarSubpestanaReportes', 'graficas')
            ->html();

        $this->assertStringContainsString('<span class="sigem-td-folio">#1</span>', $htmlGraf);
    }

    public function test_todos_los_29_nuevos_reportes_y_6_principales_tienen_estados_vacios_amigables(): void
    {
        $this->actingAs($this->admin);

        // 1. Verificar metadata de estado vacío en los 29 Nuevos Reportes
        $catalogo = SigemReportCatalog::getCatalogo();
        $totalNuevos = 0;
        foreach ($catalogo as $grupo) {
            foreach (array_keys($grupo) as $repId) {
                $totalNuevos++;
                $empty = SigemReportExporter::getEmptyState($repId);
                $this->assertNotEmpty($empty['icono'], "Falta icono vacío para {$repId}");
                $this->assertNotEmpty($empty['titulo'], "Falta título vacío para {$repId}");
                $this->assertNotEmpty($empty['descripcion'], "Falta descripción vacía para {$repId}");
            }
        }
        $this->assertSame(29, $totalNuevos);

        // 2. Verificar renderizado de estado vacío en las pestañas Nivel 2 (BD sin registros)
        $compInv = Livewire::test(ReportesPage::class)
            ->call('cambiarPestanaPrincipal', 'inventario');

        $this->assertStringContainsString('sigem-empty-state', $compInv->html());
        $this->assertStringContainsString('No hay equipos registrados aún', $compInv->html());
        $this->assertStringContainsString('No hay equipos asignados a áreas', $compInv->call('cambiarReporteActivo', 'inventario_por_area')->html());
        $this->assertStringContainsString('No hay equipos asignados a aulas', $compInv->call('cambiarReporteActivo', 'inventario_por_aula')->html());

        $htmlMant = Livewire::test(ReportesPage::class)
            ->call('cambiarPestanaPrincipal', 'mantenimiento')
            ->call('cambiarReporteActivo', 'mantenimiento_en_curso')
            ->html();

        $this->assertStringContainsString('No hay equipos en mantenimiento actualmente', $htmlMant);
        $this->assertStringContainsString('Cuando un equipo entre a mantenimiento, aparecerá aquí con su historial de reparaciones.', $htmlMant);

        $compRent = Livewire::test(ReportesPage::class)
            ->call('cambiarPestanaPrincipal', 'rentas');

        $this->assertStringContainsString('No hay equipos rentados actualmente', $compRent->html());
        $htmlVencidas = $compRent->call('cambiarReporteActivo', 'rentas_vencidas')->html();
        $this->assertStringContainsString('No hay rentas vencidas', $htmlVencidas);
        $this->assertStringContainsString('¡Bien! Todos los contratos de renta están vigentes.', $htmlVencidas);

        // 3. Verificar los 6 Reportes Principales vacíos
        $principalesEsperados = [
            'inventario_categoria' => 'No hay equipos por categoría',
            'equipos_area' => 'No hay equipos por área',
            'equipos_mantenimiento' => 'No hay equipos en mantenimiento actualmente',
            'equipos_baja_danados' => 'No hay solicitudes de baja pendientes',
            'solicitudes_tipo_estado' => 'No hay solicitudes de material',
            'movimientos_recientes' => 'Sin movimientos de Servicio Social',
        ];

        $component = Livewire::test(ReportesPage::class);
        foreach ($principalesEsperados as $repId => $tituloVacio) {
            $emptyMeta = SigemLegacyReportBuilder::getEmptyStatePrincipales($repId);
            $this->assertSame($tituloVacio, $emptyMeta['titulo']);

            // Para movimientos_recientes aseguramos BD sin actividades y limpiamos caché de reportes
            if ($repId === 'movimientos_recientes') {
                DB::table('activity_log')->delete();
                SigemReportExporter::clearCache();
            }

            $htmlTab = $component
                ->call('cambiarReportePrincipal', $repId)
                ->html();

            $this->assertStringContainsString('sigem-empty-state', $htmlTab);
            $this->assertStringContainsString($tituloVacio, $htmlTab);
        }
    }
}
