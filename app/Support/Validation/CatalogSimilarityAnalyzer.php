<?php

namespace App\Support\Validation;

use App\Support\SigemUniqueValidator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Análisis de duplicados y similitud en 3 niveles para catálogos base (COD-02).
 */
class CatalogSimilarityAnalyzer
{
    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>|null  $scopeWhere  Filtros adicionales (ej. ['id_departamento' => 1] para Area, FN-18)
     */
    public static function buscarPorValorNormalizado(
        string $modelClass,
        string $column,
        ?string $value,
        int|string|null $ignoreId = null,
        ?array $scopeWhere = null,
    ): ?Model {
        $needle = TextNormalizer::normalizar($value);
        if ($needle === '') {
            return null;
        }

        /** @var Model $instance */
        $instance = new $modelClass();
        $pk = $instance->getKeyName();

        $usaSoftDeletes = in_array(SoftDeletes::class, class_uses_recursive($modelClass), true);
        $query = $usaSoftDeletes ? $modelClass::withTrashed() : $modelClass::query();

        if ($ignoreId !== null && $ignoreId !== '') {
            $query->where($pk, '!=', $ignoreId);
        }

        if (! empty($scopeWhere)) {
            foreach ($scopeWhere as $col => $val) {
                $query->where($col, $val);
            }
        }

        return $query
            ->whereNotNull($column)
            ->get()
            ->first(fn (Model $row): bool => TextNormalizer::normalizar((string) $row->getAttribute($column)) === $needle);
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>|null  $scopeWhere
     * @return array{accion: string, nivel: int, mensaje: ?string, titulo: ?string, coincidencias: array<int, array{id: int|string, nombre: string, tipo: string}>}
     */
    public static function analizar(
        string $modelClass,
        string $column,
        ?string $value,
        string $etiquetaArticulo,
        int|string|null $ignoreId = null,
        ?array $scopeWhere = null,
    ): array {
        $clean = trim((string) $value);
        $needle = TextNormalizer::normalizar($clean);

        if ($needle === '') {
            return self::permitir();
        }

        /** @var Model $instance */
        $instance = new $modelClass();
        $pk = $instance->getKeyName();

        $usaSoftDeletes = in_array(SoftDeletes::class, class_uses_recursive($modelClass), true);
        $query = $usaSoftDeletes ? $modelClass::withTrashed() : $modelClass::query();

        if ($ignoreId !== null && $ignoreId !== '') {
            $query->where($pk, '!=', $ignoreId);
        }

        if (! empty($scopeWhere)) {
            foreach ($scopeWhere as $col => $val) {
                $query->where($col, $val);
            }
        }

        $registros = $query->whereNotNull($column)->get([$pk, $column]);

        foreach ($registros as $row) {
            $valorExistente = trim((string) $row->getAttribute($column));
            if ($valorExistente !== '' && TextNormalizer::normalizar($valorExistente) === $needle) {
                return [
                    'accion' => SigemUniqueValidator::ACCION_BLOQUEAR,
                    'nivel' => 1,
                    'titulo' => 'Registro duplicado',
                    'mensaje' => "Ya existe {$etiquetaArticulo} con el nombre '{$clean}'",
                    'coincidencias' => [
                        ['id' => $row->getKey(), 'nombre' => $valorExistente, 'tipo' => 'exacto'],
                    ],
                ];
            }
        }

        $advertencias = [];
        $sugerencias = [];
        $lenNeedle = strlen($needle);

        foreach ($registros as $row) {
            $valorExistente = trim((string) $row->getAttribute($column));
            $normExistente = TextNormalizer::normalizar($valorExistente);
            if ($normExistente === '') {
                continue;
            }

            $lenExist = strlen($normExistente);
            $dist = ($lenNeedle <= 255 && $lenExist <= 255) ? levenshtein($needle, $normExistente) : 999;
            $esPrefijoTruncado = str_starts_with($normExistente, $needle) && ($lenExist - $lenNeedle) >= 2 && $lenNeedle >= 3;
            $umbralLev = ($lenNeedle >= 5 && $lenExist >= 5) ? 2 : 1;

            if (! $esPrefijoTruncado && $lenNeedle >= 3 && $lenExist >= 3 && $dist > 0 && $dist <= $umbralLev) {
                $advertencias[] = [
                    'id' => $row->getKey(),
                    'nombre' => $valorExistente,
                    'tipo' => 'levenshtein',
                    'score' => $dist,
                ];
                continue;
            }

            $tipoAbrev = TextNormalizer::detectarAbreviacion($needle, $normExistente);
            if ($tipoAbrev === 'similitud_token') {
                $advertencias[] = [
                    'id' => $row->getKey(),
                    'nombre' => $valorExistente,
                    'tipo' => 'similitud_token',
                    'score' => 3,
                ];
            } elseif ($tipoAbrev !== null) {
                $sugerencias[] = [
                    'id' => $row->getKey(),
                    'nombre' => $valorExistente,
                    'tipo' => $tipoAbrev,
                ];
            }
        }

        if (! empty($advertencias)) {
            usort($advertencias, fn (array $a, array $b): int => $a['score'] <=> $b['score']);
            $top = array_slice($advertencias, 0, 5);
            $primero = $top[0]['nombre'];

            return [
                'accion' => SigemUniqueValidator::ACCION_ADVERTIR,
                'nivel' => 2,
                'titulo' => "¿Quisiste decir \"{$primero}\"?",
                'mensaje' => "Ya existe un registro similar: \"{$primero}\" (ID: #{$top[0]['id']}).",
                'coincidencias' => array_map(
                    fn (array $item): array => ['id' => $item['id'], 'nombre' => $item['nombre'], 'tipo' => $item['tipo']],
                    $top
                ),
            ];
        }

        if (! empty($sugerencias)) {
            $top = array_slice($sugerencias, 0, 5);
            $primero = $top[0]['nombre'];

            return [
                'accion' => SigemUniqueValidator::ACCION_SUGERIR,
                'nivel' => 3,
                'titulo' => "¿Quisiste decir \"{$primero}\"?",
                'mensaje' => "Encontramos registros similares que coinciden con \"{$clean}\".",
                'coincidencias' => $top,
            ];
        }

        return self::permitir();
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
