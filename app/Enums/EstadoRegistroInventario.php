<?php

namespace App\Enums;

enum EstadoRegistroInventario: string
{
    case Pendiente = 'Pendiente';
    case Aprobado = 'Aprobado';
    case Rechazado = 'Rechazado';

    /**
     * Mapa de sinónimos históricos -> valor canónico válido en el ENUM de MySQL.
     *
     * @var array<string, string>
     */
    public const SYNONYM_MAP = [
        'Pendiente de Revisión' => 'Pendiente',
        'Pendiente de revisión' => 'Pendiente',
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
