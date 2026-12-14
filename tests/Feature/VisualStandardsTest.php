<?php

namespace Tests\Feature;

use App\Filament\Resources\MantenimientoResource\Actions\MantenimientoAcciones;
use App\Filament\Resources\SolicitudResource\Actions\SolicitudAcciones;
use Tests\TestCase;

class VisualStandardsTest extends TestCase
{
    // =========================================================================
    // GRUPO 1: PARPADEO EN SLIDE-OVERS (Bloque 1)
    // =========================================================================

    public function test_modals_scss_overlay_selector_no_depende_de_fi_modal_open(): void
    {
        $scss = file_get_contents(public_path('css/scss/_modals.scss'));
        $this->assertNotFalse($scss);

        $this->assertStringContainsString(
            '.fi-modal:has(.fi-modal-slide-over-window) .fi-modal-close-overlay',
            $scss
        );
        $this->assertStringNotContainsString(
            '.fi-modal.fi-modal-open:has(.fi-modal-slide-over-window) .fi-modal-close-overlay',
            $scss
        );
    }

    public function test_modals_scss_transiciones_sincronizadas_a_300ms(): void
    {
        $scss = file_get_contents(public_path('css/scss/_modals.scss'));
        $this->assertNotFalse($scss);

        $this->assertStringContainsString('transition: width .3s cubic-bezier(.4, 0, .2, 1)', $scss);
        $this->assertStringNotContainsString('transition: width .25s', $scss);
    }

    public function test_side_panel_blade_usa_x_transition_y_tables_scss_sin_doble_transicion(): void
    {
        $blade = file_get_contents(resource_path('views/components/dashboard/side-panel.blade.php'));
        $this->assertNotFalse($blade);

        $this->assertStringContainsString('x-transition:enter="transition ease-out duration-200"', $blade);
        $this->assertStringContainsString('x-transition:leave="transition ease-in duration-150"', $blade);

        $tablesScss = file_get_contents(public_path('css/scss/_tables.scss'));
        $this->assertNotFalse($tablesScss);
        $this->assertStringContainsString('transition: none;', $tablesScss);
        $this->assertStringContainsString('animation: sigemSlideInRight 0.2s', $tablesScss);
    }

    // =========================================================================
    // GRUPO 2: ICONOS DE FILA 100% HEROICONS (Bloque 2)
    // =========================================================================

    public function test_badges_btns_scss_sin_emojis_via_before(): void
    {
        $scss = file_get_contents(public_path('css/scss/_badges-btns.scss'));
        $this->assertNotFalse($scss);

        foreach (['content: "🏁"', 'content: "✅"', 'content: "❌"', 'content: "👁"', 'content: "✏️"', 'content: "🗑️"'] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $scss);
        }

