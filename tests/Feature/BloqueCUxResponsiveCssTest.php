<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class BloqueCUxResponsiveCssTest extends TestCase
{
    public function test_c1_hamburger_visible_y_drawer_activo_en_tablet_hasta_1023px(): void
    {
        $responsiveScss = File::get(public_path('css/scss/_responsive.scss'));
        $sidebarScss = File::get(public_path('css/scss/_sidebar.scss'));
        $compiledCss = File::get(public_path('css/sigem-theme.css'));

        // Hamburguesa visible en max-width: 1023px (tablet + móvil)
        $this->assertMatchesRegularExpression(
            '/@media\s*\(max-width:\s*1023px\)\s*\{[^}]*\.sigem-hamburger\s*\{[^}]*display:\s*inline-flex/s',
            $responsiveScss
        );
        $this->assertMatchesRegularExpression(
            '/@media\s*\(max-width:\s*1023px\)\s*\{\.sigem-hamburger\{display:inline-flex\s*!important/',
            $compiledCss
        );

        // Drawer configurado explícitamente para tablet (768px–1023px) con ancho 280px y z-index 1000
        $this->assertMatchesRegularExpression(
            '/@media\s*\(min-width:\s*768px\)\s*and\s*\(max-width:\s*1023px\)\s*\{.*?width:\s*280px.*?z-index:\s*1000/s',
            $sidebarScss
        );
        $this->assertMatchesRegularExpression(
            '/@media\s*\(min-width:\s*768px\)\s*and\s*\(max-width:\s*1023px\)/',
            $compiledCss
        );
    }

    public function test_c2_login_auth_permite_scroll_y_panel_mantiene_overflow_hidden(): void
    {
        $overridesScss = File::get(public_path('css/scss/_filament-overrides.scss'));
        $compiledCss = File::get(public_path('css/sigem-theme.css'));

        // No debe existir bloqueo global sin scope html, body { overflow: hidden }
        $this->assertDoesNotMatchRegularExpression(
            '/(^|\n)\s*html,\s*\n?\s*body\s*\{\s*overflow:\s*hidden/s',
            $overridesScss
        );

        // Panel mantiene overflow: hidden solo cuando existe .fi-main
        $this->assertStringContainsString('html:has(.fi-main)', $overridesScss);
        $this->assertStringContainsString('body:has(.fi-main)', $overridesScss);
        $this->assertMatchesRegularExpression(
            '/html:has\(\.fi-main\),body:has\(\.fi-main\)\{overflow:hidden\s*!important\}/',
            $compiledCss
        );

        // Páginas de autenticación (Login, recuperar contraseña) permiten scroll vertical
        $this->assertStringContainsString('html:has(.fi-simple-layout)', $overridesScss);
        $this->assertStringContainsString('html:has(.fi-auth)', $overridesScss);
        $this->assertStringContainsString('body.auth-page', $overridesScss);
        $this->assertMatchesRegularExpression('/overflow-y:auto\s*!important/', $compiledCss);
    }

    public function test_c3_fi_main_compensa_altura_topbar_de_50px(): void
    {
        $overridesScss = File::get(public_path('css/scss/_filament-overrides.scss'));
        $compiledCss = File::get(public_path('css/sigem-theme.css'));

        $this->assertStringContainsString('height: calc(100vh - 50px)', $overridesScss);
        $this->assertDoesNotMatchRegularExpression('/\.fi-main\s*\{[^}]*height:\s*100vh/s', $overridesScss);
        $this->assertMatchesRegularExpression('/\.fi-main\{height:calc\(100vh - 50px\)\s*!important/', $compiledCss);
    }

    public function test_c4_min_width_1250px_solo_en_desktop_y_sin_rotatex_en_tablas(): void
    {
        $responsiveScss = File::get(public_path('css/scss/_responsive.scss'));
        $compiledCss = File::get(public_path('css/sigem-theme.css'));

        // min-width: 1250px encapsulado en @media (min-width: 1025px)
        $this->assertMatchesRegularExpression(
            '/@media\s*\(min-width:\s*1025px\)\s*\{[^}]*\.fi-ta-table:has\(th:nth-child\(9\)\)\s*\{[^}]*min-width:\s*1250px/s',
            $responsiveScss
        );
        $this->assertMatchesRegularExpression('/@media\s*\(min-width:\s*1025px\)\{/', $compiledCss);
        $this->assertDoesNotMatchRegularExpression('/min-width:\s*1250px\s*!important/', $compiledCss);

        // Tablet/móvil (<= 1024px) tiene overflow-x: auto y min-width: 800px
        $this->assertMatchesRegularExpression(
            '/@media\s*\(max-width:\s*1024px\)\s*\{.*?overflow-x:\s*auto.*?min-width:\s*800px/s',
            $responsiveScss
        );

        // Sin transform: rotateX(180deg) que rompe popovers/stacking context
        $this->assertStringNotContainsString('rotateX(180deg)', $responsiveScss);
        $this->assertStringNotContainsString('rotateX(180deg)', $compiledCss);
    }

    public function test_c5_slide_over_botones_catalogo_user_card_y_selectores_tabla_scoped(): void
    {
        $responsiveScss = File::get(public_path('css/scss/_responsive.scss'));
        $overridesScss = File::get(public_path('css/scss/_filament-overrides.scss'));
        $tablesScss = File::get(public_path('css/scss/_tables-overrides.scss'));

        // C5a: tabs compactas de slide-over solo en >= 768px (no pisan padding móvil)
        $this->assertMatchesRegularExpression(
            '/@media\s*\(min-width:\s*768px\)\s*\{.*?\.fi-modal-slide-over-window\s+\.fi-tabs-item.*?padding:\s*5px\s+0\.55rem/s',
            $responsiveScss
        );

        // C5b: botones de catálogo .sigem-cat-btn excluidos de 36px y consistentes en 44px
        $this->assertStringContainsString(':not(.sigem-cat-btn)', $responsiveScss);
        $this->assertMatchesRegularExpression('/\.sigem-cat-btn\s*\{[^}]*min-height:\s*44px/s', $responsiveScss);

        // C5c: .sigem-user-card 64px solo en desktop (>= 1024px), 100% en drawer
        $this->assertMatchesRegularExpression(
            '/@media\s*\(min-width:\s*1024px\)\s*\{\s*\.sigem-user-card\s*\{\s*max-width:\s*64px/s',
            $overridesScss
        );
        $this->assertStringContainsString('max-width: 200px !important;', $responsiveScss);

        // C5d: selectores nth-child(3) y nth-child(6) en _tables-overrides scoped a tablas de inventario
        $this->assertStringContainsString('.sigem-table-inventario tbody td:nth-child(3)', $tablesScss);
        $this->assertStringContainsString('.sigem-table-inventario tbody td:nth-child(6)', $tablesScss);
        $this->assertDoesNotMatchRegularExpression('/^\.fi-ta-table\s+tbody\s+td:nth-child\(3\)/m', $tablesScss);
        $this->assertDoesNotMatchRegularExpression('/^\.fi-ta-table\s+tbody\s+td:nth-child\(6\)/m', $tablesScss);
    }
}
