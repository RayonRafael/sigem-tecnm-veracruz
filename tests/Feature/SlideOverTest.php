<?php

namespace Tests\Feature;

use App\Enums\RoleEnum;
use App\Models\User;
use App\Support\SubformSlideOverHelper;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SlideOverTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_panel_config_captura_modal_opened_y_modal_closed_en_fase_de_captura(): void
    {
        $source = File::get(app_path('Providers/Filament/Concerns/ConPanelConfig.php'));

        // Filament v3 despacha modal-opened y modal-closed con bubbles:false;
        // deben capturarse en fase de captura (true) sobre document para cubrir Cerrar/Cancelar y X.
        $this->assertStringContainsString("['modal-opened', 'modal-closed']", $source);
        $this->assertStringContainsString('document.addEventListener(ev, scheduleSlideOverSync, true)', $source);
        $this->assertStringContainsString("'close-modal-quietly'", $source);
        $this->assertStringContainsString("window.Livewire.hook('commit'", $source);
        $this->assertStringNotContainsString('observe(document.body', $source);
    }

    public function test_panel_config_restaura_overflow_y_padding_al_cerrar_slide_over(): void
    {
        $source = File::get(app_path('Providers/Filament/Concerns/ConPanelConfig.php'));

        $this->assertStringContainsString("document.body.classList.toggle('slide-over-open', hasSlideOver)", $source);
        $this->assertStringContainsString("document.documentElement.style.removeProperty('overflow')", $source);
        $this->assertStringContainsString("document.documentElement.style.removeProperty('padding-right')", $source);
        $this->assertStringContainsString("document.body.style.removeProperty('overflow')", $source);
        $this->assertStringContainsString("document.body.style.removeProperty('padding-right')", $source);
    }

    public function test_css_compilado_ata_ancho_slide_over_a_has_fi_modal_open_sin_clase_residual(): void
    {
        $css = File::get(public_path('css/sigem-theme.css'));

        // El ancho reducido de .fi-main y .fi-topbar depende exclusivamente de :has(.fi-modal-open ...)
        $this->assertStringContainsString('body:has(.fi-modal-open .fi-modal-slide-over-window) .fi-main', $css);
        $this->assertStringContainsString('body:has(.fi-modal-open .fi-modal-slide-over-window) .fi-topbar', $css);

        // No debe depender de una clase residual body.slide-over-open en CSS
        $this->assertStringNotContainsString('body.slide-over-open .fi-main', $css);
        $this->assertStringNotContainsString('body.slide-over-open .fi-topbar', $css);

        // Presupuesto CSS respetado (< 292 KB)
        $this->assertLessThan(292000, filesize(public_path('css/sigem-theme.css')));
    }

    public function test_subform_slide_over_helper_cierra_usando_data_fi_modal_id(): void
    {
        $placeholder = SubformSlideOverHelper::headerNav();
        $html = (string) $placeholder->getContent();

        $this->assertStringContainsString('dataset?.fiModalId', $html);
        $this->assertStringContainsString("\$dispatch('close-modal'", $html);
        $this->assertStringContainsString('.fi-modal-close-btn', $html);
    }

    public function test_panel_admin_renderiza_sincronizacion_de_cierre(): void
    {
        $admin = User::factory()->create([
            'name' => 'Admin SlideOver',
            'email' => 'admin.slideover@tecnm.edu.mx',
            'password' => Hash::make('secret123'),
            'tipo_usuario' => RoleEnum::ADMIN->value,
            'activo' => true,
        ]);
        $admin->assignRole(RoleEnum::ADMIN->value);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertSee('scheduleSlideOverSync', false)
            ->assertSee('document.addEventListener(ev, scheduleSlideOverSync, true)', false);
    }

    public function test_panel_servicio_social_renderiza_sincronizacion_de_cierre(): void
    {
        $ss = User::factory()->create([
            'name' => 'SS SlideOver',
            'email' => 'ss.slideover@tecnm.edu.mx',
            'password' => Hash::make('secret123'),
            'tipo_usuario' => RoleEnum::SERVICIO_TIPO->value,
            'activo' => true,
        ]);
        $ss->assignRole(RoleEnum::SERVICIO_SOCIAL->value);

        Filament::setCurrentPanel(Filament::getPanel('servicio-social'));
        $this->actingAs($ss)
            ->get('/servicio-social')
            ->assertOk()
            ->assertSee('scheduleSlideOverSync', false)
            ->assertSee('document.addEventListener(ev, scheduleSlideOverSync, true)', false);
    }
}
