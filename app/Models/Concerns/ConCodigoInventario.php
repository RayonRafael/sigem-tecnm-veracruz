<?php

namespace App\Models\Concerns;

use App\Models\Material;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

trait ConCodigoInventario
{
    /**
     * Auto-genera un código institucional con formato MARCA-MODELO-### (ej. HP-LJ4103-001)
     * dentro de una transacción con reintentos ante colisión de unicidad (BD-07).
     */
    public function generarCodigo(int $maxIntentos = 5): string
    {
        $material = $this->material ?: ($this->id_producto ? Material::with('marca')->find($this->id_producto) : null);

        $marcaRaw = $material?->marca?->nombre ?? '';
        $modeloRaw = $this->modelo ?: ($material?->modelo ?? '');

        $marca = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $marcaRaw));
        if (empty($marca)) {
            $marca = 'ACT';
        }

        $modelo = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $modeloRaw));
        if (empty($modelo)) {
            $modelo = 'GEN';
        }

        $prefix = "{$marca}-{$modelo}";
        $intento = 0;

        while (true) {
            try {
                return DB::transaction(function () use ($prefix): string {
                    $query = static::withTrashed()->where('codigo', 'LIKE', "{$prefix}-%");

                    if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                        $query->lockForUpdate();
                    }

                    $codigosExistentes = $query
                        ->pluck('codigo')
                        ->map(function ($cod) {
                            return preg_match('/-(\d+)$/', (string) $cod, $matches) ? (int) $matches[1] : 0;
                        });

                    $consecutivo = ($codigosExistentes->max() ?? 0) + 1;
                    $codigo = sprintf('%s-%03d', $prefix, $consecutivo);

                    while (static::withTrashed()->where('codigo', $codigo)->exists()) {
                        $consecutivo++;
                        $codigo = sprintf('%s-%03d', $prefix, $consecutivo);
                    }

                    return $codigo;
                });
            } catch (UniqueConstraintViolationException $e) {
                $intento++;
                if ($intento >= $maxIntentos) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Guarda el registro regenerando código automáticamente ante colisión concurrente (BD-07).
     */
    public function guardarConCodigoUnico(int $maxIntentos = 5): bool
    {
        $intento = 0;

        while (true) {
            if (blank($this->codigo)) {
                $this->codigo = $this->generarCodigo($maxIntentos);
            }

            try {
                return $this->save();
            } catch (UniqueConstraintViolationException $e) {
                $intento++;
                if ($intento >= $maxIntentos) {
                    throw $e;
                }
                $this->codigo = $this->generarCodigo($maxIntentos);
            }
        }
    }
}
