<?php

namespace App\Enums;

enum EstadoInventario: string
{
    case Disponible = 'Disponible';
    case Asignado = 'Asignado';
    case Reasignado = 'Reasignado';
    case EnMantenimiento = 'En Mantenimiento';
    case DadoDeBaja = 'Dado de baja';
    case SolicitudDeBaja = 'Solicitud de baja';
    case CambioDeArea = 'Cambio de área';
    case Danado = 'Dañado';
    case DevueltoAProveedor = 'Devuelto a Proveedor';

    /**
     * Mapa de sinónimos históricos -> valor canónico.
     *
     * @var array<string, string>
     */
    public const SYNONYM_MAP = [
        'Baja' => 'Dado de baja',
        'Baja definitiva' => 'Dado de baja',
        'En mantenimiento' => 'En Mantenimiento',
        'Daño' => 'Dañado',
        'Asignación Permanente' => 'Asignado',
        'Asignacion Permanente' => 'Asignado',
    ];

    /**
     * Normaliza cualquier sinónimo conocido al valor canónico del Enum.
     */
    public static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return self::SYNONYM_MAP[$trimmed] ?? $trimmed;
    }

    public function color(): string
    {
        return match ($this) {
            self::Disponible => 'success',
            self::Asignado, self::Reasignado => 'info',
            self::EnMantenimiento => 'warning',
            self::DadoDeBaja, self::Danado => 'danger',
            self::SolicitudDeBaja, self::CambioDeArea => 'gray',
            self::DevueltoAProveedor => 'warning',
        };
    }

    public function infolistColor(): string
    {
        return match ($this) {
            self::Disponible => 'success',
            self::Asignado => 'info',
            self::Reasignado => 'reassign',
            self::EnMantenimiento, self::SolicitudDeBaja => 'warning',
            self::DadoDeBaja, self::Danado => 'danger',
            self::CambioDeArea, self::DevueltoAProveedor => 'gray',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Disponible => 'sigem-badge-inv--disponible',
            self::Asignado => 'sigem-badge-inv--asignado',
            self::EnMantenimiento => 'sigem-badge-inv--mantenimiento',
            self::Reasignado => 'sigem-badge-inv--reasignado',
            self::SolicitudDeBaja => 'sigem-badge-inv--solicitud-baja',
            self::CambioDeArea => 'sigem-badge-inv--cambio-area',
            self::DadoDeBaja, self::Danado => 'sigem-badge-inv--baja',
            self::DevueltoAProveedor => 'sigem-badge-sol--cancelado',
        };
    }

    public function icono(): string
    {
        return match ($this) {
            self::Disponible => 'heroicon-m-check-circle',
            self::Asignado => 'heroicon-m-user',
            self::Reasignado => 'heroicon-m-arrow-path',
            self::EnMantenimiento => 'heroicon-m-wrench-screwdriver',
            self::DadoDeBaja => 'heroicon-m-x-circle',
            self::SolicitudDeBaja => 'heroicon-m-clock',
            self::CambioDeArea => 'heroicon-m-arrow-right-circle',
            self::Danado => 'heroicon-m-exclamation-triangle',
            self::DevueltoAProveedor => 'heroicon-m-arrow-uturn-left',
        };
    }

    public static function badgeClassFor(?string $value): string
    {
        $canonical = self::normalize($value ?? self::Disponible->value);
        $case = $canonical !== null ? self::tryFrom($canonical) : null;

        return $case?->badgeClass() ?? 'sigem-badge-sol--cancelado';
    }

    public static function infolistColorFor(?string $value): string
    {
        $canonical = self::normalize($value);
        $case = $canonical !== null ? self::tryFrom($canonical) : null;

        return $case?->infolistColor() ?? 'gray';
    }

    /**
     * Devuelve las opciones como array asociativo [valor => label].
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->value;
        }

        return $options;
    }
}
