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

    public function test_kpi_requieren_atencion_filtra_directo_sin_popover_ni_flecha(): void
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

        // Los 4 KPIs son clickeables con cursor pointer y SIN popover ni flecha ▾
        $this->assertSame(4, substr_count($html, 'sigem-kpi--clickable'));
        $this->assertStringContainsString('wire:click="filtrarRequierenAtencionDirecto()"', $html);
        $this->assertStringNotContainsString('sigem-atencion-popover', $html);
        $this->assertStringNotContainsString('openAtencion', $html);
        $this->assertStringNotContainsString('sigem-stat-caret', $html);

        // Clic directo filtra únicamente los equipos que requieren atención
        $component->call('filtrarRequierenAtencionDirecto')
            ->assertSet('tableColumnSearches.estado', '__requieren_atencion__');

        $idsFiltrados = $component->instance()->getFilteredTableQuery()->pluck('id_inventario')->all();
        $this->assertContains($eqCambio->id_inventario, $idsFiltrados);
        $this->assertContains($eqBaja->id_inventario, $idsFiltrados);
        $this->assertNotContains($eqDisp->id_inventario, $idsFiltrados);
    }

    public function test_css_compilado_sin_popover_y_con_escala_tipografica_global(): void
    {
        $css = file_get_contents(public_path('css/sigem-theme.css'));
        $this->assertNotFalse($css);

        // Popover eliminado del CSS y cursor pointer preservado en los KPIs
        $this->assertStringNotContainsString('.sigem-atencion-popover', $css);
        $this->assertStringNotContainsString('.sigem-atencion-item', $css);
        $this->assertStringNotContainsString('.sigem-stat--atencion', $css);
        $this->assertStringContainsString('.sigem-kpi--clickable{cursor:pointer', $css);

        // Escala tipográfica ampliada (Fix Visual 6)
        $this->assertStringContainsString('font-size:15px !important', $css);
        $this->assertStringContainsString('input::placeholder,textarea::placeholder{font-size:14.5px !important}', $css);
        $this->assertStringContainsString('.fi-fo-field-label,.fi-fo-field-wrp-label,.fi-fo-field-wrp-label span,label:not(.fi-btn),.sigem-label{font-size:14px !important}', $css);
        $this->assertStringContainsString('select option{font-size:15px !important}', $css);
        $this->assertStringContainsString('.sigem-table-modern tbody td,.fi-ta-table td,.sigem-cat-table td{font-size:13.5px !important}', $css);
        $this->assertStringContainsString('.sigem-table-modern thead th,.fi-ta-table th,.fi-ta-table thead th span,.sigem-cat-table th{font-size:12px !important}', $css);
        $this->assertStringContainsString('button:not(.sigem-logout),.fi-btn,.sigem-btn{font-size:14px !important}', $css);
        $this->assertStringContainsString('.sigem-quick-meta,.sigem-stat-sub,.sigem-stat-hint{font-size:12.5px !important}', $css);
    }
}
