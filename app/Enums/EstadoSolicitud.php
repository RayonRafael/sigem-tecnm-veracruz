<?php

namespace App\Enums;

enum EstadoSolicitud: string
{
    case Pendiente = 'Pendiente';
    case Autorizado = 'Autorizado';
    case Rechazado = 'Rechazado';
    case Completado = 'Completado';
    case Cancelado = 'Cancelado';

    /**
     * Mapa de sinónimos históricos -> valor canónico válido en el ENUM de MySQL.
     *
     * @var array<string, string>
     */
    public const SYNONYM_MAP = [
        'Solicitado' => 'Pendiente',
        'En revisión' => 'Pendiente',
        'Pendiente Revision Admin' => 'Pendiente',
        'Pendiente de Revisión' => 'Pendiente',
        'Terminado' => 'Completado',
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
            self::Pendiente => 'warning',
            self::Autorizado => 'success',
            self::Rechazado, self::Cancelado => 'danger',
            self::Completado => 'info',
        };
    }

    /**
     * Estados activos que requieren seguimiento (pendiente de autorizar o pendiente de entregar).
     *
     * @return list<string>
     */
    public static function activos(): array
    {
        return [
            self::Pendiente->value,
            self::Autorizado->value,
        ];
    }

    /**
     * Estados históricos / cerrados.
     *
     * @return list<string>
     */
    public static function cerrados(): array
    {
        return [
            self::Completado->value,
            self::Rechazado->value,
            self::Cancelado->value,
        ];
    }

    /**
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
