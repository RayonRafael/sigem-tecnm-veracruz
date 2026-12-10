<?php

namespace App\Support;

use App\Models\Inventario;
use App\Models\Proveedor;
use App\Models\Receptor;
use App\Support\Validation\CatalogSimilarityAnalyzer;
use App\Support\Validation\ReceptorSimilarityAnalyzer;
use App\Support\Validation\SerieSimilarityAnalyzer;
use App\Support\Validation\SimilarityAlertRenderer;
use App\Support\Validation\TextNormalizer;
use Filament\Forms;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * Orquestador de validaciones de unicidad y similitud en 4 niveles para Filament y servicios (COD-02).
 */
class SigemUniqueValidator
{
    public const ACCION_PERMITIR = 'permitir';
    public const ACCION_BLOQUEAR = 'bloquear';
    public const ACCION_ADVERTIR = 'advertir';
    public const ACCION_SUGERIR = 'sugerir';

    public static function normalizar(?string $valor): string
    {
        return TextNormalizer::normalizar($valor);
    }

    public static function normalizarRfc(?string $rfc): string
    {
        return TextNormalizer::normalizarRfc($rfc);
    }

    public static function detectarAbreviacion(string $input, string $existente): ?string
    {
        return TextNormalizer::detectarAbreviacion($input, $existente);
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>|null  $scopeWhere
     */
    public static function buscarPorValorNormalizado(string $modelClass, string $column, ?string $value, int|string|null $ignoreId = null, ?array $scopeWhere = null): ?Model
    {
        return CatalogSimilarityAnalyzer::buscarPorValorNormalizado($modelClass, $column, $value, $ignoreId, $scopeWhere);
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>|null  $scopeWhere
     */
    public static function analizarCatalogo(string $modelClass, string $column, ?string $value, string $etiquetaArticulo, int|string|null $ignoreId = null, ?array $scopeWhere = null): array
    {
        return CatalogSimilarityAnalyzer::analizar($modelClass, $column, $value, $etiquetaArticulo, $ignoreId, $scopeWhere);
    }

    public static function analizarSerieInventario(?string $value, int|string|null $ignoreId = null): array
    {
        return SerieSimilarityAnalyzer::analizar($value, $ignoreId);
    }

    public static function analizarReceptor(?string $nombre, ?string $apellidoPaterno = null, ?string $apellidoMaterno = null, int|string|null $ignoreId = null): array
    {
        return ReceptorSimilarityAnalyzer::analizar($nombre, $apellidoPaterno, $apellidoMaterno, $ignoreId);
    }

    public static function renderAlertaHtml(array $analisis): HtmlString
    {
        return SimilarityAlertRenderer::render($analisis);
    }

    public static function validarSerieInventario(?string $value, int|string|null $ignoreId = null): ?string
    {
        $analisis = self::analizarSerieInventario($value, $ignoreId);

        return $analisis['accion'] === self::ACCION_BLOQUEAR ? $analisis['mensaje'] : null;
    }

    /**
     * @param  array<string, ?string>  $seriesPorCampo
     * @return array<string, string>
     */
    public static function validarSeriesLote(array $seriesPorCampo, int|string|null $ignoreId = null): array
    {
        return SerieSimilarityAnalyzer::validarLote($seriesPorCampo, $ignoreId);
    }

    /**
     * @param  array<int, array{field: string, skipIf?: string, onlyTypes?: array<int, string>}>  $camposHermanos
     */
    public static function reglaSerieUnica(array $camposHermanos = []): \Closure
    {
        return function (Forms\Get $get, ?Model $record = null) use ($camposHermanos): \Closure {
            return function (string $attribute, $value, \Closure $fail) use ($get, $record, $camposHermanos): void {
                $clean = trim((string) $value);
                if ($clean === '') {
                    return;
                }

                $ignoreId = $record instanceof Inventario ? $record->getKey() : null;
                if ($error = self::validarSerieInventario($clean, $ignoreId)) {
                    $fail($error);

                    return;
                }

                if (empty($camposHermanos)) {
                    return;
                }

                $norm = self::normalizar($clean);
                $tipoActual = (string) ($get('tipo_equipo') ?? 'pc');

                foreach ($camposHermanos as $hermano) {
                    if (! empty($hermano['onlyTypes']) && ! in_array($tipoActual, $hermano['onlyTypes'], true)) {
                        continue;
                    }
                    if (! empty($hermano['skipIf']) && (bool) $get($hermano['skipIf'])) {
                        continue;
                    }
                    $otroValor = trim((string) $get($hermano['field']));
                    if ($otroValor !== '' && self::normalizar($otroValor) === $norm) {
                        $fail("El número de serie ({$clean}) está repetido en otro componente del mismo registro");

                        return;
                    }
                }
            };
        };
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>|null  $scopeWhere
     */
    public static function validarCatalogoUnico(string $modelClass, string $column, ?string $value, string $etiquetaArticulo, int|string|null $ignoreId = null, ?array $scopeWhere = null): ?string
    {
        $analisis = self::analizarCatalogo($modelClass, $column, $value, $etiquetaArticulo, $ignoreId, $scopeWhere);

        return $analisis['accion'] === self::ACCION_BLOQUEAR ? $analisis['mensaje'] : null;
    }

    /**
     * Regla de unicidad para Área acotada a su Departamento (FN-18).
     */
    public static function reglaAreaUnicaEnDepartamento(bool $ignorarRecord = true): \Closure
    {
        return function (Forms\Get $get, ?Model $record = null) use ($ignorarRecord): \Closure {
            return function (string $attribute, $value, \Closure $fail) use ($get, $record, $ignorarRecord): void {
                $ignoreId = ($ignorarRecord && $record instanceof \App\Models\Area) ? $record->getKey() : null;
                $deptoId = $get('id_departamento');
                $scopeWhere = filled($deptoId) ? ['id_departamento' => (int) $deptoId] : null;
                if ($error = self::validarCatalogoUnico(\App\Models\Area::class, 'nombre', is_scalar($value) ? (string) $value : null, 'un área', $ignoreId, $scopeWhere)) {
                    $fail($error);
                }
            };
        };
    }

    /** @param class-string<Model> $modelClass */
    public static function reglaCatalogoUnico(string $modelClass, string $etiquetaArticulo, string $column = 'nombre', bool $ignorarRecord = true): \Closure
    {
        return function (?Model $record = null) use ($modelClass, $etiquetaArticulo, $column, $ignorarRecord): \Closure {
            return function (string $attribute, $value, \Closure $fail) use ($record, $modelClass, $etiquetaArticulo, $column, $ignorarRecord): void {
                $ignoreId = ($ignorarRecord && $record instanceof $modelClass) ? $record->getKey() : null;
                if ($error = self::validarCatalogoUnico($modelClass, $column, is_scalar($value) ? (string) $value : null, $etiquetaArticulo, $ignoreId)) {
                    $fail($error);
                }
            };
        };
    }

    public static function validarReceptorUnico(?string $nombre, ?string $apellidoPaterno = null, ?string $apellidoMaterno = null, int|string|null $ignoreId = null): ?string
    {
        if (self::normalizar($nombre) === '') {
            return null;
        }

        $analisis = self::analizarReceptor($nombre, $apellidoPaterno, $apellidoMaterno, $ignoreId);

        return $analisis['accion'] === self::ACCION_BLOQUEAR ? $analisis['mensaje'] : null;
    }

    public static function validarRfcProveedor(?string $rfc, int|string|null $ignoreId = null): ?string
    {
        $clean = strtoupper(trim((string) $rfc));
        $needle = self::normalizarRfc($clean);
        if ($needle === '') {
            return null;
        }

        $query = Proveedor::withTrashed()->whereNotNull('rfc');
        if ($ignoreId !== null && $ignoreId !== '') {
            $query->where('id_proveedor', '!=', $ignoreId);
        }

        foreach ($query->get(['id_proveedor', 'rfc']) as $row) {
            if (self::normalizarRfc((string) $row->rfc) === $needle) {
                return "Ya existe un proveedor con el RFC '{$clean}'.";
            }
        }

        return null;
    }

    public static function reglaRfcProveedor(bool $ignorarRecord = true): \Closure
    {
        return function (?Model $record = null) use ($ignorarRecord): \Closure {
            return function (string $attribute, $value, \Closure $fail) use ($record, $ignorarRecord): void {
                $ignoreId = ($ignorarRecord && $record instanceof Proveedor) ? $record->getKey() : null;
                if ($error = self::validarRfcProveedor(is_scalar($value) ? (string) $value : null, $ignoreId)) {
                    $fail($error);
                }
            };
        };
    }

    public static function reglaReceptorUnico(): \Closure
    {
        return function (Forms\Get $get, ?Model $record = null): \Closure {
            return function (string $attribute, $value, \Closure $fail) use ($get, $record): void {
                $ignoreId = $record instanceof Receptor ? $record->getKey() : null;
                $error = self::validarReceptorUnico(
                    is_scalar($value) ? (string) $value : null,
                    is_scalar($get('apellido_paterno')) ? (string) $get('apellido_paterno') : null,
                    is_scalar($get('apellido_materno')) ? (string) $get('apellido_materno') : null,
                    $ignoreId,
                );

                if ($error !== null) {
                    $fail($error);
                }
            };
        };
    }
}
