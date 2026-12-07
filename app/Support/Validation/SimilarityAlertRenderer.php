<?php

namespace App\Support\Validation;

use App\Support\SigemUniqueValidator;
use Illuminate\Support\HtmlString;

/**
 * Renderiza banners HTML de advertencia/sugerencia/bloqueo de duplicados en formularios Filament (COD-02).
 */
class SimilarityAlertRenderer
{
    public static function render(array $analisis): HtmlString
    {
        $accion = $analisis['accion'] ?? SigemUniqueValidator::ACCION_PERMITIR;

        if ($accion === SigemUniqueValidator::ACCION_BLOQUEAR) {
            $mensaje = e((string) ($analisis['mensaje'] ?? 'Este registro ya existe en el sistema.'));

            return new HtmlString(
                '<div class="sigem-duplicate-warning sigem-validation-error" role="alert">'
                . '<span>' . $mensaje . '</span>'
                . '</div>'
            );
        }

        if (! in_array($accion, [SigemUniqueValidator::ACCION_ADVERTIR, SigemUniqueValidator::ACCION_SUGERIR], true)) {
            return new HtmlString('');
        }

        $esSugerencia = $accion === SigemUniqueValidator::ACCION_SUGERIR;
        $clase = $esSugerencia ? 'is-suggest' : 'is-warn';
        $icono = $esSugerencia ? '💡' : '⚠️';
        $titulo = e((string) ($analisis['titulo'] ?? 'Registro similar detectado'));
        $mensaje = e((string) ($analisis['mensaje'] ?? ''));

        $itemsHtml = '';
        foreach (($analisis['coincidencias'] ?? []) as $item) {
            $nom = e((string) ($item['nombre'] ?? ''));
            $meta = isset($item['codigo'])
                ? e((string) $item['codigo'])
                : ('ID: #' . e((string) ($item['id'] ?? '')));
            $itemsHtml .= '<li class="sigem-sim-item"><strong>' . $nom . '</strong> <span>(' . $meta . ')</span></li>';
        }

        return new HtmlString(
            '<div class="sigem-sim-alert ' . $clase . '" role="status">'
            . '<div class="sigem-sim-head">'
            . '<span class="sigem-sim-ico">' . $icono . '</span>'
            . '<strong class="sigem-sim-title">' . $titulo . '</strong>'
            . '</div>'
            . ($mensaje !== '' ? '<p class="sigem-sim-msg">' . $mensaje . '</p>' : '')
            . ($itemsHtml !== '' ? '<ul class="sigem-sim-list">' . $itemsHtml . '</ul>' : '')
            . '<div class="sigem-sim-foot">Puedes corregir el texto o continuar con <strong>Guardar</strong> de todas formas si es un registro distinto.</div>'
            . '</div>'
        );
    }
}
