<?php

namespace App\Support\Validation;

use Illuminate\Support\Str;

/**
 * Normalización de texto/RFC y detección de abreviaciones, siglas y prefijos en español (COD-02).
 */
class TextNormalizer
{
    /** @var array<int, string> */
    private const STOPWORDS_ES = [
        'de', 'del', 'la', 'las', 'el', 'los', 'en', 'y', 'e', 'o', 'u', 'a', 'al', 'para', 'por', 'con',
    ];

    public static function normalizar(?string $valor): string
    {
        $raw = trim((string) $valor);
        if ($raw === '') {
            return '';
        }

        $sinAcentos = Str::ascii($raw, 'es');
        $lower = mb_strtolower($sinAcentos, 'UTF-8');
        $sinPuntos = str_replace('.', '', $lower);
        $colapsado = (string) preg_replace('/\s+/', ' ', $sinPuntos);

        return trim($colapsado);
    }

    public static function normalizarRfc(?string $rfc): string
    {
        $clean = trim((string) $rfc);
        if ($clean === '') {
            return '';
        }

        return strtoupper((string) preg_replace('/[\s\-]+/', '', $clean));
    }

    public static function esSubsecuenciaAbreviada(string $sub, string $target): bool
    {
        $lenSub = strlen($sub);
        $lenTarget = strlen($target);

        if ($lenSub < 3 || $lenSub >= $lenTarget || $sub[0] !== $target[0]) {
            return false;
        }

        $pos = 0;
        for ($i = 0; $i < $lenSub; $i++) {
            $found = strpos($target, $sub[$i], $pos);
            if ($found === false) {
                return false;
            }
            $pos = $found + 1;
        }

        return true;
    }

    /** @return array<int, string> */
    public static function extraerIniciales(string $normalizado): array
    {
        $palabras = array_values(array_filter(
            preg_split('/[\s\-_\/]+/', $normalizado) ?: [],
            fn (string $p): bool => $p !== ''
        ));

        if (count($palabras) < 2) {
            return [];
        }

        $todas = '';
        $sinStop = '';
        foreach ($palabras as $p) {
            $letra = substr($p, 0, 1);
            $todas .= $letra;
            if (! in_array($p, self::STOPWORDS_ES, true)) {
                $sinStop .= $letra;
            }
        }

        return array_values(array_unique(array_filter([$todas, $sinStop], fn (string $s): bool => strlen($s) >= 2)));
    }

    public static function detectarAbreviacion(string $input, string $existente): ?string
    {
        $in = self::normalizar($input);
        $ex = self::normalizar($existente);

        if ($in === '' || $ex === '' || $in === $ex) {
            return null;
        }

        $lenIn = strlen($in);
        $lenEx = strlen($ex);

        if ($lenIn >= 2 && ! str_contains($in, ' ')) {
            if (in_array($in, self::extraerIniciales($ex), true)) {
                return 'iniciales';
            }
        }

        if ($lenIn < 3) {
            return null;
        }

        if (str_starts_with($ex, $in) && ($lenEx - $lenIn) >= 2 && ($lenIn / $lenEx) >= 0.5) {
            return 'prefijo';
        }

        if (str_contains($ex, $in) && $lenIn >= 4) {
            return 'contencion';
        }

        $palabrasExistente = array_values(array_filter(
            preg_split('/[\s\-_\/]+/', $ex) ?: [],
            fn (string $p): bool => strlen($p) >= 3 && ! in_array($p, self::STOPWORDS_ES, true)
        ));

        foreach ($palabrasExistente as $palabra) {
            if (str_starts_with($palabra, $in) && ($lenIn / strlen($palabra)) >= 0.5) {
                return 'prefijo';
            }

            if (! str_contains($in, ' ') && self::esSubsecuenciaAbreviada($in, $palabra)) {
                return 'abreviacion';
            }

            if (! str_contains($in, ' ') && $lenIn >= 5 && strlen($palabra) >= 5) {
                $ratio = similar_text($in, $palabra) / max($lenIn, strlen($palabra));
                if ($ratio >= 0.65 && substr($in, 0, 3) === substr($palabra, 0, 3)) {
                    return 'similitud_token';
                }
            }
        }

        return null;
    }
}
