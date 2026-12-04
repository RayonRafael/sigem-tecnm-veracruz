<?php

namespace Tests\Feature;

use App\Filament\Pages\Dashboard as AdminDashboard;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\Inventario;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardRequierenAtencionTest extends TestCase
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

    public function test_kpi_requieren_atencion_muestra_popover_con_equipos_estado_departamento_y_acciones(): void
    {
        $depto = Departamento::create(['nombre' => 'Depto. de Sistemas']);
        $area = Area::create(['nombre' => 'Lab Cómputo', 'id_departamento' => $depto->id_departamento]);
        $unidad = UnidadMedida::create(['nombre' => 'Pieza', 'abreviatura' => 'pza']);
        $tipoCpu = TipoMaterial::create(['nombre' => 'CPU']);
        $tipoTec = TipoMaterial::create(['nombre' => 'Teclado']);
        $marcaHp = MarcaMaterial::create(['nombre' => 'HP']);
        $marcaLanix = MarcaMaterial::create(['nombre' => 'LANIX']);

        $matHp = Material::create([
            'nombre' => 'CPU DX2400',
            'id_tipodematerial' => $tipoCpu->id_tipodematerial,
            'id_marca' => $marcaHp->id_marca,
            'id_unidad' => $unidad->id_unidad,
        ]);
        $matLanix = Material::create([
            'nombre' => 'Teclado KU-0512',
            'id_tipodematerial' => $tipoTec->id_tipodematerial,
            'id_marca' => $marcaLanix->id_marca,
            'id_unidad' => $unidad->id_unidad,
        ]);

        $eqCambio = Inventario::create([
            'id_producto' => $matHp->id_producto,
            'id_usuario' => $this->admin->id,
            'departamento_id' => $depto->id_departamento,
            'area_id' => $area->id_area,
            'codigo' => 'ATN-001',
            'estado' => 'Cambio de área',
            'aprobado' => true,
            'estado_registro' => 'Aprobado',
            'fecha_registro' => now(),
        ]);

        $eqBaja = Inventario::create([
            'id_producto' => $matLanix->id_producto,
            'id_usuario' => $this->admin->id,
            'departamento_id' => $depto->id_departamento,
            'area_id' => $area->id_area,
            'codigo' => 'ATN-002',
            'estado' => 'Solicitud de baja',
            'aprobado' => true,
            'estado_registro' => 'Aprobado',
            'fecha_registro' => now(),
        ]);

        $eqDisp = Inventario::create([
            'id_producto' => $matHp->id_producto,
            'id_usuario' => $this->admin->id,
            'departamento_id' => $depto->id_departamento,
            'area_id' => $area->id_area,
            'codigo' => 'DISP-999',
            'estado' => 'Disponible',
            'aprobado' => true,
            'estado_registro' => 'Aprobado',
            'fecha_registro' => now(),
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $component = Livewire::test(AdminDashboard::class);
        $html = $component->html();

        // Popover presente con los 2 equipos, tipo de atención, departamento y acceso al detalle
        $this->assertStringContainsString('sigem-stat--atencion', $html);
        $this->assertStringContainsString('sigem-atencion-popover', $html);
        $this->assertStringContainsString('HP CPU DX2400', $html);
        $this->assertStringContainsString('LANIX Teclado KU-0512', $html);
        $this->assertStringContainsString('Cambio de área', $html);
        $this->assertStringContainsString('Solicitud de baja', $html);
        $this->assertStringContainsString('Depto. de Sistemas', $html);
        $this->assertStringContainsString("wire:click=\"verEquipo({$eqCambio->id_inventario})\"", $html);
        $this->assertStringContainsString("wire:click=\"verEquipo({$eqBaja->id_inventario})\"", $html);
        $this->assertStringNotContainsString("wire:click=\"verEquipo({$eqDisp->id_inventario})\"", substr($html, strpos($html, 'sigem-atencion-popover'), 2500));

        // Acción "Filtrar estos equipos en la tabla" filtra únicamente los que requieren atención
        $component->call('filtrarRequierenAtencion')
            ->assertSet('tableColumnSearches.estado', '__requieren_atencion__');

        $idsFiltrados = $component->instance()->getFilteredTableQuery()->pluck('id_inventario')->all();
        $this->assertContains($eqCambio->id_inventario, $idsFiltrados);
        $this->assertContains($eqBaja->id_inventario, $idsFiltrados);
        $this->assertNotContains($eqDisp->id_inventario, $idsFiltrados);
    }

    public function test_kpi_requieren_atencion_sin_pendientes_muestra_estado_vacio_y_css_compilado(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $html = Livewire::test(AdminDashboard::class)->html();

        $this->assertStringContainsString('sigem-atencion-empty', $html);
        $this->assertStringContainsString('No hay equipos pendientes de cambio de área ni baja.', $html);

        $css = file_get_contents(public_path('css/sigem-theme.css'));
        $this->assertNotFalse($css);
        $this->assertStringContainsString('.sigem-atencion-popover{', $css);
        $this->assertStringContainsString('.sigem-atencion-item{', $css);
        $this->assertStringContainsString('.sigem-stat--atencion{', $css);
    }
}
