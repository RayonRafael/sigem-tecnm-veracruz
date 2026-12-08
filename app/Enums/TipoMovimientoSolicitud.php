<?php

namespace App\Enums;

enum TipoMovimientoSolicitud: string
{
    case AsignacionPermanente = 'Asignacion Permanente';
    case AsignacionTemporal = 'Asignacion Temporal';
    case RentaExterna = 'Renta Externa';

    public function label(): string
    {
        return match ($this) {
            self::AsignacionPermanente => 'Salida (Permanente)',
            self::AsignacionTemporal => 'Entrada (Temporal)',
            self::RentaExterna => 'Traslado (Renta)',
        };
    }

    /**
     * Opciones clave => etiqueta legible para selects y filtros.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $out = [];
        foreach (self::cases() as $case) {
            $out[$case->value] = $case->label();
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
