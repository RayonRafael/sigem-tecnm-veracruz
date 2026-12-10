<?php

namespace Tests\Feature;

use App\Filament\Pages\ConfiguracionPage;
use App\Filament\Pages\Dashboard as AdminDashboard;
use App\Filament\Pages\ReportesPage;
use App\Models\Area;
use App\Models\Departamento;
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
use App\Support\SigemLegacyReportBuilder;
use App\Support\SigemReportExporter;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ContadoresDelSistemaTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Departamento $depto;
    protected Area $area;
    protected Material $material;
    protected Receptor $receptor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AdminUserSeeder::class);

        $this->admin = User::where('email', 'admin@tecnm.edu.mx')->firstOrFail();
        $this->depto = Departamento::create(['nombre' => 'Depto Auditoría']);
        $this->area = Area::create(['nombre' => 'Lab Auditoría', 'id_departamento' => $this->depto->id_departamento]);
        $unidad = UnidadMedida::create(['nombre' => 'Pieza', 'abreviatura' => 'pza']);
        $tipo = TipoMaterial::create(['nombre' => 'Computadora']);
        $marca = MarcaMaterial::create(['nombre' => 'HP']);
        $this->material = Material::create([
            'nombre' => 'ProDesk 600',
            'id_tipodematerial' => $tipo->id_tipodematerial,
            'id_marca' => $marca->id_marca,
            'id_unidad' => $unidad->id_unidad,
            'stock_minimo' => 5,
        ]);
        $this->receptor = Receptor::create([
            'nombre' => 'Sofía',
            'apellido_paterno' => 'Ramírez',
            'apellido_materno' => 'Cruz',
            'id_area' => $this->area->id_area,
        ]);
    }

    protected function crearEquipo(array $overrides = []): Inventario
    {
        static $seq = 1;
        $num = $seq++;

        return Inventario::create(array_merge([
            'id_producto' => $this->material->id_producto,
            'id_usuario' => $this->admin->id,
            'departamento_id' => $this->depto->id_departamento,
            'area_id' => $this->area->id_area,
            'codigo' => sprintf('AUD-%04d', $num),
            'estado' => 'Disponible',
            'tipo_propiedad' => 'Propio',
            'aprobado' => true,
            'estado_registro' => 'Aprobado',
            'fecha_registro' => now(),
        ], $overrides));
    }

    protected function extraerValorKpi(string $html, string $etiqueta): int
    {
        $pattern = '/<div class="sigem-stat-val">\s*(\d+)(?:\s*<span[^>]*>[^<]*<\/span>)?\s*<\/div>\s*<div class="sigem-stat-label">\s*' . preg_quote($etiqueta, '/') . '\s*<\/div>/s';
        $this->assertMatchesRegularExpression($pattern, $html, "No se encontró el KPI '{$etiqueta}'");
        preg_match($pattern, $html, $m);

        return (int) $m[1];
    }

    public function test_kpi_equipos_registrados_coincide_con_total_bd(): void
    {
        $this->crearEquipo(['estado' => 'Disponible']);
        $this->crearEquipo(['estado' => 'Asignado']);
        $borrado = $this->crearEquipo(['estado' => 'Disponible', 'area_id' => null]);
        $borrado->delete(); // Soft-deleted no debe contarse

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $html = Livewire::test(AdminDashboard::class)->html();

        $contadorUi = $this->extraerValorKpi($html, 'Equipos registrados');
        $totalReal = Inventario::count();
        $this->assertSame($totalReal, $contadorUi);

        preg_match('/↗\s*(\d+)\s+nuevos este mes/', $html, $mMes);
        $this->assertNotEmpty($mMes);
        $nuevosMesReal = Inventario::whereBetween('created_at', [Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()])->count();
        $this->assertSame($nuevosMesReal, (int) $mMes[1]);
    }

    public function test_kpi_disponibles_coincide_con_estado_disponible(): void
    {
        $this->crearEquipo(['estado' => 'Disponible']);
        $this->crearEquipo(['estado' => 'Disponible']);
        $this->crearEquipo(['estado' => 'Asignado']);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $html = Livewire::test(AdminDashboard::class)->html();

        $contadorUi = $this->extraerValorKpi($html, 'Disponibles');
        $disponiblesReal = Inventario::where('estado', 'Disponible')->count();
        $this->assertSame($disponiblesReal, $contadorUi);

        $totalReal = Inventario::count();
        $pctEsperado = $totalReal > 0 ? (int) round(($disponiblesReal / $totalReal) * 100) : 0;
        preg_match('/(\d+)%\s+del parque/', $html, $mPct);
        $this->assertNotEmpty($mPct);
        $this->assertSame($pctEsperado, (int) $mPct[1]);
    }

    public function test_kpi_mantenimiento_coincide_con_estado(): void
    {
        $eqMant = $this->crearEquipo(['estado' => 'En Mantenimiento']);
        $this->crearEquipo(['estado' => 'Disponible']);

        Mantenimiento::create([
            'id_inventario' => $eqMant->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Personal Técnico',
            'nombre_tecnico' => 'Ing. Prueba',
            'descripcion_falla' => 'Falla en fuente',
            'fecha_solicitud' => now(),
            'estado' => 'Pendiente Revision Admin',
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $html = Livewire::test(AdminDashboard::class)->html();

        $contadorUi = $this->extraerValorKpi($html, 'En mantenimiento');
        $mantReal = Inventario::where('estado', 'En Mantenimiento')->count();
        $this->assertSame($mantReal, $contadorUi);

        preg_match('/<div class="sigem-stat-label">En mantenimiento<\/div>\s*<div class="sigem-stat-hint sigem-h-warn">(\d+)\s+pendientes<\/div>/s', $html, $mPend);
        $this->assertNotEmpty($mPend);
        $pendReal = Mantenimiento::where('estado', \App\Enums\EstadoMantenimiento::PendienteRevisionAdmin->value)->count();
        $this->assertSame($pendReal, (int) $mPend[1]);
    }

    public function test_kpi_requieren_atencion_coincide_con_filtro_directo(): void
    {
        // Crear materiales con stock_minimo alto (stock bajo) para confirmar que NO inflan el KPI
        Material::create([
            'nombre' => 'Cable HDMI Stock Bajo',
            'id_tipodematerial' => $this->material->id_tipodematerial,
            'id_marca' => $this->material->id_marca,
            'id_unidad' => $this->material->id_unidad,
            'stock_minimo' => 10,
        ]);

        $this->crearEquipo(['estado' => 'Cambio de área']);
        $this->crearEquipo(['estado' => 'Solicitud de baja']);
        $this->crearEquipo(['estado' => 'Dañado']);
        $this->crearEquipo(['estado' => 'Disponible']);
        $borrado = $this->crearEquipo(['estado' => 'Solicitud de baja']);
        \Illuminate\Support\Facades\DB::table('inventario')->where('id_inventario', $borrado->id_inventario)->update(['deleted_at' => now()]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $component = Livewire::test(AdminDashboard::class);
        $html = $component->html();

        $contadorKpi = $this->extraerValorKpi($html, 'Requieren atención');
        $realBd = Inventario::whereIn('estado', ['Cambio de área', 'Solicitud de baja', 'Dañado'])->count();

        $component->call('filtrarRequierenAtencionDirecto');
        $totalFiltrado = $component->instance()->getFilteredTableQuery()->count();

        // Coincidencia exacta: KPI === BD === filas filtradas en la tabla al hacer clic
        $this->assertSame($realBd, $contadorKpi);
        $this->assertSame($realBd, $totalFiltrado);
    }

    public function test_quick_card_mantenimiento_coincide_con_bd(): void
    {
        $eq = $this->crearEquipo(['estado' => 'En Mantenimiento']);
        Mantenimiento::create([
            'id_inventario' => $eq->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Personal Técnico',
            'nombre_tecnico' => 'Técnico A',
            'descripcion_falla' => 'Falla A',
            'fecha_solicitud' => now(),
            'estado' => 'Pendiente Revision Admin',
        ]);
        Mantenimiento::create([
            'id_inventario' => $eq->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_mantenimiento' => 'Preventivo',
            'tipo_servicio' => 'Personal Técnico',
            'nombre_tecnico' => 'Técnico B',
            'descripcion_falla' => 'Falla B',
            'fecha_solicitud' => now(),
            'estado' => 'En proceso',
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $html = Livewire::test(AdminDashboard::class)->html();

        preg_match('/(\d+)\s+pendientes?\s+de autorizar/', $html, $mPend);
        preg_match('/(\d+)\s+en proceso/', $html, $mProc);
        $this->assertNotEmpty($mPend);
        $this->assertNotEmpty($mProc);

        $realPend = Mantenimiento::where('estado', \App\Enums\EstadoMantenimiento::PendienteRevisionAdmin->value)->count();
        $realProc = Mantenimiento::where('estado', \App\Enums\EstadoMantenimiento::EnProceso->value)->count();

        $this->assertSame($realPend, (int) $mPend[1]);
        $this->assertSame($realProc, (int) $mProc[1]);
    }

    public function test_quick_card_solicitudes_coincide_con_bd(): void
    {
        Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Temporal',
            'estado' => 'Pendiente',
            'fecha_solicitud' => now(),
        ]);
        Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Permanente',
            'estado' => 'Autorizado',
            'fecha_solicitud' => now(),
            'fecha_autorizacion' => now(),
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $html = Livewire::test(AdminDashboard::class)->html();

        preg_match('/Revisar solicitudes<\/div>.*?<span>(\d+)\s+pendientes?<\/span>.*?<span>(\d+)\s+autorizadas?\s+hoy<\/span>/s', $html, $mSol);
        $this->assertNotEmpty($mSol);

        $realPend = Solicitud::where('estado', 'Pendiente')->count();
        $realAutHoy = Solicitud::where('estado', 'Autorizado')
            ->where(function ($q) {
                $q->whereBetween('fecha_autorizacion', [Carbon::now()->startOfDay(), Carbon::now()->endOfDay()])
                    ->orWhere(fn ($s) => $s->whereNull('fecha_autorizacion')->whereBetween('updated_at', [Carbon::now()->startOfDay(), Carbon::now()->endOfDay()]));
            })->count();

        $this->assertSame($realPend, (int) $mSol[1]);
        $this->assertSame($realAutHoy, (int) $mSol[2]);
    }

    public function test_quick_card_rentas_coincide_con_bd(): void
    {
        $this->crearEquipo([
            'tipo_propiedad' => 'Rentado',
            'estado' => 'Asignado',
            'fecha_fin_renta' => Carbon::now()->addYear(),
        ]);
        $this->crearEquipo([
            'tipo_propiedad' => 'Rentado',
            'estado' => 'Asignado',
            'fecha_fin_renta' => Carbon::now()->addMonths(2),
        ]);
        $this->crearEquipo([
            'tipo_propiedad' => 'Rentado',
            'estado' => 'Asignado',
            'fecha_fin_renta' => Carbon::now()->subDays(10),
        ]);
        // Dado de baja no debe contarse en rentas activas
        $this->crearEquipo([
            'tipo_propiedad' => 'Rentado',
            'estado' => 'Dado de baja',
            'fecha_fin_renta' => Carbon::now()->subDays(10),
        ]);

        SigemReportExporter::clearCache();

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $html = Livewire::test(AdminDashboard::class)->html();

        preg_match('/🟢\s*(\d+)\s+vigentes?.*?🟡\s*(\d+)\s+por vencer.*?🔴\s*(\d+)\s+vencidas?/s', $html, $mRent);
        $this->assertNotEmpty($mRent);

        $activas = Inventario::where('tipo_propiedad', 'Rentado')
            ->whereNotIn('estado', [
                \App\Enums\EstadoInventario::DadoDeBaja->value,
                \App\Enums\EstadoInventario::DevueltoAProveedor->value,
            ])
            ->get();

        $realVig = $activas->filter(fn ($i) => $i->renta_estado === 'Vigente')->count();
        $realProx = $activas->filter(fn ($i) => $i->renta_estado === 'Por vencer')->count();
        $realVenc = $activas->filter(fn ($i) => $i->renta_estado === 'Vencida')->count();

        $this->assertSame($realVig, (int) $mRent[1]);
        $this->assertSame($realProx, (int) $mRent[2]);
        $this->assertSame($realVenc, (int) $mRent[3]);
    }

    public function test_quick_card_bitacora_coincide_con_bd(): void
    {
        for ($i = 1; $i <= 65; $i++) {
            activity()->causedBy($this->admin)->event('created')->log("Evento auditoria {$i}");
        }

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // Quick card del Dashboard: eventos del mes actual
        $htmlDash = Livewire::test(AdminDashboard::class)->html();
        preg_match('/Ver bitácora<\/div>.*?(\d+)\s+eventos?\s+este mes/s', $htmlDash, $mMes);
        $this->assertNotEmpty($mMes);
        $realMes = Activity::whereBetween('created_at', [Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()])->count();
        $this->assertSame($realMes, (int) $mMes[1]);

        // Pestaña Bitácora en Configuración: pill muestra el total real (no truncado a 60)
        $htmlBit = Livewire::test(ConfiguracionPage::class)
            ->call('setTab', 'bitacora')
            ->html();
        preg_match('/<span class="sigem-mod-pill">(\d+)\s+eventos registrados<\/span>/', $htmlBit, $mTotal);
        $this->assertNotEmpty($mTotal);
        $this->assertSame(Activity::count(), (int) $mTotal[1]);
    }

    public function test_contadores_reportes_coinciden_con_filas(): void
    {
        $eqBaja = $this->crearEquipo(['estado' => 'Solicitud de baja']);
        $eqMant = $this->crearEquipo(['estado' => 'En Mantenimiento']);
        Mantenimiento::create([
            'id_inventario' => $eqMant->id_inventario,
            'id_usuario_solicita' => $this->admin->id,
            'tipo_mantenimiento' => 'Correctivo',
            'tipo_servicio' => 'Personal Técnico',
            'nombre_tecnico' => 'Técnico Rep',
            'descripcion_falla' => 'Falla en disco',
            'fecha_solicitud' => now(),
            'estado' => 'Pendiente Revision Admin',
        ]);
        Solicitud::create([
            'id_usuario' => $this->admin->id,
            'id_receptor' => $this->receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Permanente',
            'estado' => 'Pendiente',
            'fecha_solicitud' => now(),
        ]);

        SigemReportExporter::clearCache();

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // 1. Reportes Principales: cada pestaña Nivel 2 coincide con count($rows) real
        $htmlPrinc = Livewire::test(ReportesPage::class)->html();
        $idsPrincipales = [
            'inventario_categoria',
            'equipos_area',
            'equipos_mantenimiento',
            'equipos_baja_danados',
            'solicitudes_tipo_estado',
            'movimientos_recientes',
        ];
        foreach ($idsPrincipales as $repId) {
            $datosReales = SigemLegacyReportBuilder::generar($repId);
            $conteoReal = count($datosReales['rows']);
            $pattern = '/wire:key="sigem-principal-tab-' . preg_quote($repId, '/') . '".*?<span class="sigem-subtab-count">\((\d+)\)<\/span>/s';
            $this->assertMatchesRegularExpression($pattern, $htmlPrinc);
            preg_match($pattern, $htmlPrinc, $mTab);
            $this->assertSame($conteoReal, (int) $mTab[1], "Desajuste en pestaña principal {$repId}");
        }

        // Verificar que equipos_baja_danados incluye 'Solicitud de baja'
        $bajasReal = Inventario::where(fn ($q) => $q->whereIn('estado', [
            \App\Enums\EstadoInventario::SolicitudDeBaja->value,
            \App\Enums\EstadoInventario::Danado->value,
            \App\Enums\EstadoInventario::DadoDeBaja->value,
        ])->orWhere('estado_registro', 'Rechazado'))->count();
        $this->assertSame($bajasReal, count(SigemLegacyReportBuilder::generar('equipos_baja_danados')['rows']));
        $this->assertNotNull($eqBaja);

        // 2. Sección Mantenimiento (Nuevos Reportes): mantenimiento_en_curso incluye Pendiente Revision Admin
        $htmlMant = Livewire::test(ReportesPage::class)
            ->call('cambiarPestanaPrincipal', 'mantenimiento')
            ->html();
        $mantCursoReal = Mantenimiento::whereIn('estado', \App\Enums\EstadoMantenimiento::activos())->count();
        $datosMantCurso = SigemReportExporter::getReportData('mantenimiento_en_curso');
        $this->assertSame($mantCursoReal, count($datosMantCurso['rows']));
        preg_match('/wire:key="sigem-level2-tab-mantenimiento_en_curso".*?<span class="sigem-subtab-count">\((\d+)\)<\/span>/s', $htmlMant, $mMantTab);
        $this->assertNotEmpty($mMantTab);
        $this->assertSame($mantCursoReal, (int) $mMantTab[1]);
    }

    public function test_contadores_catalogos_coinciden_con_registros(): void
    {
        Proveedor::create(['nombre_empresa' => 'Proveedor Auditoría S.A.', 'activo' => true]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $html = Livewire::test(ConfiguracionPage::class)->html();

        $esperados = [
            'departamentos' => Departamento::count(),
            'areas' => Area::count(),
            'materiales' => Material::count(),
            'marcas' => MarcaMaterial::count(),
            'tipos' => TipoMaterial::count(),
            'unidades' => UnidadMedida::count(),
            'proveedores' => Proveedor::count(),
            'receptores' => Receptor::count(),
            'usuarios' => User::count(),
        ];

        foreach ($esperados as $slug => $realCount) {
            $pattern = '/wire:click="setCatalogo\(\'' . preg_quote($slug, '/') . '\'\)".*?<b>(\d+)<\/b>/s';
            $this->assertMatchesRegularExpression($pattern, $html, "No se encontró contador para catálogo {$slug}");
            preg_match($pattern, $html, $m);
            $this->assertSame($realCount, (int) $m[1], "Contador de catálogo {$slug} no coincide con BD");
        }
    }

    public function test_paginacion_tablas_coincide_con_total(): void
    {
        for ($i = 0; $i < 13; $i++) {
            $this->crearEquipo();
        }
        for ($i = 0; $i < 12; $i++) {
            Departamento::create(['nombre' => sprintf('Depto Pag Audit %02d', $i + 1)]);
        }

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // 1. Paginación Dashboard: total mostrado === Inventario::count()
        $htmlDash = Livewire::test(AdminDashboard::class)->html();
        preg_match('/Mostrando (\d+) a (\d+) de (\d+) registros/', $htmlDash, $mDash);
        $this->assertNotEmpty($mDash);
        $totalInvReal = Inventario::count();
        $this->assertSame($totalInvReal, (int) $mDash[3]);
        $this->assertSame(1, (int) $mDash[1]);
        $this->assertSame(min(10, $totalInvReal), (int) $mDash[2]);

        // 2. Paginación Catálogos: total mostrado === Departamento::count()
        $htmlCat = Livewire::test(ConfiguracionPage::class)
            ->set('tabActiva', 'catalogos')
            ->set('catalogoActivo', 'departamentos')
            ->html();
        preg_match('/Se muestran de (\d+) a (\d+) de (\d+) registros/', $htmlCat, $mCat);
        $this->assertNotEmpty($mCat);
        $totalDeptosReal = Departamento::count();
        $this->assertSame($totalDeptosReal, (int) $mCat[3]);
        $this->assertSame(1, (int) $mCat[1]);
        $this->assertSame(min(10, $totalDeptosReal), (int) $mCat[2]);
    }
}
