<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard as AdminDashboard;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\Inventario;
use App\Models\Mantenimiento;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Receptor;
use App\Models\Solicitud;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardQuickCardsYKpisClickTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AdminUserSeeder::class);

        $this->admin = User::where('email', 'admin@tecnm.edu.mx')->firstOrFail();
    }

    public function test_cambio_1_quick_cards_muestran_datos_operativos_reales(): void
    {
        $depto = Departamento::create(['nombre' => 'Depto Quick']);
        $area = Area::create(['nombre' => 'Lab Quick', 'id_departamento' => $depto->id_departamento]);
        $receptor = Receptor::create([
            'nombre' => 'Luis',
            'apellido_paterno' => 'Martínez',
            'apellido_materno' => 'Díaz',
            'id_area' => $area->id_area,
        ]);
        $unidad = UnidadMedida::create(['nombre' => 'Pieza', 'abreviatura' => 'pza']);
        $tipo = TipoMaterial::create(['nombre' => 'Laptop']);
        $marca = MarcaMaterial::create(['nombre' => 'Dell']);
        $mat = Material::create([
            'nombre' => 'Latitude 5420',
            'id_tipodematerial' => $tipo->id_tipodematerial,
            'id_marca' => $marca->id_marca,
            'id_unidad' => $unidad->id_unidad,
        ]);
        $inv = Inventario::create([
            'id_producto' => $mat->id_producto,
            'id_usuario' => $this->admin->id,
            'departamento_id' => $depto->id_departamento,
            'area_id' => $area->id_area,
            'codigo' => 'QC-001',
            'estado' => 'Disponible',
            'aprobado' => true,
            'estado_registro' => 'Aprobado',
            'fecha_registro' => now(),
        ]);

        // Mantenimientos: 2 pendientes de autorizar + 1 en proceso
        Mantenimiento::create([
            'id_inventario' => $inv->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Personal Técnico',
            'nombre_tecnico' => 'Técnico 1',
            'descripcion_falla' => 'Falla 1',
            'fecha_solicitud' => now(),
            'estado' => 'Pendiente Revision Admin',
        ]);
        Mantenimiento::create([
            'id_inventario' => $inv->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_mantenimiento' => 'Preventivo',
            'tipo_servicio' => 'Personal Técnico',
            'nombre_tecnico' => 'Técnico 2',
            'descripcion_falla' => 'Falla 2',
            'fecha_solicitud' => now(),
            'estado' => \App\Enums\EstadoMantenimiento::PendienteRevisionAdmin->value,
        ]);
        Mantenimiento::create([
            'id_inventario' => $inv->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Personal Técnico',
            'nombre_tecnico' => 'Técnico 3',
            'descripcion_falla' => 'Falla 3',
            'fecha_solicitud' => now(),
            'estado' => 'En proceso',
        ]);

        // Solicitudes: 1 pendiente + 1 autorizada hoy
        Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Temporal',
            'estado' => 'Pendiente',
            'fecha_solicitud' => now(),
        ]);
        Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Permanente',
            'estado' => 'Autorizado',
            'fecha_solicitud' => now(),
            'fecha_autorizacion' => now(),
        ]);

        activity()->causedBy($this->admin)->event('created')->log('Evento reciente de prueba');

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $html = Livewire::test(AdminDashboard::class)->html();

        // Card 1: Autorizar mantenimiento
        $this->assertStringContainsString('2 pendientes de autorizar', $html);
        $this->assertStringContainsString('1 en proceso', $html);

        // Card 2: Revisar solicitudes
        $this->assertStringContainsString('1 pendiente', $html);
        $this->assertStringContainsString('1 autorizada hoy', $html);

        // Card 3: Equipos en renta intacta
        $this->assertStringContainsString('Equipos en renta', $html);
        $this->assertStringContainsString('por vencer', $html);

        // Card 4: Ver bitácora
        $this->assertStringContainsString('Último:', $html);
        $this->assertStringContainsString('este mes', $html);
    }

    public function test_cambio_2_kpis_clickeables_filtran_tabla_y_css_compilado(): void
    {
        $depto = Departamento::create(['nombre' => 'Depto KPI']);
        $area = Area::create(['nombre' => 'Lab KPI', 'id_departamento' => $depto->id_departamento]);
        $unidad = UnidadMedida::create(['nombre' => 'Pieza', 'abreviatura' => 'pza']);
        $tipo = TipoMaterial::create(['nombre' => 'Monitor']);
        $marca = MarcaMaterial::create(['nombre' => 'LG']);
        $mat = Material::create([
            'nombre' => 'Monitor 24',
            'id_tipodematerial' => $tipo->id_tipodematerial,
            'id_marca' => $marca->id_marca,
            'id_unidad' => $unidad->id_unidad,
        ]);

        $eqDisp = Inventario::create([
            'id_producto' => $mat->id_producto,
            'id_usuario' => $this->admin->id,
            'departamento_id' => $depto->id_departamento,
            'area_id' => $area->id_area,
            'codigo' => 'KPI-DISP',
            'estado' => 'Disponible',
            'aprobado' => true,
            'estado_registro' => 'Aprobado',
            'fecha_registro' => now(),
        ]);
        $eqMant = Inventario::create([
            'id_producto' => $mat->id_producto,
            'id_usuario' => $this->admin->id,
            'departamento_id' => $depto->id_departamento,
            'area_id' => $area->id_area,
            'codigo' => 'KPI-MANT',
            'estado' => 'En Mantenimiento',
            'aprobado' => true,
            'estado_registro' => 'Aprobado',
            'fecha_registro' => now(),
        ]);
        $eqAsig = Inventario::create([
            'id_producto' => $mat->id_producto,
            'id_usuario' => $this->admin->id,
            'departamento_id' => $depto->id_departamento,
            'area_id' => $area->id_area,
            'codigo' => 'KPI-ASIG',
            'estado' => 'Asignado',
            'aprobado' => true,
            'estado_registro' => 'Aprobado',
            'fecha_registro' => now(),
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $component = Livewire::test(AdminDashboard::class);
        $html = $component->html();

        // Los 4 KPIs con wire:click y clase sigem-kpi--clickable (sin popover)
        $this->assertStringContainsString('wire:click="filtrarKPI(\'todos\')"', $html);
        $this->assertStringContainsString('wire:click="filtrarKPI(\'Disponible\')"', $html);
        $this->assertStringContainsString('wire:click="filtrarKPI(\'En Mantenimiento\')"', $html);
        $this->assertStringContainsString('wire:click="filtrarRequierenAtencionDirecto()"', $html);
        $this->assertSame(4, substr_count($html, 'sigem-kpi--clickable'));
        $this->assertStringNotContainsString('sigem-atencion-popover', $html);

        // Clic en Disponibles -> filtra solo Disponible
        $component->call('filtrarKPI', 'Disponible')
            ->assertSet('tableColumnSearches.estado', 'Disponible');
        $idsDisp = $component->instance()->getFilteredTableQuery()->pluck('id_inventario')->all();
        $this->assertSame([$eqDisp->id_inventario], $idsDisp);

        // Clic en En mantenimiento -> filtra solo En Mantenimiento
        $component->call('filtrarKPI', 'En Mantenimiento')
            ->assertSet('tableColumnSearches.estado', 'En Mantenimiento');
        $idsMant = $component->instance()->getFilteredTableQuery()->pluck('id_inventario')->all();
        $this->assertSame([$eqMant->id_inventario], $idsMant);

        // Clic en Equipos registrados ('todos') -> limpia filtro estado y muestra todos
        $component->call('filtrarKPI', 'todos');
        $idsTodos = $component->instance()->getFilteredTableQuery()->pluck('id_inventario')->all();
        $this->assertCount(3, $idsTodos);
        $this->assertContains($eqDisp->id_inventario, $idsTodos);
        $this->assertContains($eqMant->id_inventario, $idsTodos);
        $this->assertContains($eqAsig->id_inventario, $idsTodos);

        // CSS compilado contiene estilos de cursor pointer, hover sutil y quick-meta
        $css = file_get_contents(public_path('css/sigem-theme.css'));
        $this->assertNotFalse($css);
        $this->assertStringContainsString('.sigem-kpi--clickable{cursor:pointer', $css);
        $this->assertStringContainsString('.sigem-kpi--clickable:hover{box-shadow:0 2px 8px rgba(0,0,0,.08) !important}', $css);
        $this->assertStringContainsString('.sigem-quick-meta{', $css);
    }
}
