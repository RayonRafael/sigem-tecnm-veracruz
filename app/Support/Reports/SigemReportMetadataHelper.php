<?php

namespace App\Support\Reports;

/**
 * Helper de metadatos visuales y resúmenes para los 29 Nuevos Reportes SIGEM.
 */
class SigemReportMetadataHelper
{
    /**
     * Retorna el estado vacío amigable (icono, título y descripción) para cada uno de los 29 Nuevos Reportes.
     *
     * @return array{icono: string, titulo: string, descripcion: string}
     */
    public static function getEmptyState(string $id, array $aliasMap = []): array
    {
        $canonical = $aliasMap[$id] ?? $id;
        if ($canonical === 'mantenimiento_historial') {
            $canonical = 'mantenimiento_historial_equipo';
        }

        return match ($canonical) {
            'inventario_general' => [
                'icono' => '📋',
                'titulo' => 'No hay equipos registrados aún',
                'descripcion' => 'Registra equipos usando el botón "+ Registrar equipo" para comenzar.',
            ],
            'inventario_por_departamento' => [
                'icono' => '📊',
                'titulo' => 'Sin datos de departamentos',
                'descripcion' => 'Asigna equipos a departamentos para ver su distribución.',
            ],
            'inventario_por_area' => [
                'icono' => '🏢',
                'titulo' => 'No hay equipos asignados a áreas',
                'descripcion' => 'Asigna equipos a un área desde la sección de Inventario.',
            ],
            'inventario_por_tipo' => [
                'icono' => '🍩',
                'titulo' => 'Sin equipos clasificados por tipo',
                'descripcion' => 'Registra equipos con su tipo de material para ver esta distribución.',
            ],
            'inventario_por_estado' => [
                'icono' => '🍩',
                'titulo' => 'Sin datos de estado operativo',
                'descripcion' => 'Registra equipos para consultar su distribución por estado actual.',
            ],
            'inventario_por_aula' => [
                'icono' => '📋',
                'titulo' => 'No hay equipos asignados a aulas',
                'descripcion' => 'Asigna equipos a un aula desde la sección de Inventario.',
            ],
            'estadisticas_antiguos' => [
                'icono' => '📅',
                'titulo' => 'No hay equipos para mostrar',
                'descripcion' => 'Registra equipos para comenzar a ver su antigüedad.',
            ],
            'estadisticas_sin_asignar' => [
                'icono' => '❓',
                'titulo' => 'Todos los equipos están asignados',
                'descripcion' => 'No hay equipos pendientes de asignación de área o receptor.',
            ],
            'estadisticas_depto_mas_equipos' => [
                'icono' => '📊',
                'titulo' => 'Sin datos de departamentos',
                'descripcion' => 'Asigna equipos a departamentos para ver esta estadística.',
            ],
            'estadisticas_mas_movidos' => [
                'icono' => '📊',
                'titulo' => 'Sin movimientos registrados',
                'descripcion' => 'Los equipos aparecerán aquí cuando tengan cambios de área o estado.',
            ],
            'estadisticas_propio_vs_rentado' => [
                'icono' => '🥧',
                'titulo' => 'Sin datos de propiedad',
                'descripcion' => 'Registra equipos con su tipo de propiedad (Propio/Rentado) para ver la comparativa.',
            ],
            'estadisticas_resumen_general' => [
                'icono' => '📊',
                'titulo' => 'Sin datos para resumir',
                'descripcion' => 'Registra equipos para ver el resumen general del inventario.',
            ],
            'mantenimiento_depto_pide_mas' => [
                'icono' => '📊',
                'titulo' => 'Sin solicitudes de mantenimiento por departamento',
                'descripcion' => 'Las solicitudes de mantenimiento por departamento aparecerán aquí cuando se registren.',
            ],
            'mantenimiento_tipo_mas_frecuente' => [
                'icono' => '🔧',
                'titulo' => 'Sin mantenimientos registrados',
                'descripcion' => 'Los tipos con más mantenimiento aparecerán aquí cuando haya registros.',
            ],
            'mantenimiento_por_mes' => [
                'icono' => '📈',
                'titulo' => 'Sin mantenimientos mensuales registrados',
                'descripcion' => 'La evolución mensual aparecerá aquí cuando se registren órdenes de mantenimiento.',
            ],
            'mantenimiento_en_curso' => [
                'icono' => '🔧',
                'titulo' => 'No hay equipos en mantenimiento actualmente',
                'descripcion' => 'Cuando un equipo entre a mantenimiento, aparecerá aquí con su historial de reparaciones.',
            ],
            'mantenimiento_tiempo_promedio' => [
                'icono' => '⏱️',
                'titulo' => 'Sin datos de tiempo de mantenimiento',
                'descripcion' => 'Se calculará automáticamente cuando haya mantenimientos completados.',
            ],
            'mantenimiento_historial_equipo' => [
                'icono' => '📜',
                'titulo' => 'Sin historial de mantenimientos',
                'descripcion' => 'El historial aparecerá aquí cuando se registren mantenimientos para cada equipo.',
            ],
            'rentas_equipos' => [
                'icono' => '💰',
                'titulo' => 'No hay equipos rentados actualmente',
                'descripcion' => 'Los equipos rentados aparecerán aquí con su proveedor y costo.',
            ],
            'rentas_proximas_vencer' => [
                'icono' => '⚠️',
                'titulo' => 'No hay rentas próximas a vencer',
                'descripcion' => 'Los contratos que se acerquen a su vencimiento aparecerán aquí.',
            ],
            'rentas_vencidas' => [
                'icono' => '⚠️',
                'titulo' => 'No hay rentas vencidas',
                'descripcion' => '¡Bien! Todos los contratos de renta están vigentes.',
            ],
            'rentas_gasto_mensual' => [
                'icono' => '📈',
                'titulo' => 'Sin gasto de rentas registrado',
                'descripcion' => 'El gasto mensual se calculará cuando haya contratos de renta activos.',
            ],
            'rentas_por_proveedor' => [
                'icono' => '🏢',
                'titulo' => 'Sin rentas por proveedor',
                'descripcion' => 'Las rentas aparecerán agrupadas por proveedor cuando haya contratos.',
            ],
            'rent_seguimiento' => [
                'icono' => '📊',
                'titulo' => 'Sin contratos de seguimiento',
                'descripcion' => 'Los contratos de renta aparecerán aquí para su seguimiento.',
            ],
            'historico_cambios_area' => [
                'icono' => '📈',
                'titulo' => 'Sin cambios de área registrados',
                'descripcion' => 'Los movimientos de equipo entre áreas aparecerán aquí.',
            ],
            'historico_bajas' => [
                'icono' => '📉',
                'titulo' => 'No hay equipos dados de baja',
                'descripcion' => 'Los equipos dados de baja aparecerán aquí con su fecha y motivo.',
            ],
            'historico_entregas' => [
                'icono' => '📦',
                'titulo' => 'No hay entregas registradas',
                'descripcion' => 'Las entregas de equipos a receptores aparecerán aquí.',
            ],
            'historico_actividad_usuario' => [
                'icono' => '📊',
                'titulo' => 'Sin actividad registrada',
                'descripcion' => 'La actividad de cada usuario aparecerá aquí cuando haya movimientos.',
            ],
            'historico_general' => [
                'icono' => '📜',
                'titulo' => 'Sin historial de operaciones',
                'descripcion' => 'Todas las operaciones del sistema aparecerán aquí cronológicamente.',
            ],
            default => [
                'icono' => '📊',
                'titulo' => 'Sin registros disponibles',
                'descripcion' => 'No se encontraron datos con los filtros aplicados actualmente.',
            ],
        };
    }

