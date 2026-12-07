<?php

namespace App\Support\Validation;

use App\Models\Receptor;
use App\Support\SigemUniqueValidator;

/**
 * Análisis especial de duplicados y similitud de personas para el catálogo Receptor (COD-02).
 */
class ReceptorSimilarityAnalyzer
{
    /**
     * @return array{accion: string, nivel: int|string, mensaje: ?string, titulo: ?string, coincidencias: array<int, array{id: int|string, nombre: string, tipo: string}>}
     */
    public static function analizar(
        ?string $nombre,
        ?string $apellidoPaterno = null,
        ?string $apellidoMaterno = null,
        int|string|null $ignoreId = null,
    ): array {
        $n = TextNormalizer::normalizar($nombre);
        $ap = TextNormalizer::normalizar($apellidoPaterno);
        $am = TextNormalizer::normalizar($apellidoMaterno);

        $completo = trim(implode(' ', array_filter([$n, $ap, $am], fn (string $p): bool => $p !== '')));
        if ($completo === '') {
            return self::permitir();
        }

        $nombreCompletoDisplay = trim(implode(' ', array_filter([
            trim((string) $nombre),
            trim((string) $apellidoPaterno),
            trim((string) $apellidoMaterno),
        ], fn (string $p): bool => $p !== '')));

        $query = Receptor::withTrashed();
        if ($ignoreId !== null && $ignoreId !== '') {
            $query->where('id_receptor', '!=', $ignoreId);
        }

        $existentes = $query->get(['id_receptor', 'nombre', 'apellido_paterno', 'apellido_materno']);

        foreach ($existentes as $e) {
            $en = TextNormalizer::normalizar($e->nombre);
            $eap = TextNormalizer::normalizar($e->apellido_paterno);
            $eam = TextNormalizer::normalizar($e->apellido_materno);
            $eCompleto = trim(implode(' ', array_filter([$en, $eap, $eam], fn (string $p): bool => $p !== '')));

            if ($eCompleto !== '' && $completo === $eCompleto) {
                return [
                    'accion' => SigemUniqueValidator::ACCION_BLOQUEAR,
                    'nivel' => 1,
                    'titulo' => 'Receptor duplicado',
                    'mensaje' => "Ya existe un receptor con el nombre '{$nombreCompletoDisplay}'",
                    'coincidencias' => [
                        ['id' => $e->id_receptor, 'nombre' => $e->nombre_completo, 'tipo' => 'exacto'],
                    ],
                ];
            }
        }

        $advertencias = [];

        foreach ($existentes as $e) {
            $en = TextNormalizer::normalizar($e->nombre);
            $eap = TextNormalizer::normalizar($e->apellido_paterno);
            $eam = TextNormalizer::normalizar($e->apellido_materno);
            $eCompleto = trim(implode(' ', array_filter([$en, $eap, $eam], fn (string $p): bool => $p !== '')));
            if ($eCompleto === '') {
                continue;
            }

            if (strlen($completo) <= 255 && strlen($eCompleto) <= 255 && levenshtein($completo, $eCompleto) <= 2) {
                $advertencias[] = [
                    'id' => $e->id_receptor,
                    'nombre' => $e->nombre_completo,
                    'tipo' => 'levenshtein',
                    'nivel' => 2,
                    'titulo' => "¿Quisiste decir \"{$e->nombre_completo}\"?",
                    'mensaje' => "Ya existe un receptor con nombre muy similar: \"{$e->nombre_completo}\" (ID: #{$e->id_receptor}).",
                ];
                continue;
            }

            $inicialIn = $n !== '' ? substr($n, 0, 1) : '';
            $inicialEx = $en !== '' ? substr($en, 0, 1) : '';
            $esAbrevNombre = $n !== '' && $en !== '' && $n !== $en && $inicialIn === $inicialEx && (
                strlen($n) === 1
                || strlen($en) === 1
                || str_starts_with($en, $n)
                || str_starts_with($n, $en)
            );
            if ($esAbrevNombre && $ap !== '' && $ap === $eap && ($am === $eam || $am === '' || $eam === '')) {
                $advertencias[] = [
                    'id' => $e->id_receptor,
                    'nombre' => $e->nombre_completo,
                    'tipo' => 'abreviacion_nombre',
                    'nivel' => '4b',
                    'titulo' => "¿Es \"{$e->nombre_completo}\"?",
                    'mensaje' => "Detectamos una posible abreviación de nombre para \"{$e->nombre_completo}\" (ID: #{$e->id_receptor}).",
                ];
                continue;
            }

            $mismosDosApellidos = $ap !== '' && $am !== '' && $ap === $eap && $am === $eam;
            if ($mismosDosApellidos && ($n === '' || $en === '')) {
                $advertencias[] = [
                    'id' => $e->id_receptor,
                    'nombre' => $e->nombre_completo,
                    'tipo' => 'falta_nombre',
                    'nivel' => '4a',
                    'titulo' => "¿Es la misma persona que \"{$e->nombre_completo}\"?",
                    'mensaje' => "Los apellidos coinciden exactamente con \"{$e->nombre_completo}\" (ID: #{$e->id_receptor}).",
                ];
                continue;
            }

            if ($n !== '' && $ap !== '' && $n === $en && $ap === $eap && ($am === '' || $eam === '')) {
                $advertencias[] = [
                    'id' => $e->id_receptor,
                    'nombre' => $e->nombre_completo,
                    'tipo' => 'nombre_incompleto',
                    'nivel' => '4a',
                    'titulo' => "¿Es la misma persona que \"{$e->nombre_completo}\"?",
                    'mensaje' => "El nombre y apellido paterno coinciden con \"{$e->nombre_completo}\" (ID: #{$e->id_receptor}).",
                ];
                continue;
            }
        }

        if (! empty($advertencias)) {
            $primero = $advertencias[0];

            return [
                'accion' => SigemUniqueValidator::ACCION_ADVERTIR,
                'nivel' => $primero['nivel'],
                'titulo' => $primero['titulo'],
                'mensaje' => $primero['mensaje'],
                'coincidencias' => array_map(
                    fn (array $a): array => ['id' => $a['id'], 'nombre' => $a['nombre'], 'tipo' => $a['tipo']],
                    array_slice($advertencias, 0, 5)
                ),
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
