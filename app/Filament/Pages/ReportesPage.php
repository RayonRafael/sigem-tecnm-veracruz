<?php

namespace App\Filament\Pages;

use App\Enums\RoleEnum;
use App\Filament\Concerns\ConReportesFiltros;
use App\Filament\Concerns\ConReportesFormatos;
use App\Support\SigemExcelExporter;
use App\Support\SigemLegacyReportBuilder;
use App\Support\SigemReportExporter;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportesPage extends Page
{
    use ConReportesFiltros;
    use ConReportesFormatos;

    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $navigationGroup = 'Gestión de inventario';

    protected static ?string $navigationLabel = 'Reportes';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'reportes';

    protected static ?string $title = '📊 Reportes';

    protected static string $view = 'filament.pages.reportes';

    public const REPORTES_PRINCIPALES_POR_PAGINA = 10;

    public const NUEVOS_REPORTES_POR_PAGINA = 10;

    public const SECCIONES_REPORTES = ['inventario', 'estadisticas', 'mantenimiento', 'rentas', 'historico', 'graficas'];

    public const PESTANAS_PRINCIPALES = ['principales', 'formatos', 'inventario', 'estadisticas', 'mantenimiento', 'rentas', 'historico', 'graficas'];

    public string $pestanaPrincipal = 'principales';

    public string $reportePrincipalActivo = 'inventario_categoria';

    public string $subpestanaReportes = 'inventario';

    /** Opcional: reporte inicial a abrir por deep-link (ej. ?reporte=rent_seguimiento). */
    public ?string $nuevoReporteActivo = null;

    public array $visibilidadServicioSocial = [];

    /** @var array<string, int> */
    public array $paginasReportesPrincipales = [];

    /** @var array<string, int> */
    public array $paginasNuevosReportes = [];

    /** Gráficas cargadas bajo demanda (lazy loading, PK-06). @var array<string, array<string, mixed>> */
    public array $graficasCargadas = [];

    public function getTitle(): string
    {
        return '📊 Reportes';
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function mount(): void
    {
        $this->visibilidadServicioSocial = \App\Services\ConfigPreferenciasService::obtenerVisibilidadReportesSS();

        // Deep-link opcional desde Dashboard (compatible con URLs nuevas y legacy ?pestana=nuevos&subpestana=rentas&reporte=rent_seguimiento)
        $pestana = request()->query('pestana');
        $subpestana = request()->query('subpestana');

        if (is_string($pestana)) {
            if (in_array($pestana, ['nuevos', 'nuevos_reportes'], true)) {
                $destino = (is_string($subpestana) && in_array($subpestana, self::SECCIONES_REPORTES, true))
                    ? $subpestana
                    : 'inventario';
                $this->pestanaPrincipal = $destino;
                $this->subpestanaReportes = $destino;
            } elseif ($pestana === 'reportes') {
                $this->pestanaPrincipal = 'principales';
            } elseif (in_array($pestana, self::PESTANAS_PRINCIPALES, true)) {
                $this->pestanaPrincipal = $pestana;
                if (in_array($pestana, self::SECCIONES_REPORTES, true)) {
                    $this->subpestanaReportes = $pestana;
                }
            }
        }

        if (is_string($subpestana) && in_array($subpestana, self::SECCIONES_REPORTES, true)) {
            $this->subpestanaReportes = $subpestana;
            if (! is_string($pestana) || in_array($pestana, ['nuevos', 'nuevos_reportes'], true)) {
                $this->pestanaPrincipal = $subpestana;
            }
        }

        $reporte = request()->query('reporte');
        if (is_string($reporte) && SigemReportExporter::findReporte($reporte) !== null && $this->puedeVerReporte($reporte)) {
            $this->nuevoReporteActivo = $reporte;
        }
    }

    public function esReporteSoloAdmin(string $reportId): bool
    {
        $canonical = SigemReportExporter::$aliasMap[$reportId] ?? $reportId;

        return in_array($canonical, \App\Services\ConfigPreferenciasService::REPORTES_SOLO_ADMIN, true);
    }

    public function toggleVisibilidad(string $reportId): void
    {
        abort_unless($this->esUsuarioAdminReportes(), 403);

        if ($this->esReporteSoloAdmin($reportId)) {
            $this->visibilidadServicioSocial = \App\Services\ConfigPreferenciasService::obtenerVisibilidadReportesSS();
            Notification::make()
                ->title('Reporte exclusivo de Administrador')
                ->body('Este reporte contiene información administrativa restringida y no puede habilitarse para Servicio Social.')
                ->warning()
                ->send();

            return;
        }

        $current = $this->visibilidadServicioSocial[$reportId] ?? false;
        $this->visibilidadServicioSocial[$reportId] = ! $current;

        \App\Services\ConfigPreferenciasService::guardarVisibilidadReportesSS($this->visibilidadServicioSocial);
        $this->visibilidadServicioSocial = \App\Services\ConfigPreferenciasService::obtenerVisibilidadReportesSS();

        $estado = ($this->visibilidadServicioSocial[$reportId] ?? false) ? 'visible' : 'oculto';
        Notification::make()
            ->title("Reporte configurado como {$estado} para Servicio Social")
            ->success()
            ->send();
    }

    public function cambiarReportePrincipal(string $reportId): void
    {
        $validos = array_column($this->getReportes(), 'id');
        if (in_array($reportId, $validos, true)) {
            if ($this->reportePrincipalActivo !== $reportId) {
                $this->filtroEstado = '';
                $this->filtroTipo = '';
            }
            $this->reportePrincipalActivo = $reportId;
        }
    }

    public function cambiarPaginaReportePrincipal(string $reportId, int $pagina): void
    {
        $this->paginasReportesPrincipales[$reportId] = max(1, $pagina);
        $validos = array_column($this->getReportes(), 'id');
        if (in_array($reportId, $validos, true)) {
            $this->reportePrincipalActivo = $reportId;
        }
    }

    public function getPaginaReportePrincipal(string $reportId): int
    {
        return max(1, (int) ($this->paginasReportesPrincipales[$reportId] ?? 1));
    }

    public function exportarExcel(string $reportId): ?BinaryFileResponse
    {
        abort_unless($this->puedeVerReporte($reportId), 403);

        $reporte = $this->getDatosReporte($reportId, 'xlsx');
        if (! $reporte || empty($reporte['rows'])) {
            Notification::make()
                ->title('No hay registros disponibles para exportar')
                ->warning()
                ->send();

            return null;
        }

        $fileName = 'reporte-' . str_replace('_', '-', $reportId) . '-' . now()->format('Y-m-d-His') . '.xlsx';

        return SigemExcelExporter::export(
            $reporte['titulo'],
            $reporte['headers'],
            $reporte['rows'],
            $fileName
        );
    }

    public function exportarReporte(string $reportId, string $formato = 'csv')
    {
        abort_unless($this->puedeVerReporte($reportId), 403);

        if ($formato === 'xlsx') {
            return $this->exportarExcel($reportId);
        }

        $reporte = $this->getDatosReporte($reportId, 'csv');
        if (! $reporte || empty($reporte['rows'])) {
            Notification::make()
                ->title('No hay registros disponibles para exportar')
                ->warning()
                ->send();

            return null;
        }

        $fileName = 'reporte-' . str_replace('_', '-', $reportId) . '-' . now()->format('Y-m-d-His') . '.csv';

        return response()->streamDownload(function () use ($reporte) {
            $output = fopen('php://output', 'w');
            fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($output, array_map(fn ($h) => SigemReportExporter::sanitizeCsvCell((string) $h), (array) $reporte['headers']));
            foreach ($reporte['rows'] as $row) {
                $cleanRow = array_map(fn ($val) => SigemReportExporter::sanitizeCsvCell(trim(strip_tags((string) $val))), $row);
                fputcsv($output, $cleanRow);
            }
            fclose($output);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
        ]);
    }

    public function getReportes(): array
    {
        $meta = SigemLegacyReportBuilder::getMetadataPrincipales();

        return [
            [
                'id' => 'inventario_categoria',
                'emoji' => '📦',
                'titulo' => 'Inventario por categoría',
                'titulo_ui' => $meta['inventario_categoria']['titulo_ui'],
                'descripcion_corta' => $meta['inventario_categoria']['descripcion_corta'],
                'descripcion' => 'Distribución y conteo de equipos y materiales agrupados por tipo y su estado de disponibilidad.',
            ],
            [
                'id' => 'equipos_area',
                'emoji' => '🏢',
                'titulo' => 'Equipos por área',
                'titulo_ui' => $meta['equipos_area']['titulo_ui'],
                'descripcion_corta' => $meta['equipos_area']['descripcion_corta'],
                'descripcion' => 'Ubicación física y asignación de activos por departamento, área y estatus de operación.',
            ],
            [
                'id' => 'equipos_mantenimiento',
                'emoji' => '🔧',
                'titulo' => 'Equipos en mantenimiento',
                'titulo_ui' => $meta['equipos_mantenimiento']['titulo_ui'],
                'descripcion_corta' => $meta['equipos_mantenimiento']['descripcion_corta'],
                'descripcion' => 'Historial y control de órdenes de servicio técnico, fallas registradas y estado de revisión.',
            ],
            [
                'id' => 'equipos_baja_danados',
                'emoji' => '⚠️',
                'titulo' => 'Equipos con solicitud de baja',
                'titulo_ui' => $meta['equipos_baja_danados']['titulo_ui'],
                'descripcion_corta' => $meta['equipos_baja_danados']['descripcion_corta'],
                'descripcion' => 'Listado de activos con solicitud de baja o dados de baja en el sistema, con daño severo o solicitudes rechazadas.',
            ],
            [
                'id' => 'solicitudes_tipo_estado',
                'emoji' => '📋',
                'titulo' => 'Solicitudes de material',
                'titulo_ui' => $meta['solicitudes_tipo_estado']['titulo_ui'],
                'descripcion_corta' => $meta['solicitudes_tipo_estado']['descripcion_corta'],
                'descripcion' => 'Resumen de asignaciones temporales, permanentes o rentas con solicitante y receptor.',
            ],
            [
                'id' => 'movimientos_recientes',
                'emoji' => $meta['movimientos_recientes']['emoji'],
                'titulo' => 'Movimientos SS',
                'titulo_ui' => $meta['movimientos_recientes']['titulo_ui'],
                'descripcion_corta' => $meta['movimientos_recientes']['descripcion_corta'],
                'descripcion' => 'Registro cronológico de actividades y modificaciones realizadas en el sistema.',
            ],
        ];
    }

    public function cambiarPestanaPrincipal(string $pestana): void
    {
        if (in_array($pestana, ['nuevos', 'nuevos_reportes'], true)) {
            $pestana = in_array($this->subpestanaReportes, self::SECCIONES_REPORTES, true)
                ? $this->subpestanaReportes
                : 'inventario';
        } elseif ($pestana === 'reportes') {
            $pestana = 'principales';
        }

        if (in_array($pestana, self::PESTANAS_PRINCIPALES, true)) {
            if ($this->pestanaPrincipal !== $pestana) {
                $this->filtroEstado = '';
                $this->filtroTipo = '';
            }
            $this->pestanaPrincipal = $pestana;
            if (in_array($pestana, self::SECCIONES_REPORTES, true)) {
                $this->subpestanaReportes = $pestana;
                $this->nuevoReporteActivo = null;
                $this->graficasCargadas = [];
                $this->reiniciarPaginacionNuevosReportes();
            }
        }
    }

    public function cambiarSubpestanaReportes(string $subpestana): void
    {
        if (in_array($subpestana, self::SECCIONES_REPORTES, true)) {
            if ($this->subpestanaReportes !== $subpestana) {
                $this->filtroEstado = '';
                $this->filtroTipo = '';
            }
            $this->pestanaPrincipal = $subpestana;
            $this->subpestanaReportes = $subpestana;
            $this->nuevoReporteActivo = null;
            $this->graficasCargadas = [];
            $this->reiniciarPaginacionNuevosReportes();
        }
    }

    public function cambiarReporteActivo(string $reportId): void
    {
        if (SigemReportExporter::findReporte($reportId) !== null) {
            $this->nuevoReporteActivo = $reportId;
            if ($this->pestanaPrincipal === 'graficas' && $this->puedeVerReporte($reportId)) {
                $this->cargarGrafica($reportId);
            }
        }
    }

    /**
     * PK-06: Carga los datos de una gráfica individual bajo demanda.
     */
    public function cargarGrafica(string $reportId): void
    {
        if (! $this->puedeVerReporte($reportId)) {
            return;
        }

        $data = SigemReportExporter::getReportData($reportId, $this->obtenerFiltrosNuevosReportes());
        $data['data_loaded'] = true;
        $this->graficasCargadas[$reportId] = $data;
    }

    /**
     * PK-06: Obtiene los datos completos solo de la gráfica actualmente visible (evita cargar las otras 11).
     */
    public function obtenerDatosGraficaActiva(string $reportId): ?array
    {
        if (! $this->puedeVerReporte($reportId)) {
            return null;
        }

        $data = SigemReportExporter::getReportData($reportId, $this->obtenerFiltrosNuevosReportes());
        $data['data_loaded'] = true;
        $this->graficasCargadas[$reportId] = $data;

        return $data;
    }

    /**
     * Paleta de colores pastel (fondo, borde inferior y texto WCAG AA >= 4.5:1) para la barra Nivel 2 por sección.
     *
     * @return array<string, array{bg: string, color: string, text: string}>
     */
    public static function getColoresSecciones(): array
    {
        return [
            'principales' => ['bg' => '#eff6ff', 'color' => '#3b82f6', 'text' => '#1d4ed8'],
            'formatos' => ['bg' => '#fdf2f8', 'color' => '#ec4899', 'text' => '#be185d'],
            'inventario' => ['bg' => '#eff6ff', 'color' => '#3b82f6', 'text' => '#1d4ed8'],
            'estadisticas' => ['bg' => '#f0f9ff', 'color' => '#0ea5e9', 'text' => '#0369a1'],
            'mantenimiento' => ['bg' => '#fff7ed', 'color' => '#f97316', 'text' => '#c2410c'],
            'rentas' => ['bg' => '#fefce8', 'color' => '#eab308', 'text' => '#a16207'],
            'historico' => ['bg' => '#f5f3ff', 'color' => '#8b5cf6', 'text' => '#6d28d9'],
            'graficas' => ['bg' => '#f0fdf4', 'color' => '#22c55e', 'text' => '#15803d'],
        ];
    }

    /**
     * Retorna fondo, borde y color de texto WCAG AA para una sección específica.
     *
     * @return array{bg: string, color: string, text: string}
     */
    public function getColoresSeccion(string $seccion): array
    {
        return self::getColoresSecciones()[$seccion] ?? ['bg' => '#eff6ff', 'color' => '#3b82f6', 'text' => '#1d4ed8'];
    }

    /**
     * Retorna las 8 pestañas principales de Nivel 1 (sin contenedor "Nuevos Reportes").
     *
     * @return array<string, array{emoji: string, label_short: string, label_desc: string, label: string, count: int, bg: string, color: string, text: string}>
     */
    public function getPestanasPrincipalesUi(): array
    {
        $secciones = $this->getSubpestanasUi();
        $colores = self::getColoresSecciones();

        $tabs = [
            'principales' => [
                'emoji' => '📋',
                'label_short' => 'Reportes Principales',
                'label_desc' => '6 Reportes Principales del Inventario',
                'label' => '📋 Reportes Principales',
                'count' => count($this->getReportes()),
                'bg' => $colores['principales']['bg'],
                'color' => $colores['principales']['color'],
                'text' => $colores['principales']['text'],
            ],
            'formatos' => [
                'emoji' => '📄',
                'label_short' => 'Formatos PDF',
                'label_desc' => '5 Formatos Institucionales Oficiales en PDF',
                'label' => '📄 Formatos PDF',
                'count' => 5,
                'bg' => $colores['formatos']['bg'],
                'color' => $colores['formatos']['color'],
                'text' => $colores['formatos']['text'],
            ],
        ];

        foreach ($secciones as $clave => $info) {
            $paleta = $colores[$clave] ?? ['bg' => '#eff6ff', 'color' => '#3b82f6', 'text' => '#1d4ed8'];
            $tabs[$clave] = array_merge($info, $paleta);
        }

        return $tabs;
    }

    /**
     * Retorna las 6 sub-pestañas de UI para Nuevos Reportes con nombres ultra descriptivos:
     * 5 sub-pestañas de solo tablas (3, 3, 4, 4, 3 = 17) + Gráficas (12) al final. Total: 29.
     *
     * @return array<string, array{emoji: string, label_short: string, label_desc: string, label: string, count: int}>
     */
    public function getSubpestanasUi(): array
    {
        $catalogo = SigemReportExporter::getCatalogo();

        $totalGraficas = 0;
        $conteosTablas = [];

        foreach ($catalogo as $claveSub => $reportes) {
            $soloTablas = 0;
            foreach ($reportes as $meta) {
                if (! empty($meta['has_chart'])) {
                    $totalGraficas++;
                } else {
                    $soloTablas++;
                }
            }
            $conteosTablas[$claveSub] = $soloTablas;
        }

        $definiciones = [
            'inventario' => [
                'emoji' => '🏢',
                'label_short' => 'Inventario',
                'label_desc' => 'Equipos registrados, estado actual y ubicación física',
            ],
            'estadisticas' => [
                'emoji' => '📊',
                'label_short' => 'Estadísticas',
                'label_desc' => 'Antigüedad, distribución y comparativas del parque',
            ],
            'mantenimiento' => [
                'emoji' => '🔧',
                'label_short' => 'Mantenimiento',
                'label_desc' => 'Solicitudes, reparaciones y tiempos de atención',
            ],
            'rentas' => [
                'emoji' => '💰',
                'label_short' => 'Rentas',
                'label_desc' => 'Contratos activos, vencimientos y gasto mensual',
            ],
            'historico' => [
                'emoji' => '📉',
                'label_short' => 'Histórico',
                'label_desc' => 'Bajas, entregas y registro de movimientos',
            ],
        ];

        $tabs = [];

        foreach ($definiciones as $claveSub => $def) {
            $tabs[$claveSub] = [
                'emoji' => $def['emoji'],
                'label_short' => $def['label_short'],
                'label_desc' => $def['label_desc'],
                'label' => "{$def['emoji']} {$def['label_short']} — {$def['label_desc']}",
                'count' => $conteosTablas[$claveSub] ?? 0,
            ];
        }

        $tabs['graficas'] = [
            'emoji' => '📊',
            'label_short' => 'Gráficas',
            'label_desc' => 'Visualización interactiva de todos los datos',
            'label' => '📊 Gráficas — Visualización interactiva de todos los datos',
            'count' => $totalGraficas,
        ];

        return $tabs;
    }

    public function cambiarPaginaNuevoReporte(string $reportId, int $pagina): void
    {
        $this->paginasNuevosReportes[$reportId] = max(1, $pagina);
    }

    public function getPaginaNuevoReporte(string $reportId): int
    {
        return max(1, (int) ($this->paginasNuevosReportes[$reportId] ?? 1));
    }

    public function reiniciarPaginacionNuevosReportes(): void
    {
        $this->paginasNuevosReportes = [];
        $this->graficasCargadas = [];
    }

    public function exportarNuevoReporte(string $reportId, string $formato = 'xlsx')
    {
        abort_unless($this->puedeVerReporte($reportId), 403);

        return SigemReportExporter::export($reportId, $this->obtenerFiltrosNuevosReportes(), $formato);
    }

    public function getDatosNuevoReporte(string $reportId): ?array
    {
        if (! $this->puedeVerReporte($reportId)) {
            return null;
        }

        return SigemReportExporter::getReportData($reportId, $this->obtenerFiltrosNuevosReportes());
    }

    public function getReportesSubpestanaActual(): array
    {
        $filtros = $this->obtenerFiltrosNuevosReportes();
        $catalogo = SigemReportExporter::getCatalogo();
        $seccion = in_array($this->pestanaPrincipal, self::SECCIONES_REPORTES, true)
            ? $this->pestanaPrincipal
            : $this->subpestanaReportes;
        $resultado = [];

        if ($seccion === 'graficas') {
            // PK-06: Carga lazy — retornar metadatos ligeros sin ejecutar los 12 reportes en 1 request
            foreach ($catalogo as $reportes) {
                foreach ($reportes as $key => $meta) {
                    if (! empty($meta['has_chart']) && $this->puedeVerReporte($key)) {
                        if (isset($this->graficasCargadas[$key])) {
                            $resultado[] = $this->graficasCargadas[$key];
                        } else {
                            $resultado[] = [
                                'id' => $meta['id'] ?? $key,
                                'alias' => $meta['alias'] ?? $key,
                                'subpestana' => $meta['categoria'] ?? 'graficas',
                                'titulo' => $meta['titulo'] ?? 'Gráfica',
                                'titulo_ui' => $meta['titulo_ui'] ?? ($meta['titulo'] ?? 'Gráfica'),
                                'emoji' => $meta['icono'] ?? '📊',
                                'descripcion_corta' => $meta['descripcion_corta'] ?? ($meta['descripcion'] ?? ''),
                                'descripcion' => $meta['descripcion'] ?? '',
                                'usa_fechas' => (bool) ($meta['usa_fechas'] ?? false),
                                'has_chart' => true,
                                'headers' => $meta['columnas'] ?? [],
                                'rows' => [],
                                'chart' => null,
                                'data_loaded' => false,
                            ];
                        }
                    }
                }
            }

            return $resultado;
        }

        foreach ($catalogo[$seccion] ?? [] as $key => $meta) {
            if (empty($meta['has_chart']) && $this->puedeVerReporte($key)) {
                $resultado[] = SigemReportExporter::getReportData($key, $filtros);
            }
        }

        return $resultado;
    }

    protected function puedeVerReporte(string $reportId): bool
    {
        $user = auth()->user();
        if (! $user) {
            return ! ($this instanceof \App\Filament\ServicioSocial\Pages\ReportesPage) && app()->runningUnitTests();
        }
        if (! $user->activo) {
            return false;
        }

        if ($this->esUsuarioAdminReportes()) {
            return true;
        }

        if (empty($this->visibilidadServicioSocial)) {
            $this->visibilidadServicioSocial = \App\Services\ConfigPreferenciasService::obtenerVisibilidadReportesSS();
        }

        return \App\Services\ConfigPreferenciasService::esReporteVisibleParaSS($reportId, $this->visibilidadServicioSocial);
    }

    protected function esUsuarioAdminReportes(): bool
    {
        $user = auth()->user();
        if (! $user || ! $user->activo || $this instanceof \App\Filament\ServicioSocial\Pages\ReportesPage) {
            return false;
        }

        return $user->hasRole(RoleEnum::ADMIN->value)
            || $user->hasRole('Admin')
            || $user->hasRole('admin')
            || $user->can(RoleEnum::PERM_ACCESS_ADMIN);
    }

    public function getDatosReporte(string $reportId, string $formato = 'pantalla'): ?array
    {
        if (! $this->puedeVerReporte($reportId)) {
            return null;
        }

        return SigemLegacyReportBuilder::generar($reportId, $formato, $this->obtenerFiltrosNuevosReportes());
    }

    public function getTotalSinFiltrosReportePrincipal(string $reportId): int
    {
        if (! $this->puedeVerReporte($reportId)) {
            return 0;
        }

        return SigemLegacyReportBuilder::countSinFiltros($reportId);
    }

    public function getTotalSinFiltrosNuevoReporte(string $reportId): int
    {
        if (! $this->puedeVerReporte($reportId)) {
            return 0;
        }

        return SigemReportExporter::countSinFiltros($reportId);
    }
}
