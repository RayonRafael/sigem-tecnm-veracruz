<?php

namespace Tests\Feature;

use App\Filament\Pages\ConfiguracionPage;
use App\Models\Departamento;
use App\Models\Proveedor;
use App\Models\User;
use App\Support\SigemUniqueValidator;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FormulariosUxYDuplicadosTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AdminUserSeeder::class);

        $this->admin = User::where('email', 'admin@tecnm.edu.mx')->firstOrFail();
    }

    public function test_error_1_combobox_tiene_scrollbar_visible_wrap_de_texto_y_tooltip_en_opciones(): void
    {
        $css = file_get_contents(public_path('css/sigem-theme.css'));
        $this->assertNotFalse($css);

        // Scrollbar visible y max-height 250px
        $this->assertStringContainsString('.fi-select-listbox,.sigem-combobox-list', $css);
        $this->assertStringContainsString('max-height:250px !important;overflow-y:auto !important;scrollbar-width:thin !important', $css);
        $this->assertStringContainsString('::-webkit-scrollbar', $css);
        $this->assertStringContainsString('::-webkit-scrollbar-thumb', $css);

        // Wrap de textos largos sin truncado
        $this->assertStringContainsString('.fi-select-listbox li,.sigem-combobox-list li', $css);
        $this->assertStringContainsString('white-space:normal !important', $css);
        $this->assertStringContainsString('word-break:break-word !important', $css);
        $this->assertStringContainsString('min-height:36px !important', $css);

        // Atributo title en opciones de filtro de Catálogos
        Departamento::create(['nombre' => 'Coordinación de Maestría en Eficiencia Energética y Energías Renovables']);
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $html = Livewire::test(ConfiguracionPage::class)
            ->call('setCatalogo', 'areas')
            ->html();

        $this->assertStringContainsString(
            'title="Coordinación de Maestría en Eficiencia Energética y Energías Renovables"',
            $html
        );
    }

    public function test_error_2_validacion_duplicado_visible_con_fondo_rojo_icono_y_borde_rojo(): void
    {
        $css = file_get_contents(public_path('css/sigem-theme.css'));
        $this->assertNotFalse($css);

        // Estilo de error visible en duplicado y mensajes de validación Filament
        $this->assertStringContainsString('.sigem-duplicate-warning,.sigem-validation-error,.fi-fo-field-wrp-error-message', $css);
        $this->assertStringContainsString('background:#fef2f2 !important', $css);
        $this->assertStringContainsString('border:1px solid #fca5a5 !important', $css);
        $this->assertStringContainsString('border-left:4px solid #dc2626 !important', $css);
        $this->assertStringContainsString('color:#b91c1c !important', $css);
        $this->assertStringContainsString('content:"⚠️"', $css);

        // Borde rojo en input con error/duplicado
        $this->assertStringContainsString('.sigem-input-duplicate,input[aria-invalid=true]', $css);
        $this->assertStringContainsString('border-color:#dc2626 !important', $css);
        $this->assertStringContainsString('box-shadow:0 0 0 3px rgba(220,38,38,.15) !important', $css);

        // Banner rojo en vivo cuando se ingresa un proveedor ya existente
        Proveedor::create([
            'nombre_empresa' => 'Cyberpuerta S.A. de C.V.',
            'rfc' => 'CYB100101AAA',
            'activo' => true,
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ConfiguracionPage::class)
            ->mountAction('crearProveedor')
            ->setActionData(['nombre_empresa' => 'Cyberpuerta S.A. de C.V.'])
            ->assertSee('sigem-duplicate-warning sigem-validation-error', false)
            ->assertSee('Cyberpuerta S.A. de C.V.');
    }

    public function test_error_3_proveedores_bloquea_duplicado_por_nombre_y_por_rfc(): void
    {
        $existente = Proveedor::create([
            'nombre_empresa' => 'Cyberpuerta S.A. de C.V.',
            'rfc' => 'CYB100101AAA',
            'activo' => true,
        ]);

        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        // 1. Mismo nombre con DISTINTO RFC -> BLOQUEADO
        Livewire::test(ConfiguracionPage::class)
            ->callAction('crearProveedor', [
                'nombre_empresa' => 'Cyberpuerta S.A. de C.V.',
                'rfc' => 'CYB999999ZZZ',
                'activo' => true,
            ])
            ->assertHasActionErrors(['nombre_empresa']);

        $this->assertSame(1, Proveedor::count());

        // 2. Mismo nombre normalizado (sin puntos / minúsculas) -> BLOQUEADO
        Livewire::test(ConfiguracionPage::class)
            ->callAction('crearProveedor', [
                'nombre_empresa' => 'cyberpuerta sa de cv',
                'rfc' => 'OTR123456ABC',
                'activo' => true,
            ])
            ->assertHasActionErrors(['nombre_empresa']);

        $this->assertSame(1, Proveedor::count());

        // 3. Nombre distinto pero MISMO RFC (minúsculas / con guion) -> BLOQUEADO
        Livewire::test(ConfiguracionPage::class)
            ->callAction('crearProveedor', [
                'nombre_empresa' => 'Otra Tienda Tech S.A.',
                'rfc' => 'cyb100101aaa',
                'activo' => true,
            ])
            ->assertHasActionErrors(['rfc']);

        $this->assertSame(1, Proveedor::count());

        // Validador directo de RFC ignora el propio registro al editar
        $this->assertNotNull(SigemUniqueValidator::validarRfcProveedor('cyb-100101-aaa'));
        $this->assertNull(SigemUniqueValidator::validarRfcProveedor('CYB100101AAA', $existente->id_proveedor));

        // 4. Editar el propio proveedor (sin cambiar nombre ni RFC) -> PERMITIDO
        Livewire::test(ConfiguracionPage::class)
            ->callAction('editarProveedor', [
                'nombre_empresa' => 'Cyberpuerta S.A. de C.V.',
                'rfc' => 'CYB100101AAA',
                'direccion' => 'Av. Principal #123',
                'activo' => true,
            ], ['record' => $existente->id_proveedor])
            ->assertHasNoActionErrors();

        $this->assertSame('Av. Principal #123', $existente->fresh()->direccion);

        // 5. Crear proveedor distinto con nombre y RFC nuevos -> PERMITIDO
        Livewire::test(ConfiguracionPage::class)
            ->callAction('crearProveedor', [
                'nombre_empresa' => 'DDTech México S.A. de C.V.',
                'rfc' => 'DDT200202BBB',
                'activo' => true,
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(2, Proveedor::count());
    }

    public function test_error_4_font_size_global_en_inputs_placeholders_labels_y_opciones(): void
    {
        $css = file_get_contents(public_path('css/sigem-theme.css'));
        $this->assertNotFalse($css);

        // Inputs, textareas, selects -> 14px
        $this->assertStringContainsString('input[type=text],input[type=email],input[type=password]', $css);
        $this->assertStringContainsString('font-size:14px !important', $css);

        // Placeholders -> 13.5px
        $this->assertStringContainsString('input::placeholder,textarea::placeholder{font-size:13.5px !important}', $css);

        // Labels -> 13px
        $this->assertStringContainsString('.fi-fo-field-label,.fi-fo-field-wrp-label,.fi-fo-field-wrp-label span,label:not(.fi-btn),.sigem-label{font-size:13px !important}', $css);

        // Select options -> 14px y combobox items -> 13.5px
        $this->assertStringContainsString('select option{font-size:14px !important}', $css);
        $this->assertStringContainsString('.fi-select-listbox li,.sigem-combobox-list li', $css);
        $this->assertStringContainsString('font-size:13.5px !important', $css);
    }
}
