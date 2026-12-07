<?php

namespace App\Support;

/**
 * Catálogo estático de los 29 reportes (12 con gráfica + 17 solo tabla) organizados en 5 sub-pestañas.
 * Los datos viven en config/sigem_reports.php (COD-02).
 */
class SigemReportCatalog
{
    /**
     * Retorna el catálogo completo de los 29 reportes organizados en 5 sub-pestañas.
     */
    public static function getCatalogo(): array
    {
        $catalogo = config('sigem_reports.catalogo');
        if (is_array($catalogo) && ! empty($catalogo)) {
            return $catalogo;
        }

        $file = base_path('config/sigem_reports.php');
        $raw = is_file($file) ? require $file : [];

        return (array) ($raw['catalogo'] ?? []);
    }

    /**
     * Retorna las 5 sub-pestañas disponibles para la sección de Nuevos Reportes.
     */
    public static function getSubpestanas(): array
    {
        $subpestanas = config('sigem_reports.subpestanas');
        if (is_array($subpestanas) && ! empty($subpestanas)) {
            return $subpestanas;
        }

        $file = base_path('config/sigem_reports.php');
        $raw = is_file($file) ? require $file : [];

        return (array) ($raw['subpestanas'] ?? []);
    }
}