        $this->assertStringContainsString('.sigem-icon-btn', $scss);
    }

    public function test_filament_overrides_scss_sin_emojis_via_before(): void
    {
        $scss = file_get_contents(public_path('css/scss/_filament-overrides.scss'));
        $this->assertNotFalse($scss);

        foreach (['content: "👁"', 'content: "✏️"', 'content: "🗑️"', 'content: "🚫"'] as $prohibido) {
            $this->assertStringNotContainsString($prohibido, $scss);
        }
    }

    public function test_iconos_de_fila_unificados_a_32x32px_y_svg_16px(): void
    {
        $forms = file_get_contents(public_path('css/scss/_forms.scss'));
        $tablesOv = file_get_contents(public_path('css/scss/_tables-overrides.scss'));
        $theme = file_get_contents(public_path('css/scss/_theme-global.scss'));

        $this->assertNotFalse($forms);
        $this->assertNotFalse($tablesOv);
        $this->assertNotFalse($theme);

        $this->assertStringContainsString('width: var(--sig-btn-h-sm, 32px)', $forms);
        $this->assertStringContainsString('width: var(--sig-btn-h-sm, 32px)', $tablesOv);
        $this->assertStringContainsString('width: var(--sig-btn-h-sm, 32px)', $theme);
        $this->assertStringNotContainsString('width: 26px', $tablesOv);
    }

    public function test_pdf_actions_blade_usa_svg_en_lugar_de_emojis(): void
    {
        $blade = file_get_contents(resource_path('views/components/reportes/pdf-actions.blade.php'));
        $this->assertNotFalse($blade);

        $this->assertStringContainsString('<svg', $blade);
        $this->assertStringContainsString('sigem-icon-btn', $blade);
        $this->assertStringNotContainsString('>📄<', $blade);
        $this->assertStringNotContainsString('>⬇<', $blade);
    }

    // =========================================================================
    // GRUPO 3: JERARQUÍA, COLORES Y LABELS SIN SÍMBOLOS DUPLICADOS (Bloque 3)
    // =========================================================================

    public function test_confirmar_baja_usa_color_danger_rojo(): void
    {
        $src = file_get_contents(app_path('Filament/Concerns/ConAccionesDashboard.php'));
        $this->assertNotFalse($src);

        $pos = strpos($src, 'function construirBajaAction');
        $this->assertNotFalse($pos);
        $bloque = substr($src, $pos, 900);

        $this->assertStringContainsString("->color('danger')", $bloque);
        $this->assertStringContainsString("->icon('heroicon-m-exclamation-triangle')", $bloque);
    }

    public function test_solicitud_y_mantenimiento_usan_colores_consistentes(): void
    {
        $solAutorizar = SolicitudAcciones::autorizarAction();
        $solCompletar = SolicitudAcciones::completarAction();
        $solRechazar = SolicitudAcciones::rechazarAction();

        $mantAutorizar = MantenimientoAcciones::autorizarAction();
        $mantCompletar = MantenimientoAcciones::completarAction();
        $mantCancelar = MantenimientoAcciones::cancelarAction();

        // Autorizar = primary (azul) en ambos módulos
        $this->assertSame('primary', $solAutorizar->getColor());
        $this->assertSame('primary', $mantAutorizar->getColor());

        // Completar = success (verde) en ambos módulos
        $this->assertSame('success', $solCompletar->getColor());
        $this->assertSame('success', $mantCompletar->getColor());

        // Rechazar / Cancelar = danger (rojo) en ambos módulos
        $this->assertSame('danger', $solRechazar->getColor());
        $this->assertSame('danger', $mantCancelar->getColor());
    }

    public function test_labels_de_acciones_no_tienen_simbolos_duplicados(): void
    {
        $archivos = [
            app_path('Filament/Resources/MantenimientoResource/Actions/MantenimientoAcciones.php'),
            app_path('Filament/Resources/SolicitudResource/Actions/SolicitudAcciones.php'),
            app_path('Filament/Resources/InventarioResource/Actions/VerDetalleAction.php'),
        ];

        foreach ($archivos as $path) {
            $src = file_get_contents($path);
            $this->assertNotFalse($src);

            foreach (["->label('✓ ", "->label('✕ ", "->label('📄 "] as $duplicado) {
                $this->assertStringNotContainsString($duplicado, $src, "Label con símbolo duplicado en {$path}");
            }
        }
    }

    public function test_botones_pdf_en_footer_son_secundarios_gray(): void
    {
        $pdfsMant = MantenimientoAcciones::getAccionesPdfMantenimiento(true);
        $pdfsSol = SolicitudAcciones::getAccionesPdfSolicitud(true);

        foreach (array_merge($pdfsMant, $pdfsSol) as $action) {
            $this->assertSame('gray', $action->getColor());
        }
    }

    // =========================================================================
    // GRUPO 4: TOKENS CSS Y LIMPIEZA DE INLINE STYLES (Bloque 4)
    // =========================================================================

    public function test_tokens_scss_tiene_tokens_de_botones_y_colores(): void
    {
        $tokens = file_get_contents(public_path('css/scss/_tokens.scss'));
        $this->assertNotFalse($tokens);

        foreach ([
            '--sig-success:',
            '--sig-danger:',
            '--sig-btn-radius:',
            '--sig-btn-h-sm:',
            '--sig-btn-h-md:',
            '--sig-btn-h-lg:',
            '--sig-icon-sm:',
        ] as $token) {
            $this->assertStringContainsString($token, $tokens);
        }
    }

    public function test_sin_inline_styles_de_color_en_botones_quitar_filtros(): void
    {
        $vistas = [
            resource_path('views/components/configuracion/config-bitacora.blade.php'),
            resource_path('views/components/configuracion/config-catalogos.blade.php'),
            resource_path('views/components/configuracion/config-papelera.blade.php'),
            resource_path('views/components/dashboard/table-filas.blade.php'),
            resource_path('views/components/reportes/filtros.blade.php'),
            resource_path('views/components/reportes/tab-formatos.blade.php'),
            resource_path('views/components/reportes/tab-principales.blade.php'),
            resource_path('views/filament/servicio-social/pages/catalogos.blade.php'),
        ];

        foreach ($vistas as $path) {
            $blade = file_get_contents($path);
            $this->assertNotFalse($blade);
            $this->assertStringNotContainsString('border-color: #fca5a5', $blade, "Inline style residual en {$path}");
            $this->assertStringContainsString('sigem-btn--danger-ghost', $blade, "Falta clase estándar en {$path}");
        }
    }

    public function test_sin_inline_styles_ni_emojis_en_botones_de_papelera_y_header_ss(): void
    {
        $papelera = file_get_contents(resource_path('views/components/configuracion/config-papelera.blade.php'));
        $this->assertNotFalse($papelera);
        $this->assertStringContainsString('sigem-icon-btn sigem-icon-btn--view', $papelera);
        $this->assertStringContainsString('sigem-icon-btn sigem-icon-btn--danger', $papelera);
        $this->assertStringNotContainsString('border-radius: 7px', $papelera);

        $header = file_get_contents(resource_path('views/components/dashboard/header.blade.php'));
        $this->assertNotFalse($header);
        $this->assertStringContainsString('sigem-btn sigem-btn--primary sigem-btn--md', $header);
        $this->assertStringContainsString('sigem-btn sigem-btn--neutral sigem-btn--md', $header);
        $this->assertStringNotContainsString('🔧 Reportar mantenimiento', $header);

        $sideBaja = file_get_contents(resource_path('views/components/dashboard/side-panel-baja.blade.php'));
        $this->assertNotFalse($sideBaja);
        $this->assertStringContainsString('sigem-btn sigem-btn--danger sigem-btn--md', $sideBaja);
        $this->assertStringNotContainsString('background: #dc2626', $sideBaja);
    }

    // =========================================================================
    // GRUPO 5: ICONOS CON COLOR SEMÁNTICO SIEMPRE VISIBLE + FOOTER 1 LÍNEA
    // =========================================================================

    public function test_iconos_tabla_ver_editar_tienen_color_azul_siempre_visible(): void
    {
        $scss = file_get_contents(public_path('css/scss/_badges-btns.scss'));
        $this->assertNotFalse($scss);

        $this->assertStringContainsString('color: #2563eb !important;', $scss);
        $this->assertStringContainsString('background: #eff6ff !important;', $scss);
        $this->assertStringContainsString('border: 1px solid #bfdbfe !important;', $scss);
    }

    public function test_iconos_tabla_autorizar_completar_tienen_color_verde_siempre_visible(): void
    {
        $scss = file_get_contents(public_path('css/scss/_badges-btns.scss'));
        $this->assertNotFalse($scss);

        $this->assertStringContainsString('color: #059669 !important;', $scss);
        $this->assertStringContainsString('background: #ecfdf5 !important;', $scss);
        $this->assertStringContainsString('border-color: #a7f3d0 !important;', $scss);
    }

    public function test_iconos_tabla_rechazar_cancelar_eliminar_tienen_color_rojo_siempre_visible(): void
    {
        $scss = file_get_contents(public_path('css/scss/_badges-btns.scss'));
        $this->assertNotFalse($scss);

        $this->assertStringContainsString('color: #dc2626 !important;', $scss);
        $this->assertStringContainsString('background: #fef2f2 !important;', $scss);
        $this->assertStringContainsString('border-color: #fecaca !important;', $scss);
    }

    public function test_iconos_tabla_tienen_fondo_claro_sin_override_transparente_u_oscuro(): void
    {
        $overrides = file_get_contents(public_path('css/scss/_filament-overrides.scss'));
        $tablesOv = file_get_contents(public_path('css/scss/_tables-overrides.scss'));
        $filas = file_get_contents(resource_path('views/components/dashboard/table-filas.blade.php'));

        $this->assertNotFalse($overrides);
        $this->assertNotFalse($tablesOv);
        $this->assertNotFalse($filas);

        $this->assertStringNotContainsString('tbody td.fi-ta-actions-cell :is(button, a)', $overrides);
        $this->assertStringNotContainsString('background: #334155', $tablesOv);
        $this->assertStringContainsString('sigem-icon-btn--view', $filas);
        $this->assertStringContainsString('sigem-icon-btn--edit', $filas);
        $this->assertStringContainsString('sigem-icon-btn--danger', $filas);
    }

    public function test_footer_de_modales_usa_flex_wrap_nowrap_en_desktop(): void
    {
        $forms = file_get_contents(public_path('css/scss/_forms.scss'));
        $modals = file_get_contents(public_path('css/scss/_modals.scss'));

        $this->assertNotFalse($forms);
        $this->assertNotFalse($modals);

        $this->assertStringContainsString('flex-wrap: nowrap !important;', $forms);
        $this->assertStringContainsString('flex-wrap: nowrap !important;', $modals);
        $this->assertStringContainsString('@media (max-width: 768px)', $forms);
    }

    public function test_footer_de_slide_over_mantiene_orden_peligro_pdf_cerrar_primario_en_una_linea(): void
    {
        $forms = file_get_contents(public_path('css/scss/_forms.scss'));
        $this->assertNotFalse($forms);

        $this->assertStringContainsString('.fi-btn-color-danger:not([type="submit"])', $forms);
        $this->assertStringContainsString('.sigem-pdf-btn', $forms);
        $this->assertStringContainsString('button.fi-btn-color-gray:not(.sigem-pdf-btn)', $forms);
        $this->assertStringContainsString('white-space: nowrap !important;', $forms);
    }

    public function test_badges_btns_scss_no_fuerza_display_block_en_spinners_de_loading(): void
    {
        $badges = file_get_contents(public_path('css/scss/_badges-btns.scss'));
        $tablesOv = file_get_contents(public_path('css/scss/_tables-overrides.scss'));

        $this->assertNotFalse($badges);
        $this->assertNotFalse($tablesOv);

        $this->assertStringContainsString('svg:not(.animate-spin)', $badges);
        $this->assertStringNotContainsString(
            "color: currentColor !important;\n    display: block !important;",
            str_replace("\r\n", "\n", $badges)
        );
        $this->assertStringContainsString('.fi-ta-header-toolbar .fi-icon-btn svg:not(.animate-spin)', $tablesOv);
    }

    // =========================================================================
    // GRUPO 6: OVERFLOW EN COLUMNA ACCIONES Y ESTÁNDAR DE BOTONES "NUEVO"
    // =========================================================================

    public function test_columna_acciones_de_tablas_no_desborda_contenido(): void
    {
        $tablesOv = file_get_contents(public_path('css/scss/_tables-overrides.scss'));
        $this->assertNotFalse($tablesOv);

        $this->assertStringNotContainsString('max-width: 180px !important;', $tablesOv);
        $this->assertStringNotContainsString('width: 148px !important;', $tablesOv);
        $this->assertStringContainsString('width: 1% !important;', $tablesOv);
        $this->assertStringContainsString('max-width: none !important;', $tablesOv);
        $this->assertStringContainsString('width: max-content !important;', $tablesOv);
    }

    public function test_botones_nuevo_solicitud_y_mantenimiento_usan_estandar_sigem_btn(): void
    {
        $solicitudes = file_get_contents(app_path('Filament/Resources/SolicitudResource/Pages/ListSolicituds.php'));
        $mantenimientos = file_get_contents(app_path('Filament/Resources/MantenimientoResource/Pages/ListMantenimientos.php'));

        $this->assertNotFalse($solicitudes);
        $this->assertNotFalse($mantenimientos);

        foreach ([$solicitudes, $mantenimientos] as $src) {
            $this->assertStringContainsString("->icon('heroicon-m-plus')", $src);
            $this->assertStringContainsString("->color('primary')", $src);
            $this->assertStringContainsString('sigem-btn sigem-btn--primary sigem-btn--md', $src);
        }
    }

    public function test_iconos_de_columna_acciones_caben_en_desktop_y_envuelven_en_movil(): void
    {
        $tablesOv = file_get_contents(public_path('css/scss/_tables-overrides.scss'));
        $responsive = file_get_contents(public_path('css/scss/_responsive.scss'));

        $this->assertNotFalse($tablesOv);
        $this->assertNotFalse($responsive);

        $this->assertStringContainsString('overflow: visible !important;', $tablesOv);
        $this->assertStringContainsString('flex-wrap: wrap !important;', $responsive);
    }

    public function test_todas_las_tablas_tienen_overflow_x_controlado_y_layout_auto(): void
    {
        $tablesOv = file_get_contents(public_path('css/scss/_tables-overrides.scss'));
        $reports = file_get_contents(public_path('css/scss/_reports.scss'));

        $this->assertNotFalse($tablesOv);
        $this->assertNotFalse($reports);

        $this->assertStringContainsString('overflow-x: auto !important;', $tablesOv);
        $this->assertStringNotContainsString('table-layout: fixed !important;', $tablesOv);
        $this->assertStringContainsString('overflow-x: auto;', $reports);
    }

    public function test_botones_nuevo_y_registrar_no_tienen_emojis_ni_simbolo_unicode_mas(): void
    {
        $archivos = [
            app_path('Filament/Resources/SolicitudResource/Pages/ListSolicituds.php'),
            app_path('Filament/Resources/MantenimientoResource/Pages/ListMantenimientos.php'),
            app_path('Filament/Resources/InventarioResource/Pages/ListInventarios.php'),
            app_path('Filament/ServicioSocial/Resources/InventarioResource/Pages/ListInventarios.php'),
            app_path('Filament/Resources/UserResource/Pages/ListUsers.php'),
            resource_path('views/components/dashboard/table.blade.php'),
            resource_path('views/components/configuracion/config-catalogos.blade.php'),
        ];

        foreach ($archivos as $path) {
            $src = file_get_contents($path);
            $this->assertNotFalse($src);
            $this->assertStringNotContainsString('＋', $src, "Símbolo Unicode ＋ encontrado en {$path}");
            $this->assertStringNotContainsString('\u{FF0B}', $src, "Escape Unicode \\u{FF0B} encontrado en {$path}");
        }
    }
}
