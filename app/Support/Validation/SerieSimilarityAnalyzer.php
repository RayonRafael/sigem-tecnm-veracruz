<?php

namespace App\Support\Validation;

use App\Models\Inventario;
use App\Support\SigemUniqueValidator;

/**
 * Análisis de unicidad y similitud en 2 niveles para números de serie de Inventario (COD-02).
 */
class SerieSimilarityAnalyzer
{
    /**
     * @return array{accion: string, nivel: int, mensaje: ?string, titulo: ?string, coincidencias: array<int, array{id: int|string, nombre: string, codigo: string, tipo: string}>}
     */
    public static function analizar(?string $value, int|string|null $ignoreId = null): array
    {
        $clean = trim((string) $value);
        $needle = TextNormalizer::normalizar($clean);

        if ($needle === '') {
            return self::permitir();
        }

        $query = Inventario::withTrashed()->whereNotNull('num_serie');
        if ($ignoreId !== null && $ignoreId !== '') {
            $query->where('id_inventario', '!=', $ignoreId);
        }

        $equipos = $query->get(['id_inventario', 'codigo', 'num_serie']);

        foreach ($equipos as $eq) {
            $sn = trim((string) ($eq->num_serie ?? ''));
            if ($sn !== '' && TextNormalizer::normalizar($sn) === $needle) {
                $codigoRef = filled($eq->codigo) ? (string) $eq->codigo : ('#' . $eq->id_inventario);

                return [
                    'accion' => SigemUniqueValidator::ACCION_BLOQUEAR,
                    'nivel' => 1,
                    'titulo' => 'Número de serie duplicado',
                    'mensaje' => "Este número de serie ({$clean}) ya está registrado en {$codigoRef}",
                    'coincidencias' => [
                        ['id' => $eq->id_inventario, 'nombre' => $sn, 'codigo' => $codigoRef, 'tipo' => 'exacto'],
                    ],
                ];
            }
        }

        $similares = [];
        $lenNeedle = strlen($needle);

        if ($lenNeedle >= 4 && $lenNeedle <= 255) {
            foreach ($equipos as $eq) {
                $sn = trim((string) ($eq->num_serie ?? ''));
                $normSn = TextNormalizer::normalizar($sn);
                if ($normSn === '' || strlen($normSn) < 4 || strlen($normSn) > 255) {
                    continue;
                }

                $dist = levenshtein($needle, $normSn);
                if ($dist > 0 && $dist <= 2) {
                    $codigoRef = filled($eq->codigo) ? (string) $eq->codigo : ('#' . $eq->id_inventario);
                    $similares[] = [
                        'id' => $eq->id_inventario,
                        'nombre' => $sn,
                        'codigo' => $codigoRef,
                        'tipo' => 'levenshtein',
                        'score' => $dist,
                    ];
                }
            }
        }

        if (! empty($similares)) {
            usort($similares, fn (array $a, array $b): int => $a['score'] <=> $b['score']);
            $top = array_slice($similares, 0, 5);
            $primero = $top[0];

            return [
                'accion' => SigemUniqueValidator::ACCION_ADVERTIR,
                'nivel' => 2,
                'titulo' => "¿Quisiste decir \"{$primero['nombre']}\"?",
                'mensaje' => "Ya existe un equipo con número de serie muy similar: \"{$primero['nombre']}\" ({$primero['codigo']}).",
                'coincidencias' => array_map(
                    fn (array $item): array => [
                        'id' => $item['id'],
                        'nombre' => $item['nombre'],
                        'codigo' => $item['codigo'],
                        'tipo' => $item['tipo'],
                    ],
                    $top
                ),
            ];
        }

        return self::permitir();
    }

    /**
     * @param  array<string, ?string>  $seriesPorCampo
     * @return array<string, string>
     */
    public static function validarLote(array $seriesPorCampo, int|string|null $ignoreId = null): array
    {
        $errores = [];
        $vistos = [];

        foreach ($seriesPorCampo as $campo => $valor) {
            $clean = trim((string) $valor);
            if ($clean === '') {
                continue;
            }

            $norm = TextNormalizer::normalizar($clean);
            if (isset($vistos[$norm])) {
                $errores[$campo] = "El número de serie ({$clean}) está repetido en otro componente del mismo registro";
                continue;
            }
            $vistos[$norm] = $campo;

            $analisis = self::analizar($clean, $ignoreId);
            if ($analisis['accion'] === SigemUniqueValidator::ACCION_BLOQUEAR && $analisis['mensaje']) {
                $errores[$campo] = $analisis['mensaje'];
            }
        }

        return $errores;
    }

    protected static function permitir(): array
    {
        return [
            'accion' => SigemUniqueValidator::ACCION_PERMITIR,
            'nivel' => 0,
            'mensaje' => null,
            'titulo' => null,
            'coincidencias' => [],
        ];
    }
}