    /**
     * Genera el resumen inline conciso para el encabezado del acordeón (ej. "· 14 deptos · 472 equipos").
     */
    public static function computeResumenInline(string $id, array $headers, array $rows): string
    {
        $count = count($rows);

        return match ($id) {
            'inventario_por_departamento', 'inv_depto' => '· ' . $count . ' deptos · ' . array_sum(array_map('intval', array_column($rows, 1))) . ' equipos',
            'inventario_por_tipo', 'inv_tipo' => "· {$count} tipos",
            'inventario_por_estado', 'inv_estado' => "· {$count} estados",
            'estadisticas_depto_mas_equipos', 'est_top_deptos' => "· {$count} deptos",
            'estadisticas_mas_movidos', 'est_movidos' => "· {$count} equipos",
            'estadisticas_propio_vs_rentado', 'est_propiedad' => '· ' . array_sum(array_map('intval', array_column($rows, 1))) . ' equipos',
            'mantenimiento_depto_pide_mas', 'mant_top_deptos' => "· {$count} deptos",
            'mantenimiento_por_mes', 'mant_por_mes' => "· {$count} meses",
            'rentas_proximas_vencer', 'rent_por_vencer' => "· {$count} equipos",
            'rentas_gasto_mensual', 'rent_gasto_mensual' => '· $' . number_format(array_sum(array_map(
                fn ($r) => (float) preg_replace('/[^0-9.]/', '', (string) ($r[2] ?? '0')),
                $rows
            )), 2) . ' MXN total',
            'historico_cambios_area', 'hist_cambios_area' => "· {$count} cambios",
            'historico_actividad_usuario', 'hist_actividad_usuario' => "· {$count} usuarios",
            'inventario_general', 'inv_general' => "· {$count} registros · " . count($headers) . ' columnas',
            'inventario_por_area', 'inv_area' => "· {$count} áreas",
            'inventario_por_aula', 'inv_aula' => "· {$count} aulas",
            'estadisticas_antiguos', 'est_antiguos' => '· Top 20',
            'estadisticas_sin_asignar', 'est_sin_asignar' => "· {$count} equipos",
            'estadisticas_resumen_general', 'est_resumen' => '· ' . count($headers) . ' métricas',
            'mantenimiento_tipo_mas_frecuente', 'mant_top_tipos' => "· {$count} tipos",
            'mantenimiento_en_curso', 'mant_activos' => "· {$count} equipos",
            'mantenimiento_tiempo_promedio', 'mant_tiempos' => (function () use ($rows): string {
                $vals = array_values(array_filter(array_map(
                    fn ($r) => (float) preg_replace('/[^0-9.]/', '', (string) ($r[1] ?? '0')),
                    $rows
                ), fn ($v) => $v >= 0));
                $prom = count($vals) > 0 ? round(array_sum($vals) / count($vals), 1) : 0;

                return "· {$prom} días prom";
            })(),
            'mantenimiento_historial_equipo', 'mant_historial' => "· {$count} registros",
            'rentas_equipos', 'rent_activas' => "· {$count} equipos",
            'rentas_vencidas', 'rent_vencidas' => "· {$count} equipos",
            'rentas_por_proveedor', 'rent_proveedores' => "· {$count} proveedores",
            'rent_seguimiento' => "· {$count} registros",
            'historico_bajas', 'hist_bajas' => "· {$count} registros",
            'historico_entregas', 'hist_entregas' => "· {$count} registros",
            'historico_general', 'hist_general' => "· {$count} registros",
            default => "· {$count} registros",
        };
    }

