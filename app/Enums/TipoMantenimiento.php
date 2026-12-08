<?php

namespace App\Enums;

enum TipoMantenimiento: string
{
    case Preventivo = 'Preventivo';
    case Correctivo = 'Correctivo';
    case Mejora = 'Mejora';

    /**
     * Opciones clave => etiqueta para selects y filtros.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $case) {
            $out[$case->value] = $case->value;
        }

        return $out;
    }

    /**
     * Lista de valores válidos del Enum.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
