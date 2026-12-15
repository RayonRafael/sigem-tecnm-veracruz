<?php

namespace App\Enums;

enum EstadoMantenimiento: string
{
    case PendienteRevisionAdmin = 'Pendiente Revision Admin';
    case EnProceso = 'En proceso';
    case Completado = 'Completado';
    case Cancelado = 'Cancelado';

    /**
     * Mapa de sinónimos históricos -> valor canónico válido en el ENUM de MySQL.
     *
     * @var array<string, string>
     */
    public const SYNONYM_MAP = [
        'Solicitado' => 'Pendiente Revision Admin',
        'En revisión' => 'Pendiente Revision Admin',
        'Pendiente' => 'Pendiente Revision Admin',
        'En Proceso' => 'En proceso',
        'Terminado' => 'Completado',
        'Rechazado' => 'Cancelado',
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

    public function label(): string
    {
        return match ($this) {
            self::PendienteRevisionAdmin => 'En revisión',
            self::EnProceso => 'En proceso',
            self::Completado => 'Completado',
            self::Cancelado => 'Cancelado',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::PendienteRevisionAdmin => 'info',
            self::EnProceso => 'warning',
            self::Completado => 'success',
            self::Cancelado => 'danger',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::PendienteRevisionAdmin => 'sigem-badge-pill--yellow sigem-badge-mant--pendiente',
            self::EnProceso => 'sigem-badge-pill--blue sigem-badge-mant--en-proceso',
            self::Completado => 'sigem-badge-pill--green sigem-badge-mant--completado',
            self::Cancelado => 'sigem-badge-pill--gray sigem-badge-mant--cancelado',
        };
    }

    public static function labelFor(?string $value): string
    {
        $canonical = self::normalize($value);
        $case = $canonical !== null ? self::tryFrom($canonical) : null;

        return $case?->label() ?? ($value ?? self::PendienteRevisionAdmin->label());
    }

    public static function badgeClassFor(?string $value): string
    {
        $canonical = self::normalize($value);
        $case = $canonical !== null ? self::tryFrom($canonical) : null;

        return $case?->badgeClass() ?? 'sigem-badge-pill--gray sigem-badge-mant--cancelado';
    }

    public static function colorFor(?string $value): string
    {
        $canonical = self::normalize($value);
        $case = $canonical !== null ? self::tryFrom($canonical) : null;

        return $case?->color() ?? 'gray';
    }

    /**
     * Estados activos / en curso de mantenimiento.
     *
     * @return list<string>
     */
    public static function activos(): array
    {
        return [
            self::PendienteRevisionAdmin->value,
            self::EnProceso->value,
        ];
    }

    /**
     * Estados históricos / cerrados de mantenimiento.
     *
     * @return list<string>
     */
    public static function cerrados(): array
    {
        return [
            self::Completado->value,
            self::Cancelado->value,
        ];
    }

    /**
     * Devuelve opciones [valor_canonico => etiqueta_ui].
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
