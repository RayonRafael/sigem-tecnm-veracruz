<?php

namespace App\Support;

use App\Services\ConfigPreferenciasService;

class SigemPagination
{
    /**
     * Retorna el número de registros por hoja preferido por el usuario activo,
     * leyendo primero la sesión y luego la configuración persistente (fallback 10).
     */
    public static function getPageOption(): int
    {
        if (session()->has('sigem_registros_por_hoja')) {
            return (int) session('sigem_registros_por_hoja');
        }

        $userId = auth()->id();
        if ($userId === null) {
            return 10;
        }

        return ConfigPreferenciasService::obtenerRegistrosPorHoja((int) $userId);
    }

    /**
     * Retorna el array de opciones disponibles para el selector de paginado,
     * asegurando que la opción activa esté presente.
     */
    public static function getPageOptions(): array
    {
        $current = self::getPageOption();
        $options = [10, 25, 50, 100];
        if (! in_array($current, $options, true)) {
            $options[] = $current;
            sort($options);
        }

        return $options;
    }
}
