<?php

namespace Tests\Feature;

use App\Enums\EstadoInventario;
use App\Enums\EstadoMantenimiento;
use App\Enums\EstadoSolicitud;
use App\Enums\RoleEnum;
use App\Enums\TipoMantenimiento;
use App\Enums\TipoMovimientoSolicitud;
use App\Filament\Pages\ConfiguracionPage;
use App\Filament\Pages\ReportesPage;
use App\Filament\ServicioSocial\Pages\CatalogosPage as SSCatalogosPage;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\HistorialEstado;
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
use App\Support\SigemReportExporter;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class FiltrosTablasTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $ss;

    protected Departamento $deptoSistemas;

    protected Departamento $deptoIndustrial;

    protected Area $areaRedes;

    protected Area $areaLab;

    protected TipoMaterial $tipoPc;

    protected TipoMaterial $tipoImpresora;

    protected MarcaMaterial $marcaDell;

    protected MarcaMaterial $marcaHp;

    protected UnidadMedida $unidadPieza;

    protected Material $matDellPc;

    protected Material $matHpImp;

    protected Receptor $receptorSistemas;

    protected Receptor $receptorIndustrial;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->admin = User::factory()->create([
            'name' => 'Admin Filtros',
            'email' => 'admin.filtros@tecnm.edu.mx',
            'tipo_usuario' => RoleEnum::ADMIN->value,
            'activo' => true,
        ]);
        $this->admin->assignRole(RoleEnum::ADMIN->value);

        $this->ss = User::factory()->create([
            'name' => 'Servicio Filtros',
            'email' => 'ss.filtros@tecnm.edu.mx',
            'tipo_usuario' => RoleEnum::SERVICIO_TIPO->value,
            'activo' => true,
        ]);
        $this->ss->assignRole(RoleEnum::SERVICIO_SOCIAL->value);

        $this->deptoSistemas = Departamento::create(['nombre' => 'Depto Sistemas Filtros', 'encargado' => 'Jefe Sistemas']);
        $this->deptoIndustrial = Departamento::create(['nombre' => 'Depto Industrial Filtros', 'encargado' => 'Jefe Industrial']);

        $this->areaRedes = Area::create(['nombre' => 'Área Redes Filtros', 'id_departamento' => $this->deptoSistemas->id_departamento]);
        $this->areaLab = Area::create(['nombre' => 'Área Lab Industrial', 'id_departamento' => $this->deptoIndustrial->id_departamento]);

        $this->tipoPc = TipoMaterial::create(['nombre' => 'Computadora Filtro', 'familia' => 'Cómputo']);
        $this->tipoImpresora = TipoMaterial::create(['nombre' => 'Impresora Filtro', 'familia' => 'Periféricos']);

        $this->marcaDell = MarcaMaterial::create(['nombre' => 'DellFiltro']);
        $this->marcaHp = MarcaMaterial::create(['nombre' => 'HPFiltro']);
        $this->unidadPieza = UnidadMedida::create(['nombre' => 'PiezaFiltro']);

        $this->matDellPc = Material::create([
            'nombre' => 'OptiPlex Filtro 7090',
            'modelo' => 'OPT-7090',
            'id_marca' => $this->marcaDell->id_marca,
            'id_tipodematerial' => $this->tipoPc->id_tipodematerial,
            'id_unidad' => $this->unidadPieza->id_unidad,
            'stock_minimo' => 2,
        ]);

        $this->matHpImp = Material::create([
            'nombre' => 'LaserJet Filtro 400',
            'modelo' => 'LJ-400',
            'id_marca' => $this->marcaHp->id_marca,
            'id_tipodematerial' => $this->tipoImpresora->id_tipodematerial,
            'id_unidad' => $this->unidadPieza->id_unidad,
            'stock_minimo' => 5,
        ]);

        $this->receptorSistemas = Receptor::create([
            'nombre' => 'Carlos',
            'apellido_paterno' => 'Mendoza',
            'tipo' => 'Docente',
            'id_area' => $this->areaRedes->id_area,
        ]);

        $this->receptorIndustrial = Receptor::create([
            'nombre' => 'Laura',
            'apellido_paterno' => 'Salinas',
            'tipo' => 'Administrativo',
            'id_area' => $this->areaLab->id_area,
        ]);

        SigemReportExporter::clearCache();
    }

    protected function crearEquipo(array $attrs = []): Inventario
    {
        return Inventario::create(array_merge([
            'codigo' => 'FIL-' . strtoupper(uniqid()),
            'num_serie' => 'SN-' . strtoupper(uniqid()),
            'id_producto' => $this->matDellPc->id_producto,
            'id_usuario' => $this->admin->id,
            'departamento_id' => $this->deptoSistemas->id_departamento,
            'area_id' => $this->areaRedes->id_area,
            'estado' => EstadoInventario::Disponible->value,
            'estado_registro' => 'Aprobado',
            'tipo_propiedad' => 'Propio',
            'fecha_registro' => '2026-06-10',
        ], $attrs));
    }

    public function test_reportes_principales_filtran_por_texto_depto_estado_y_limpian_filtros(): void
    {
        $eq1 = $this->crearEquipo([
            'codigo' => 'EQ-SIS-001',
            'estado' => EstadoInventario::Disponible->value,
            'departamento_id' => $this->deptoSistemas->id_departamento,
            'area_id' => $this->areaRedes->id_area,
        ]);
        $eq2 = $this->crearEquipo([
            'codigo' => 'EQ-IND-002',
            'id_producto' => $this->matHpImp->id_producto,
            'estado' => EstadoInventario::Disponible->value,
            'departamento_id' => $this->deptoIndustrial->id_departamento,
            'area_id' => $this->areaLab->id_area,
        ]);
        $this->crearEquipo([
            'codigo' => 'EQ-DAN-003',
            'estado' => EstadoInventario::SolicitudDeBaja->value,
            'departamento_id' => $this->deptoIndustrial->id_departamento,
            'area_id' => $this->areaLab->id_area,
        ]);

        Mantenimiento::create([
            'id_inventario' => $eq1->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_servicio' => 'Personal Técnico',
            'tipo_mantenimiento' => 'Preventivo',
            'nombre_tecnico' => 'Técnico Alfa',
            'descripcion_falla' => 'Limpieza preventiva',
            'fecha_solicitud' => '2026-06-05',
            'estado' => EstadoMantenimiento::PendienteRevisionAdmin->value,
        ]);
        Mantenimiento::create([
            'id_inventario' => $eq2->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_servicio' => 'Personal Técnico',
            'tipo_mantenimiento' => 'Correctivo',
            'nombre_tecnico' => 'Técnico Beta',
            'descripcion_falla' => 'Fuente dañada',
            'fecha_solicitud' => '2026-06-15',
            'estado' => EstadoMantenimiento::EnProceso->value,
        ]);

        SigemReportExporter::clearCache();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $lw = Livewire::test(ReportesPage::class)
            ->call('cambiarReportePrincipal', 'equipos_mantenimiento');

        // Sin filtros: ambos equipos visibles
        $lw->assertSee('EQ-SIS-001')->assertSee('EQ-IND-002');

        // Filtrar por tipo Correctivo -> solo EQ-IND-002 y muestra contador "Mostrando 1 de 2 resultados"
        $lw->set('filtroTipo', 'Correctivo')
            ->assertSee('EQ-IND-002')
            ->assertDontSee('EQ-SIS-001')
            ->assertSee('Mostrando 1 de 2 resultados')
            ->assertSee('Quitar filtros')
            ->assertSee('sigem-col-filter', false);

        // Limpiar filtros restaura ambos registros
        $lw->call('limpiarFiltrosNuevosReportes')
            ->assertSet('filtroTipo', '')
            ->assertSee('EQ-SIS-001')
            ->assertSee('EQ-IND-002');

        // Tabla agregada simple (inventario_categoria) NO debe tener selects de filtro por columna
        $lw->call('cambiarReportePrincipal', 'inventario_categoria')
            ->assertDontSee('sigem-col-filter', false);

        // Filtrar por búsqueda de texto en solicitudes de baja/dañados
        $lw->call('cambiarReportePrincipal', 'equipos_baja_danados')
            ->set('filtroSearch', 'EQ-DAN-003')
            ->assertSee('EQ-DAN-003')
            ->assertSee('Mostrando 1 de 1 resultados');

        // Exportación de reporte principal respeta los filtros activos (solo 1 fila exportada)
        $datosFiltradosExport = $lw->instance()->getDatosReporte('equipos_baja_danados', 'xlsx');
        $this->assertCount(1, $datosFiltradosExport['rows']);
        $this->assertSame('EQ-DAN-003', $datosFiltradosExport['rows'][0]['codigo']);
    }

    public function test_reportes_nuevos_filtran_antes_de_paginar_y_resetean_pagina(): void
    {
        // Crear 12 equipos en Sistemas (para forzar 2 páginas de 10) + 1 en Industrial
        for ($i = 1; $i <= 12; $i++) {
            $this->crearEquipo([
                'codigo' => sprintf('BULK-SIS-%02d', $i),
                'estado' => $i <= 2 ? EstadoInventario::Asignado->value : EstadoInventario::Disponible->value,
                'departamento_id' => $this->deptoSistemas->id_departamento,
                'area_id' => $this->areaRedes->id_area,
            ]);
        }
        $this->crearEquipo([
            'codigo' => 'UNICO-IND-99',
            'id_producto' => $this->matHpImp->id_producto,
            'estado' => EstadoInventario::Asignado->value,
            'departamento_id' => $this->deptoIndustrial->id_departamento,
            'area_id' => $this->areaLab->id_area,
        ]);

        // Rentas: 1 Vigente (Proveedor A) y 1 Vencida (Proveedor B)
        $provA = Proveedor::create([
            'nombre_empresa' => 'Proveedor Alfa Renta',
            'rfc' => 'PAR260101AAA',
            'activo' => true,
        ]);
        $provB = Proveedor::create([
            'nombre_empresa' => 'Proveedor Beta Renta',
            'rfc' => 'PBR260101BBB',
            'activo' => true,
        ]);
        $this->crearEquipo([
            'codigo' => 'RENT-VIG-01',
            'tipo_propiedad' => 'Rentado',
            'id_proveedor' => $provA->id_proveedor,
            'fecha_fin_renta' => Carbon::now()->addYear(),
        ]);
        $this->crearEquipo([
            'codigo' => 'RENT-VENC-02',
            'tipo_propiedad' => 'Rentado',
            'id_proveedor' => $provB->id_proveedor,
            'fecha_fin_renta' => Carbon::now()->subDays(15),
        ]);

        // Baja para histórico
        $baja = $this->crearEquipo([
            'codigo' => 'BAJA-FIL-01',
            'estado' => EstadoInventario::DadoDeBaja->value,
            'motivo_baja' => 'Obsolescencia programada',
            'fecha_baja' => Carbon::create(2026, 6, 12, 10, 0, 0),
        ]);

        HistorialEstado::create([
            'id_inventario' => $baja->id_inventario,
            'id_usuario' => $this->admin->id,
            'estado_anterior' => EstadoInventario::Disponible->value,
            'estado_nuevo' => EstadoInventario::DadoDeBaja->value,
            'motivo_cambio' => 'Cambio de área: Bodega → Soporte',
            'fecha_cambio' => Carbon::create(2026, 6, 12, 10, 0, 0),
        ]);

        SigemReportExporter::clearCache();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // 1. Inventario General: verificar filtro MARCA en encabezado + combinación con Depto/Tipo + reset de paginación
        $lw = Livewire::test(ReportesPage::class)
            ->call('cambiarPestanaPrincipal', 'inventario')
            ->call('cambiarReporteActivo', 'inventario_general')
            ->assertSee('sigem-col-filter', false)
            ->assertSee('wire:model.live="filtroMarcaId"', false)
            ->call('cambiarPaginaNuevoReporte', 'inventario_general', 2)
            ->set('filtroMarcaId', (string) $this->marcaHp->id_marca)
            ->assertSee('UNICO-IND-99')
            ->assertDontSee('BULK-SIS-01')
            ->set('filtroDepartamentoId', (string) $this->deptoIndustrial->id_departamento)
            ->set('filtroTipo', (string) $this->tipoImpresora->id_tipodematerial)
            ->assertSee('UNICO-IND-99')
            ->assertDontSee('BULK-SIS-01');

        $this->assertSame(1, $lw->instance()->getPaginaNuevoReporte('inventario_general'));

        // Datos exportables de Nuevo Reporte respetan filtros combinados (1 fila)
        $datosNuevoExport = $lw->instance()->getDatosNuevoReporte('inventario_general');
        $this->assertCount(1, $datosNuevoExport['rows']);
        $this->assertSame('UNICO-IND-99', $datosNuevoExport['rows'][0][0]);

        // Limpiar filtros restaura los equipos de página 1
        $lw->call('limpiarFiltrosNuevosReportes')
            ->assertSet('filtroMarcaId', '')
            ->assertSee('BULK-SIS-01');

        // Tabla agregada simple (mantenimiento_por_mes) NO renderiza filtros en encabezados
        $lw->call('cambiarPestanaPrincipal', 'mantenimiento')
            ->call('cambiarReporteActivo', 'mantenimiento_por_mes')
            ->assertDontSee('sigem-col-filter', false);

        // 2. Rentas: filtrar por Proveedor y estado Vencida
        $lw->call('cambiarPestanaPrincipal', 'rentas')
            ->call('cambiarReporteActivo', 'rent_seguimiento')
            ->assertSee('wire:model.live="filtroProveedorId"', false)
            ->set('filtroProveedorId', (string) $provA->id_proveedor)
            ->assertSee('RENT-VIG-01')
            ->assertDontSee('RENT-VENC-02')
            ->set('filtroProveedorId', '')
            ->set('filtroEstado', 'Vencida')
            ->assertSee('RENT-VENC-02')
            ->assertDontSee('RENT-VIG-01');

        // 3. Histórico de bajas: filtrar por Tipo Propiedad y texto de motivo
        $lw->call('limpiarFiltrosNuevosReportes')
            ->call('cambiarPestanaPrincipal', 'historico')
            ->call('cambiarReporteActivo', 'historico_bajas')
            ->assertSee('wire:model.live="filtroPropiedad"', false)
            ->set('filtroPropiedad', 'Propio')
            ->set('filtroSearch', 'Obsolescencia')
            ->assertSee('BAJA-FIL-01')
            ->set('filtroPropiedad', 'Rentado')
            ->assertDontSee('BAJA-FIL-01');
    }

    public function test_reportes_formatos_pdf_filtran_por_texto_depto_y_fechas(): void
    {
        $sol1 = Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $this->receptorSistemas->id_receptor,
            'tipo_movimiento' => 'Asignacion Permanente',
            'estado' => EstadoSolicitud::Autorizado->value,
            'fecha_solicitud' => '2026-03-10',
            'observaciones' => 'Entrega sala redes',
        ]);
        $sol2 = Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $this->receptorIndustrial->id_receptor,
            'tipo_movimiento' => 'Asignacion Temporal',
            'estado' => EstadoSolicitud::Completado->value,
            'fecha_solicitud' => '2026-07-20',
            'observaciones' => 'Entrega industrial',
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $lw = Livewire::test(ReportesPage::class)
            ->call('cambiarPestanaPrincipal', 'formatos')
            ->call('cambiarPestanaFormato', 'entrega')
            ->set('formatoSearch', 'Carlos');

        $solicitudes = $lw->instance()->getSolicitudesParaFormato();
        $this->assertCount(1, $solicitudes);
        $this->assertSame($sol1->id_solicitud, $solicitudes->first()->id_solicitud);

        // Filtrar por rango de fecha que solo incluya sol2
        $lw->call('limpiarFiltrosFormatos')
            ->set('formatoFechaDesde', '2026-07-01')
            ->set('formatoFechaHasta', '2026-07-31');

        $solicitudesFecha = $lw->instance()->getSolicitudesParaFormato();
        $this->assertCount(1, $solicitudesFecha);
        $this->assertSame($sol2->id_solicitud, $solicitudesFecha->first()->id_solicitud);

        // Limpiar restaura ambas
        $lw->call('limpiarFiltrosFormatos');
        $this->assertCount(2, $lw->instance()->getSolicitudesParaFormato());

        // Orden de Trabajo: verificar filtro Tipo servicio en encabezado
        $eqFmt = $this->crearEquipo(['codigo' => 'FMT-ORD-01']);
        Mantenimiento::create([
            'id_inventario' => $eqFmt->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_servicio' => 'Personal Técnico',
            'tipo_mantenimiento' => 'Preventivo',
            'nombre_tecnico' => 'Tec Prev',
            'descripcion_falla' => 'Revisión preventiva',
            'fecha_solicitud' => '2026-06-10',
            'estado' => EstadoMantenimiento::EnProceso->value,
        ]);
        Mantenimiento::create([
            'id_inventario' => $eqFmt->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_servicio' => 'Personal Técnico',
            'tipo_mantenimiento' => 'Correctivo',
            'nombre_tecnico' => 'Tec Corr',
            'descripcion_falla' => 'Cambio de disco',
            'fecha_solicitud' => '2026-06-11',
            'estado' => EstadoMantenimiento::EnProceso->value,
        ]);

        $lw->call('cambiarPestanaFormato', 'orden_trabajo')
            ->assertSee('wire:model.live="formatoTipoServicio"', false)
            ->set('formatoTipoServicio', 'Correctivo');
        $this->assertCount(1, $lw->instance()->getMantenimientosParaOrdenFormato());
        $this->assertSame('Correctivo', $lw->instance()->getMantenimientosParaOrdenFormato()->first()->tipo_mantenimiento);
    }

    public function test_configuracion_bitacora_filtra_por_fecha_usuario_accion_modelo_texto_y_pagina(): void
    {
        Activity::query()->delete();

        // Crear 12 eventos para probar paginación + filtros combinados
        for ($i = 1; $i <= 11; $i++) {
            Activity::create([
                'log_name' => 'default',
                'description' => "Evento masivo {$i}",
                'subject_type' => Inventario::class,
                'subject_id' => $i,
                'causer_type' => User::class,
                'causer_id' => $this->admin->id,
                'event' => 'created',
                'properties' => ['equipo_codigo' => "BIT-{$i}"],
                'created_at' => Carbon::create(2026, 2, 10, 10, $i, 0),
                'updated_at' => Carbon::create(2026, 2, 10, 10, $i, 0),
            ]);
        }

        Activity::create([
            'log_name' => 'default',
            'description' => 'Actualizacion especial de material',
            'subject_type' => Material::class,
            'subject_id' => $this->matDellPc->id_producto,
            'causer_type' => User::class,
            'causer_id' => $this->ss->id,
            'event' => 'updated',
            'properties' => [],
            'created_at' => Carbon::create(2026, 8, 15, 14, 0, 0),
            'updated_at' => Carbon::create(2026, 8, 15, 14, 0, 0),
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $lw = Livewire::test(ConfiguracionPage::class)
            ->call('setTab', 'bitacora')
            ->set('bitacoraPerPage', 10);

        // Página 1 tiene 10 filas de 12 totales; avanzar a página 2 tiene 2 filas
        $resP1 = $lw->instance()->getBitacoraResumen();
        $this->assertSame(12, $resP1['total']);
        $this->assertCount(10, $resP1['rows']);
        $this->assertSame(2, $resP1['last_page']);

        $lw->call('nextBitacoraPage', 2);
        $this->assertCount(2, $lw->instance()->getBitacoraResumen()['rows']);

        // Filtrar por fecha + modelo + usuario + acción + texto -> resetea a página 1 y deja exactamente 1 fila
        $lw->set('bitacoraFechaDesde', '2026-08-01')
            ->set('bitacoraFechaHasta', '2026-08-31')
            ->set('bitacoraModelo', Material::class)
            ->set('bitacoraUsuario', (string) $this->ss->id)
            ->set('bitacoraAccion', 'updated')
            ->set('bitacoraSearch', 'especial');

        $resFilt = $lw->instance()->getBitacoraResumen();
        $this->assertSame(1, $resFilt['total']);
        $this->assertSame(12, $resFilt['total_base']);
        $this->assertSame(1, $resFilt['page']);
        $lw->assertSee('Mostrando 1 de 12 resultados')
            ->assertSee('Quitar filtros')
            ->assertSee('sigem-col-filter', false);

        // Limpiar restaura todos los eventos
        $lw->call('limpiarFiltrosBitacora');
        $this->assertSame(12, $lw->instance()->getBitacoraResumen()['total']);
        $this->assertFalse($lw->instance()->tieneFiltrosBitacoraActivos());
    }

    public function test_configuracion_catalogos_filtra_por_stock_estado_familia_y_pagina(): void
    {
        // Dar stock disponible suficiente solo a matDellPc (3 >= stock_minimo 2); matHpImp queda en stock bajo (0 < 5)
        for ($i = 1; $i <= 3; $i++) {
            $this->crearEquipo(['id_producto' => $this->matDellPc->id_producto]);
        }

        Proveedor::create(['nombre_empresa' => 'Proveedor Activo SA', 'activo' => true]);
        Proveedor::create(['nombre_empresa' => 'Proveedor Inactivo SA', 'activo' => false]);

        SigemReportExporter::clearCache();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // 1. Materiales: filtro Stock bajo -> solo matHpImp (con selects en encabezados)
        $lw = Livewire::test(ConfiguracionPage::class)
            ->call('setCatalogo', 'materiales')
            ->assertSee('sigem-col-filter', false)
            ->set('filtroStockMaterial', 'bajo')
            ->assertSee('LaserJet Filtro 400')
            ->assertDontSee('OptiPlex Filtro 7090')
            ->assertSee('Quitar filtros');

        // Con stock -> solo matDellPc
        $lw->set('filtroStockMaterial', 'con_stock')
            ->assertSee('OptiPlex Filtro 7090')
            ->assertDontSee('LaserJet Filtro 400');

        // Limpiar filtros restaura ambos
        $lw->call('limpiarFiltrosCatalogo')
            ->assertSee('OptiPlex Filtro 7090')
            ->assertSee('LaserJet Filtro 400');

        // 2. Proveedores: filtro estado Activo / Inactivo en encabezado Estado
        $lw->call('setCatalogo', 'proveedores')
            ->assertSee('sigem-col-filter', false)
            ->set('filtroEstadoProveedor', '0')
            ->assertSee('Proveedor Inactivo SA')
            ->assertDontSee('Proveedor Activo SA');

        // 3. Tipos: filtro por familia en encabezado
        $lw->call('setCatalogo', 'tipos')
            ->assertSee('sigem-col-filter', false)
            ->set('filtroFamiliaTipo', 'Periféricos')
            ->assertSee('Impresora Filtro')
            ->assertDontSee('Computadora Filtro');

        // 4. Receptores: filtro por tipo de receptor en encabezado
        $lw->call('setCatalogo', 'receptores')
            ->assertSee('sigem-col-filter', false)
            ->set('filtroTipoReceptor', 'Administrativo')
            ->assertSee('Laura Salinas')
            ->assertDontSee('Carlos Mendoza');

        // 5. Tablas simples (Departamentos, Marcas, Unidades) NO deben tener filtros por columna
        foreach (['departamentos', 'marcas', 'unidades'] as $catSimple) {
            $lw->call('setCatalogo', $catSimple)
                ->assertDontSee('sigem-col-filter', false);
        }
    }

    public function test_catalogos_ss_filtra_y_busca_en_modo_solo_lectura_sin_acciones_escritura(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $this->crearEquipo(['id_producto' => $this->matDellPc->id_producto]);
        }

        SigemReportExporter::clearCache();
        $this->actingAs($this->ss);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));

        $lw = Livewire::test(SSCatalogosPage::class)
            ->assertSee('Solo lectura')
            ->assertDontSee('＋ Nuevo')
            ->assertDontSee('editarDepartamento')
            ->assertDontSee('eliminarDepartamento');

        // Tablas simples en SS (departamentos, marcas, unidades) SIN filtros por columna
        foreach (['departamentos', 'marcas', 'unidades'] as $catSimpleSS) {
            $lw->call('setCatalogo', $catSimpleSS)
                ->assertDontSee('sigem-col-filter', false);
        }

        // Filtrar áreas por departamento (con select en encabezado)
        $lw->call('setCatalogo', 'areas')
            ->assertSee('sigem-col-filter', false)
            ->set('filtroDepartamento', (string) $this->deptoIndustrial->id_departamento)
            ->assertSee('Área Lab Industrial')
            ->assertDontSee('Área Redes Filtros')
            ->assertSee('Quitar filtros');

        // Limpiar filtros restaura todas las áreas
        $lw->call('limpiarFiltros')
            ->assertSee('Área Redes Filtros')
            ->assertSee('Área Lab Industrial');

        // Filtrar materiales por tipo, marca y stock bajo (sin botones de editar/eliminar)
        $lw->call('setCatalogo', 'materiales')
            ->set('filtroStockMaterial', 'bajo')
            ->assertSee('LaserJet Filtro 400')
            ->assertDontSee('OptiPlex Filtro 7090')
            ->assertDontSee('editarMaterial')
            ->assertDontSee('eliminarMaterial');

        // Búsqueda por texto en receptores + filtro por tipo
        $lw->call('setCatalogo', 'receptores')
            ->set('filtroTipoReceptor', 'Docente')
            ->set('search', 'Carlos')
            ->assertSee('Carlos Mendoza')
            ->assertDontSee('Laura Salinas');

        // SS NO puede acceder a proveedores (403)
        $lw->call('setCatalogo', 'proveedores')
            ->assertForbidden();
    }

    public function test_filtros_dinamicos_rol_accion_modulo_enums_y_cache_restored(): void
    {
        Activity::query()->delete();

        // 1. Crear rol nuevo en Spatie -> aparece inmediatamente en Bitácora -> Rol + opción Sistema
        \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Auditor Dinamico', 'guard_name' => 'web']);

        // 2. Crear evento restored + evento de un modelo real (Inventario) y un evento de Sistema (causer_id = null)
        Activity::create([
            'log_name' => 'default',
            'description' => 'Equipo restaurado de papelera',
            'subject_type' => Inventario::class,
            'subject_id' => 999,
            'causer_type' => User::class,
            'causer_id' => $this->admin->id,
            'event' => 'restored',
            'properties' => [],
        ]);
        Activity::create([
            'log_name' => 'default',
            'description' => 'Tarea automatica del sistema',
            'subject_type' => MarcaMaterial::class,
            'subject_id' => $this->marcaDell->id_marca,
            'causer_type' => null,
            'causer_id' => null,
            'event' => 'sync_auto',
            'properties' => [],
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $cfg = Livewire::test(ConfiguracionPage::class)
            ->call('setTab', 'bitacora')
            ->assertSee('Auditor Dinamico')
            ->assertSee('Sistema')
            ->assertSee('Restaurado')
            ->assertSee('Sync auto');

        // Módulos dinámicos: solo muestra modelos con eventos (Inventario y MarcaMaterial), NO Proveedor sin eventos
        $modelos = $cfg->instance()->getBitacoraModelos();
        $this->assertArrayHasKey(Inventario::class, $modelos);
        $this->assertArrayHasKey(MarcaMaterial::class, $modelos);
        $this->assertArrayNotHasKey(Proveedor::class, $modelos);

        // Filtrar por rol '__sistema__' devuelve solo el evento sin causer
        $cfg->set('bitacoraRol', '__sistema__')
            ->assertSee('Tarea automatica del sistema')
            ->assertDontSee('Equipo restaurado de papelera');

        // Filtrar por acción 'restored' devuelve solo el evento restaurado
        $cfg->call('limpiarFiltrosBitacora')
            ->set('bitacoraAccion', 'restored')
            ->assertSee('Equipo restaurado de papelera')
            ->assertDontSee('Tarea automatica del sistema');

        // 3. Invalidación de caché de Reportes en soft-delete y restore (sin esperar TTL de 5 min)
        $marcaTemp = MarcaMaterial::create(['nombre' => 'MarcaRestaurableTest']);
        $rep = Livewire::test(ReportesPage::class);
        $this->assertArrayHasKey($marcaTemp->id_marca, $rep->instance()->marcasParaFiltros);

        $marcaTemp->delete();
        $repAfterDelete = Livewire::test(ReportesPage::class);
        $this->assertArrayNotHasKey($marcaTemp->id_marca, $repAfterDelete->instance()->marcasParaFiltros);

        $marcaTemp->restore();
        $repAfterRestore = Livewire::test(ReportesPage::class);
        $this->assertArrayHasKey($marcaTemp->id_marca, $repAfterRestore->instance()->marcasParaFiltros);

        // 4. Enums PHP canónicos para TipoMantenimiento y TipoMovimientoSolicitud
        $this->assertSame(['Preventivo', 'Correctivo', 'Mejora'], TipoMantenimiento::values());
        $this->assertSame(['Asignacion Permanente', 'Asignacion Temporal', 'Renta Externa'], TipoMovimientoSolicitud::values());
    }

    public function test_filtros_faltantes_usuario_en_tres_tablas_y_area_cascada_en_receptores(): void
    {
        Activity::query()->delete();

        // 1. Movimientos SS: 1 evento de Admin y 1 evento de SS -> filtrar por Usuario
        Activity::create([
            'log_name' => 'default',
            'description' => 'Movimiento del admin',
            'subject_type' => Inventario::class,
            'subject_id' => 1,
            'causer_type' => User::class,
            'causer_id' => $this->admin->id,
            'event' => 'created',
            'properties' => [],
        ]);
        Activity::create([
            'log_name' => 'default',
            'description' => 'Movimiento del servicio social',
            'subject_type' => Inventario::class,
            'subject_id' => 2,
            'causer_type' => User::class,
            'causer_id' => $this->ss->id,
            'event' => 'restored',
            'properties' => [],
        ]);

        // 2. Histórico Bajas + Historial General: 1 baja por Admin y 1 baja por SS
        $bajaAdmin = $this->crearEquipo([
            'codigo' => 'BAJA-USR-ADM',
            'id_usuario' => $this->admin->id,
            'estado' => EstadoInventario::DadoDeBaja->value,
            'motivo_baja' => 'Baja admin',
            'fecha_baja' => '2026-06-15',
        ]);
        $bajaSs = $this->crearEquipo([
            'codigo' => 'BAJA-USR-SS',
            'id_usuario' => $this->ss->id,
            'estado' => EstadoInventario::DadoDeBaja->value,
            'motivo_baja' => 'Baja servicio social',
            'fecha_baja' => '2026-06-16',
        ]);

        HistorialEstado::create([
            'id_inventario' => $bajaAdmin->id_inventario,
            'id_usuario' => $this->admin->id,
            'estado_anterior' => EstadoInventario::Disponible->value,
            'estado_nuevo' => EstadoInventario::DadoDeBaja->value,
            'motivo_cambio' => 'Hist por admin',
            'fecha_cambio' => '2026-06-15 10:00:00',
        ]);
        HistorialEstado::create([
            'id_inventario' => $bajaSs->id_inventario,
            'id_usuario' => $this->ss->id,
            'estado_anterior' => EstadoInventario::Disponible->value,
            'estado_nuevo' => EstadoInventario::DadoDeBaja->value,
            'motivo_cambio' => 'Hist por servicio',
            'fecha_cambio' => '2026-06-16 10:00:00',
        ]);

        SigemReportExporter::clearCache();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Tabla 1: Reportes -> Principales -> Movimientos SS (filtra por Usuario y por acción restored)
        $rep = Livewire::test(ReportesPage::class)
            ->call('cambiarReportePrincipal', 'movimientos_recientes')
            ->assertSee('wire:model.live="filtroUsuarioId"', false)
            ->set('filtroUsuarioId', (string) $this->ss->id)
            ->assertSee('Movimiento del servicio social')
            ->assertDontSee('Movimiento del admin')
            ->set('filtroEstado', 'restored')
            ->assertSee('Movimiento del servicio social');

        // Tabla 2: Reportes -> Histórico -> Bajas (filtra por Usuario)
        $rep->call('limpiarFiltrosNuevosReportes')
            ->call('cambiarPestanaPrincipal', 'historico')
            ->call('cambiarReporteActivo', 'historico_bajas')
            ->assertSee('wire:model.live="filtroUsuarioId"', false)
            ->set('filtroUsuarioId', (string) $this->ss->id)
            ->assertSee('BAJA-USR-SS')
            ->assertDontSee('BAJA-USR-ADM');

        // Tabla 3: Reportes -> Histórico -> Historial general (filtra por Usuario)
        $rep->call('cambiarReporteActivo', 'historico_general')
            ->assertSee('wire:model.live="filtroUsuarioId"', false)
            ->set('filtroUsuarioId', (string) $this->admin->id)
            ->assertSee('Hist por admin')
            ->assertDontSee('Hist por servicio');

        // 3. Receptores -> Área en cascada con Departamento (Admin + SS)
        $areaRedes2 = Area::create(['nombre' => 'Área Servidores Cascada', 'id_departamento' => $this->deptoSistemas->id_departamento]);
        Receptor::create([
            'nombre' => 'Pedro',
            'apellido_paterno' => 'Servidores',
            'tipo' => 'Docente',
            'id_area' => $areaRedes2->id_area,
        ]);

        $cfg = Livewire::test(ConfiguracionPage::class)
            ->call('setCatalogo', 'receptores')
            ->assertSee('wire:model.live="filtroArea"', false)
            ->set('filtroDepartamento', (string) $this->deptoSistemas->id_departamento);

        // Opciones de área en cascada solo incluyen áreas de Sistemas (NO Área Lab Industrial)
        $opcionesCascada = $cfg->instance()->getOpcionesFiltrosCatalogoActivo();
        $this->assertArrayHasKey($this->areaRedes->id_area, $opcionesCascada['areas']);
        $this->assertArrayHasKey($areaRedes2->id_area, $opcionesCascada['areas']);
        $this->assertArrayNotHasKey($this->areaLab->id_area, $opcionesCascada['areas']);

        // Seleccionar área específica filtra solo ese receptor, y cambiar depto resetea filtroArea
        $cfg->set('filtroArea', (string) $areaRedes2->id_area)
            ->assertSee('Pedro Servidores')
            ->assertDontSee('Carlos Mendoza')
            ->set('filtroDepartamento', (string) $this->deptoIndustrial->id_departamento)
            ->assertSet('filtroArea', '')
            ->assertSee('Laura Salinas');

        // Misma cascada en Catálogos SS (solo lectura)
        $this->actingAs($this->ss);
        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));
        Livewire::test(SSCatalogosPage::class)
            ->call('setCatalogo', 'receptores')
            ->assertSee('wire:model.live="filtroArea"', false)
            ->set('filtroDepartamento', (string) $this->deptoSistemas->id_departamento)
            ->set('filtroArea', (string) $areaRedes2->id_area)
            ->assertSee('Pedro Servidores')
            ->assertDontSee('Carlos Mendoza');
    }

    public function test_diseno_headers_opcion_a_centra_columnas_sin_filtro_sin_huecos(): void
    {
        $themeCss = file_get_contents(public_path('css/sigem-theme.css'));
        $reportesCss = file_get_contents(public_path('css/sigem-reportes.css'));

        $this->assertNotFalse($themeCss);
        $this->assertNotFalse($reportesCss);

        // Opción A en sigem-theme.css: columnas sin filtro centradas, con filtro alineadas arriba
        $this->assertStringContainsString('.sigem-table thead th:has(.sigem-col-filter){vertical-align:top', $themeCss);
        $this->assertStringContainsString('.sigem-table thead th:not(:has(.sigem-col-filter)) .sigem-th-label{margin-bottom:0}', $themeCss);
        $this->assertStringContainsString('vertical-align:middle !important', $themeCss);

        // Misma alineación en sigem-reportes.css para tablas principales/nuevas
        $this->assertStringContainsString('.sigem-rep-principal-table thead th:has(.sigem-col-filter)', $reportesCss);
        $this->assertStringContainsString('.sigem-rep-principal-table thead th:not(:has(.sigem-col-filter)) .sigem-th-label', $reportesCss);
    }
}
