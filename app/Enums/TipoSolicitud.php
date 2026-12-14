<?php

namespace App\Enums;

enum TipoSolicitud: string
{
    case AsignacionPermanente = 'Asignacion Permanente';
    case AsignacionTemporal = 'Asignacion Temporal';
    case RentaExterna = 'Renta Externa';

    public function label(): string
    {
        return match ($this) {
            self::AsignacionPermanente => 'Asignación Permanente',
            self::AsignacionTemporal => 'Asignación Temporal',
            self::RentaExterna => 'Renta Externa',
        };
    }

    public function icono(): string
    {
        return match ($this) {
            self::AsignacionPermanente => '📦',
            self::AsignacionTemporal => '🔄',
            self::RentaExterna => '🏢',
        };
    }

    public function descripcion(): string
    {
        return match ($this) {
            self::AsignacionPermanente => 'El material sale del almacén permanentemente',
            self::AsignacionTemporal => 'Préstamo temporal que requiere devolución',
            self::RentaExterna => 'El material cambia de ubicación o se renta',
        };
    }

    public function requiereStock(): bool
    {
        return in_array($this, [
            self::AsignacionPermanente,
            self::AsignacionTemporal,
        ], true);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $c): array => [$c->value => $c->label()])
            ->toArray();
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }

    /**
     * Normaliza un valor canónico (o alias heredado) al valor exacto del ENUM SQL.
     */
    public static function normalize(?string $value): string
    {
        return match (trim((string) $value)) {
            self::AsignacionPermanente->value, 'Asignación Permanente', 'Salida' => self::AsignacionPermanente->value,
            self::AsignacionTemporal->value, 'Asignación Temporal', 'Entrada' => self::AsignacionTemporal->value,
            self::RentaExterna->value, 'Traslado' => self::RentaExterna->value,
            default => self::AsignacionPermanente->value,
        };
    }
}