    /**
     * Calcula la etiqueta resumen de totales para encabezado de tarjeta.
     */
    public static function computeTotalesLabel(string $id, array $rows): string
    {
        $count = count($rows);
        switch ($id) {
            case 'estadisticas_propio_vs_rentado':
            case 'est_propiedad':
                $propios = 0;
                $rentados = 0;
                foreach ($rows as $r) {
                    if (stripos((string) ($r[0] ?? ''), 'propio') !== false) {
                        $propios = (int) ($r[1] ?? 0);
                    }
                    if (stripos((string) ($r[0] ?? ''), 'rent') !== false) {
                        $rentados = (int) ($r[1] ?? 0);
                    }
                }
                $total = $propios + $rentados;

                return "Totales: {$total} equipos | Propios: {$propios} · Rentados: {$rentados}";

            case 'inventario_por_departamento':
            case 'inv_depto':
            case 'estadisticas_depto_mas_equipos':
            case 'est_top_deptos':
                $total = array_sum(array_map('intval', array_column($rows, 1)));

                return "Totales: {$total} equipos | {$count} departamentos";

            case 'inventario_por_estado':
            case 'inv_estado':
                $total = array_sum(array_map('intval', array_column($rows, 1)));

                return "Totales: {$total} equipos | {$count} estados";

            case 'inventario_por_tipo':
            case 'inv_tipo':
                $total = array_sum(array_map('intval', array_column($rows, 1)));

                return "Totales: {$total} equipos | {$count} tipos";

            case 'mantenimiento_por_mes':
            case 'mant_por_mes':
                $total = array_sum(array_map('intval', array_column($rows, 2)));

                return "Totales: {$total} servicios en {$count} meses";

            case 'mantenimiento_depto_pide_mas':
            case 'mant_top_deptos':
                $total = array_sum(array_map('intval', array_column($rows, 1)));

                return "Totales: {$total} solicitudes | {$count} departamentos";

            case 'rentas_proximas_vencer':
            case 'rent_por_vencer':
                return "Totales: {$count} equipos con renta próxima a vencer";

            case 'rentas_gasto_mensual':
            case 'rent_gasto_mensual':
                return "Totales: {$count} periodos proyectados";

            case 'rent_seguimiento':
                $vencidas = 0;
                $porVencer = 0;
                $vigentes = 0;
                foreach ($rows as $r) {
                    $est = (string) ($r[6] ?? '');
                    if (str_contains($est, 'Vencida')) {
                        $vencidas++;
                    } elseif (str_contains($est, 'Por vencer')) {
                        $porVencer++;
                    } else {
                        $vigentes++;
                    }
                }

                return "Totales: {$count} rentados | 🔴 {$vencidas} · 🟡 {$porVencer} · 🟢 {$vigentes}";

            case 'estadisticas_mas_movidos':
            case 'est_movidos':
                return "Top {$count} equipos con más movimientos";

            case 'historico_cambios_area':
            case 'hist_cambios_area':
                return "Totales: {$count} traslados y reubicaciones";

            case 'historico_actividad_usuario':
            case 'hist_actividad_usuario':
                $total = array_sum(array_map('intval', array_column($rows, 1)));

                return "Totales: {$total} acciones registradas";

            default:
                return "Total: {$count} registros";
        }
    }
}
