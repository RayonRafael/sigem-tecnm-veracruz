<?php

namespace App\Support;

use App\Models\Area;
use App\Models\Departamento;
use App\Models\Salon;
use Filament\Forms;

class UbicacionHelper
{
    /** @var array<int|string, ?Departamento> */
    private static array $deptosCache = [];

    /** @var array<int|string, ?Area> */
    private static array $areasCache = [];

    /** @var array<int|string, ?Salon> */
    private static array $salonesCache = [];

    /**
     * Limpia el caché en memoria por request (útil en tests y tras modificar catálogos).
     */
    public static function clearMemoryCache(): void
    {
        self::$deptosCache = [];
        self::$areasCache = [];
        self::$salonesCache = [];
    }

    protected static function findDepartamento(int|string $id): ?Departamento
    {
        if (! array_key_exists($id, self::$deptosCache)) {
            self::$deptosCache[$id] = Departamento::find($id);
        }

        return self::$deptosCache[$id];
    }

    protected static function findArea(int|string $id): ?Area
    {
        if (! array_key_exists($id, self::$areasCache)) {
            self::$areasCache[$id] = Area::with('departamento')->find($id);
        }

        return self::$areasCache[$id];
    }

    protected static function findSalon(int|string $id): ?Salon
    {
        if (! array_key_exists($id, self::$salonesCache)) {
            self::$salonesCache[$id] = Salon::with('area.departamento')->find($id);
        }

        return self::$salonesCache[$id];
    }

    /**
     * Construye una cadena descriptiva de ubicación jerárquica:
     * Departamento > Área > Aula X > Estación Y
     */
    public static function construir($departamentoId, $areaId, $salonId = null, $estacion = null): string
    {
        $partes = [];

        $departamento = $departamentoId ? self::findDepartamento($departamentoId) : null;
        $area = $areaId ? self::findArea($areaId) : null;

        $salon = null;
        $nombreSalon = null;

        if (! empty($salonId)) {
            if (is_numeric($salonId)) {
                $salon = self::findSalon($salonId);
                $nombreSalon = $salon?->nombre;
            } elseif (is_string($salonId)) {
                $nombreSalon = trim($salonId);
            }
        }

        if (! $area && $salon?->area) {
            $area = $salon->area;
        }

        if (! $departamento && $area?->departamento) {
            $departamento = $area->departamento;
        }

        if ($departamento?->nombre) {
            $partes[] = trim($departamento->nombre);
        }

        if ($area?->nombre) {
            $partes[] = trim($area->nombre);
        }

        if (! empty($nombreSalon)) {
            $nombreSalon = trim($nombreSalon);
            $partes[] = str_starts_with(strtolower($nombreSalon), 'aula')
                ? $nombreSalon
                : 'Aula ' . $nombreSalon;
        }

        if (! empty($estacion)) {
            $estacionStr = trim((string) $estacion);
            $partes[] = str_starts_with(strtolower($estacionStr), 'estación') || str_starts_with(strtolower($estacionStr), 'estacion')
                ? $estacionStr
                : 'Estación ' . $estacionStr;
        }

        return implode(' > ', $partes);
    }

    /**
     * Actualiza el campo 'ubicacion_fisica' en el formulario reactivo de Filament.
     */
    public static function actualizarDescriptiva(Forms\Set $set, Forms\Get $get): void
    {
        $partes = [];
        if ($deptoId = $get('departamento_id')) {
            $depto = self::findDepartamento($deptoId);
            if ($depto) {
                $partes[] = $depto->nombre;
            }
        }
        if ($areaId = $get('area_id')) {
            $area = self::findArea($areaId);
            if ($area) {
                $partes[] = $area->nombre;
            }
        }
        if ($aula = ($get('aula') ?: $get('especificaciones.aula'))) {
            $partes[] = "Aula {$aula}";
        }
        if (! empty($partes)) {
            $set('ubicacion_fisica', implode(' > ', $partes));
        }
    }
}
