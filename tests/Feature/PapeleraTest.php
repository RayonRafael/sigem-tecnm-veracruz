<?php

namespace Tests\Feature;

use App\Enums\EstadoInventario;
use App\Enums\EstadoMantenimiento;
use App\Enums\RoleEnum;
use App\Filament\Pages\ConfiguracionPage;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\Inventario;
use App\Models\Mantenimiento;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Proveedor;
use App\Models\Receptor;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Services\PapeleraService;
use App\Services\SafeDeleteService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PapeleraTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $ssUser;

    protected Departamento $deptoBase;

    protected Area $areaBase;

    protected TipoMaterial $tipoBase;

    protected MarcaMaterial $marcaBase;

    protected UnidadMedida $unidadBase;

    protected Material $materialBase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create([
            'name' => 'Admin Papelera',
            'email' => 'admin.papelera@tecnm.edu.mx',
            'password' => Hash::make('secret123'),
            'tipo_usuario' => RoleEnum::ADMIN->value,
            'activo' => true,
        ]);
        $this->admin->assignRole(RoleEnum::ADMIN->value);

        $this->ssUser = User::factory()->create([
            'name' => 'Servicio Social Papelera',
            'email' => 'ss.papelera@tecnm.edu.mx',
            'password' => Hash::make('secret123'),
            'tipo_usuario' => RoleEnum::SERVICIO_TIPO->value,
            'activo' => true,
        ]);
        $this->ssUser->assignRole(RoleEnum::SERVICIO_SOCIAL->value);

        $this->deptoBase = Departamento::create(['nombre' => 'Depto Base Papelera']);
        $this->areaBase = Area::create([
            'nombre' => 'Area Base Papelera',
            'id_departamento' => $this->deptoBase->id_departamento,
        ]);
        $this->tipoBase = TipoMaterial::create(['nombre' => 'Tipo Base Papelera']);
        $this->marcaBase = MarcaMaterial::create(['nombre' => 'Marca Base Papelera']);
        $this->unidadBase = UnidadMedida::create(['nombre' => 'Pieza Base']);
        $this->materialBase = Material::create([
            'nombre' => 'Material Base Papelera',
            'id_tipodematerial' => $this->tipoBase->id_tipodematerial,
            'id_marca' => $this->marcaBase->id_marca,
            'id_unidad' => $this->unidadBase->id_unidad,
            'stock_minimo' => 1,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->admin);
    }

    private function crearEquipoLibre(string $codigo): Inventario
    {
        return Inventario::create([
            'codigo' => $codigo,
            'num_serie' => 'SN-' . $codigo,
            'id_producto' => $this->materialBase->id_producto,
            'estado' => EstadoInventario::Disponible->value,
            'estado_registro' => 'Aprobado',
            'tipo_propiedad' => 'Propio',
            'area_id' => null,
            'departamento_id' => null,
            'id_usuario' => $this->admin->id,
            'fecha_registro' => '2026-06-10',
        ]);
    }

    public function test_papelera_muestra_registros_eliminados_de_todos_los_modelos(): void
    {
        $equipo = $this->crearEquipoLibre('PAP-EQ-001');
        $area = Area::create(['nombre' => 'Area Borrada 01', 'id_departamento' => $this->deptoBase->id_departamento]);
        $depto = Departamento::create(['nombre' => 'Depto Borrado 01']);
        $material = Material::create([
            'nombre' => 'Material Borrado 01',
            'id_tipodematerial' => $this->tipoBase->id_tipodematerial,
            'id_marca' => $this->marcaBase->id_marca,
            'id_unidad' => $this->unidadBase->id_unidad,
            'stock_minimo' => 0,
        ]);
        $tipoMat = TipoMaterial::create(['nombre' => 'Tipo Borrado 01']);
        $marca = MarcaMaterial::create(['nombre' => 'Marca Borrada 01']);
        $unidad = UnidadMedida::create(['nombre' => 'Unidad Borrada 01']);
        $proveedor = Proveedor::create(['nombre_empresa' => 'Proveedor Borrado SA', 'activo' => true]);
        $receptor = Receptor::create([
            'nombre' => 'Juan',
            'apellido_paterno' => 'Papelera',
            'tipo' => 'Docente',
            'id_area' => $this->areaBase->id_area,
        ]);
        $salon = \App\Models\Salon::create([
            'nombre' => 'Aula Borrada 01',
            'area_id' => $this->areaBase->id_area,
        ]);
        $tipoReceptor = \App\Models\TipoReceptor::create([
            'nombre' => 'Tipo Receptor Borrado 01',
            'activo' => true,
        ]);

        foreach ([$equipo, $area, $depto, $material, $tipoMat, $marca, $unidad, $proveedor, $receptor, $salon, $tipoReceptor] as $record) {
            $record->delete();
        }

        $res = PapeleraService::obtenerEliminados(perPage: 50);

        $this->assertSame(11, $res['total']);
        $tiposEncontrados = array_values(array_unique(array_column($res['datos'], 'tipo')));
        sort($tiposEncontrados);

        $tiposEsperados = array_keys(PapeleraService::MODELOS);
        sort($tiposEsperados);
        $this->assertSame($tiposEsperados, $tiposEncontrados);

        Livewire::test(ConfiguracionPage::class)
            ->call('setTab', 'papelera')
            ->set('papeleraPerPage', 50)
            ->assertSee('PAP-EQ-001')
            ->assertSee('Area Borrada 01')
            ->assertSee('Depto Borrado 01')
            ->assertSee('Material Borrado 01')
            ->assertSee('Tipo Borrado 01')
            ->assertSee('Marca Borrada 01')
            ->assertSee('Unidad Borrada 01')
            ->assertSee('Proveedor Borrado SA')
            ->assertSee('Juan Papelera')
            ->assertSee('Aula Borrada 01')
            ->assertSee('Tipo Receptor Borrado 01');
    }

    public function test_papelera_filtra_por_tipo_de_modelo(): void
    {
        $equipo = $this->crearEquipoLibre('FILTRO-EQ-01');
        $marca = MarcaMaterial::create(['nombre' => 'Marca Filtro Unica']);
        $equipo->delete();
        $marca->delete();

        Livewire::test(ConfiguracionPage::class)
            ->call('setTab', 'papelera')
            ->set('papeleraTipo', 'marca_material')
            ->assertSee('Marca Filtro Unica')
            ->assertDontSee('FILTRO-EQ-01')
            ->call('seleccionarTipoPapelera', 'inventario')
            ->assertSet('papeleraTipo', 'inventario')
            ->assertSee('FILTRO-EQ-01')
            ->assertDontSee('Marca Filtro Unica');
    }

    public function test_papelera_busca_por_texto(): void
    {
        $marca1 = MarcaMaterial::create(['nombre' => 'Cisco Catalyst Borrada']);
        $marca2 = MarcaMaterial::create(['nombre' => 'Epson Proyector Borrada']);
        $marca1->delete();
        $marca2->delete();

        Livewire::test(ConfiguracionPage::class)
            ->call('setTab', 'papelera')
            ->set('papeleraBusqueda', 'Catalyst')
            ->assertSee('Cisco Catalyst Borrada')
            ->assertDontSee('Epson Proyector Borrada');
    }

    public function test_papelera_filtra_por_rango_de_fechas(): void
    {
        $antigua = MarcaMaterial::create(['nombre' => 'Marca Enero Antigua']);
        $reciente = MarcaMaterial::create(['nombre' => 'Marca Diciembre Reciente']);

        $antigua->delete();
        $reciente->delete();

        MarcaMaterial::onlyTrashed()
            ->where('id_marca', $antigua->id_marca)
            ->update(['deleted_at' => Carbon::parse('2026-01-15 10:00:00')]);

        MarcaMaterial::onlyTrashed()
            ->where('id_marca', $reciente->id_marca)
            ->update(['deleted_at' => Carbon::parse('2026-12-05 14:00:00')]);

        Livewire::test(ConfiguracionPage::class)
            ->call('setTab', 'papelera')
            ->set('papeleraFechaDesde', '2026-12-01')
            ->set('papeleraFechaHasta', '2026-12-31')
            ->assertSee('Marca Diciembre Reciente')
            ->assertDontSee('Marca Enero Antigua');
    }

    public function test_restaurar_registro_desde_papelera_lo_devuelve_activo(): void
    {
        $marca = MarcaMaterial::create(['nombre' => 'Marca Para Restaurar']);
        $marca->delete();

        $this->assertSoftDeleted('marca_material', ['id_marca' => $marca->id_marca]);

        Livewire::test(ConfiguracionPage::class)
            ->call('setTab', 'papelera')
            ->call('restaurarPapelera', 'marca_material', $marca->id_marca)
            ->assertNotified('Registro restaurado');

        $this->assertDatabaseHas('marca_material', [
            'id_marca' => $marca->id_marca,
            'deleted_at' => null,
        ]);
        $this->assertSame(0, PapeleraService::contarPorTipo()['marca_material']);
    }

    public function test_purgar_registro_lo_elimina_permanentemente_de_la_bd(): void
    {
        $marca = MarcaMaterial::create(['nombre' => 'Marca Para Purgar']);
        $marcaId = $marca->id_marca;
        $marca->delete();

        Livewire::test(ConfiguracionPage::class)
            ->call('setTab', 'papelera')
            ->call('purgarPapelera', 'marca_material', $marcaId)
            ->assertNotified('Registro purgado permanentemente');

        $this->assertDatabaseMissing('marca_material', ['id_marca' => $marcaId]);
    }

    public function test_purgar_con_dependencias_muestra_mensaje_de_bloqueo(): void
    {
        // Caso 1: Marca con Material en papelera que aún la referencia (FK ON DELETE RESTRICT)
        $marca = MarcaMaterial::create(['nombre' => 'Marca Con Hijo Trashed']);
        $material = Material::create([
            'nombre' => 'Material Hijo Trashed',
            'id_tipodematerial' => $this->tipoBase->id_tipodematerial,
            'id_marca' => $marca->id_marca,
            'id_unidad' => $this->unidadBase->id_unidad,
            'stock_minimo' => 0,
        ]);
        $material->delete();
        $marca->delete();

        $motivo = SafeDeleteService::verificarPurga('marca_material', $marca->id_marca);
        $this->assertNotNull($motivo);
        $this->assertStringContainsString('1 materiales en papelera', $motivo);

        Livewire::test(ConfiguracionPage::class)
            ->call('setTab', 'papelera')
            ->call('purgarPapelera', 'marca_material', $marca->id_marca)
            ->assertNotified('No se puede purgar');

        // El registro sigue intacto en BD (no hubo error 500 ni purga indebida)
        $this->assertDatabaseHas('marca_material', ['id_marca' => $marca->id_marca]);

        // Caso 2: Equipo en papelera que tiene un mantenimiento en historial técnico
        $equipo = $this->crearEquipoLibre('EQ-CON-MANT-01');
        Mantenimiento::create([
            'id_inventario' => $equipo->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_servicio' => 'Personal Técnico',
            'tipo_mantenimiento' => 'Correctivo',
            'nombre_tecnico' => 'Técnico 1',
            'descripcion_falla' => 'Mantenimiento histórico de prueba',
            'fecha_solicitud' => '2026-06-10',
            'estado' => EstadoMantenimiento::Cancelado->value,
        ]);
        $equipo->delete();

        $motivoEq = SafeDeleteService::verificarPurga('inventario', $equipo->id_inventario);
        $this->assertNotNull($motivoEq);
        $this->assertStringContainsString('1 mantenimiento(s)', $motivoEq);

        Livewire::test(ConfiguracionPage::class)
            ->call('setTab', 'papelera')
            ->call('purgarPapelera', 'inventario', $equipo->id_inventario)
            ->assertNotified('No se puede purgar');

        $this->assertDatabaseHas('inventario', ['id_inventario' => $equipo->id_inventario]);
    }

    public function test_papelera_muestra_conteo_por_tipo(): void
    {
        $this->crearEquipoLibre('CNT-EQ-01')->delete();
        $this->crearEquipoLibre('CNT-EQ-02')->delete();
        MarcaMaterial::create(['nombre' => 'CNT Marca 1'])->delete();
        Proveedor::create(['nombre_empresa' => 'CNT Proveedor 1', 'activo' => true])->delete();

        $conteos = PapeleraService::contarPorTipo();
        $this->assertSame(2, $conteos['inventario']);
        $this->assertSame(1, $conteos['marca_material']);
        $this->assertSame(1, $conteos['proveedor']);
        $this->assertSame(0, $conteos['area']);

        $resumen = PapeleraService::resumenPorTipo();
        $this->assertSame(4, $resumen['total']);

        Livewire::test(ConfiguracionPage::class)
            ->call('setTab', 'papelera')
            ->assertSee('4 elementos eliminados')
            ->assertSee('Equipos')
            ->assertSee('Marcas')
            ->assertSee('Proveedores');
    }

    public function test_papelera_pagina_correctamente(): void
    {
        for ($i = 1; $i <= 15; $i++) {
            $m = MarcaMaterial::create(['nombre' => sprintf('Marca Pag %02d', $i)]);
            $m->delete();
        }

        $pagina1 = PapeleraService::obtenerEliminados(page: 1, perPage: 10);
        $pagina2 = PapeleraService::obtenerEliminados(page: 2, perPage: 10);

        $this->assertSame(15, $pagina1['total']);
        $this->assertSame(10, $pagina1['mostrando']);
        $this->assertSame(2, $pagina1['last_page']);
        $this->assertSame(1, $pagina1['from']);
        $this->assertSame(10, $pagina1['to']);

        $this->assertSame(5, $pagina2['mostrando']);
        $this->assertSame(11, $pagina2['from']);
        $this->assertSame(15, $pagina2['to']);

        Livewire::test(ConfiguracionPage::class)
            ->call('setTab', 'papelera')
            ->assertSee('Página 1 de 2')
            ->call('nextPapeleraPage', 2)
            ->assertSet('papeleraPage', 2)
            ->assertSee('Página 2 de 2')
            ->call('previousPapeleraPage')
            ->assertSet('papeleraPage', 1);
    }

    public function test_papelera_muestra_vacio_cuando_no_hay_eliminados(): void
    {
        Livewire::test(ConfiguracionPage::class)
            ->call('setTab', 'papelera')
            ->assertSee('0 elementos eliminados')
            ->assertSee('La papelera está vacía');
    }

    public function test_solo_admin_puede_ver_la_papelera(): void
    {
        $this->actingAs($this->admin)
            ->get('/admin/configuracion?tab=papelera')
            ->assertOk()
            ->assertSee('Papelera');

        $this->actingAs($this->ssUser)
            ->get('/admin/configuracion?tab=papelera')
            ->assertForbidden();
    }

    public function test_solo_admin_puede_restaurar(): void
    {
        $marca = MarcaMaterial::create(['nombre' => 'Marca Protegida Restaurar']);
        $marca->delete();

        $this->actingAs($this->ssUser);
        $page = new ConfiguracionPage();

        try {
            $page->restaurarPapelera('marca_material', $marca->id_marca);
            $this->fail('Un usuario de Servicio Social no debe poder restaurar registros de papelera.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertSoftDeleted('marca_material', ['id_marca' => $marca->id_marca]);
    }

    public function test_solo_admin_puede_purgar(): void
    {
        $marca = MarcaMaterial::create(['nombre' => 'Marca Protegida Purgar']);
        $marca->delete();

        $this->actingAs($this->ssUser);
        $page = new ConfiguracionPage();

        try {
            $page->purgarPapelera('marca_material', $marca->id_marca);
            $this->fail('Un usuario de Servicio Social no debe poder purgar registros de papelera.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertSoftDeleted('marca_material', ['id_marca' => $marca->id_marca]);
    }

    public function test_purga_registra_en_activity_log(): void
    {
        $depto = Departamento::create(['nombre' => 'Depto Auditado Purga']);
        $deptoId = $depto->id_departamento;
        $depto->delete();

        PapeleraService::purgar('departamento', $deptoId);

        $this->assertDatabaseMissing('departamento', ['id_departamento' => $deptoId]);

        $log = Activity::query()
            ->where('event', 'force_deleted')
            ->where('causer_id', $this->admin->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($log);
        $this->assertStringContainsString('Depto Auditado Purga', (string) $log->description);
        $this->assertSame('departamento', $log->properties['tipo'] ?? null);
        $this->assertSame($deptoId, $log->properties['registro_id'] ?? null);
    }

    public function test_purgar_action_muestra_confirmacion_irreversible_y_ejecuta(): void
    {
        $unidad = UnidadMedida::create(['nombre' => 'Unidad Modal Purga']);
        $unidadId = $unidad->id_unidad;
        $unidad->delete();

        Livewire::test(ConfiguracionPage::class)
            ->call('setTab', 'papelera')
            ->mountAction('purgarPapelera', ['tipo' => 'unidad_medida', 'id' => $unidadId])
            ->assertSee('Esta vez SÍ es irreversible')
            ->callMountedAction()
            ->assertNotified('Registro purgado permanentemente');

        $this->assertDatabaseMissing('unidad_medida', ['id_unidad' => $unidadId]);
    }
}
