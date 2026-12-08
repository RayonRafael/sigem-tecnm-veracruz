<?php

namespace Tests\Feature;

use App\Enums\RoleEnum;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\Inventario;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Proveedor;
use App\Models\Receptor;
use App\Models\TipoMaterial;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Support\SubformSlideOverHelper;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Tests\TestCase;

class Fase5HigieneFinalTest extends TestCase
{
    use RefreshDatabase;

    public function test_bloque_1_seg_12_politica_global_de_contrasenas(): void
    {
        $debil = Validator::make(['password' => '1234567'], ['password' => [Password::defaults()]]);
        $sinLetras = Validator::make(['password' => '12345678'], ['password' => [Password::defaults()]]);
        $sinNumeros = Validator::make(['password' => 'abcdefgh'], ['password' => [Password::defaults()]]);
        $valida = Validator::make(['password' => 'Segura123'], ['password' => [Password::defaults()]]);

        $this->assertTrue($debil->fails());
        $this->assertTrue($sinLetras->fails());
        $this->assertTrue($sinNumeros->fails());
        $this->assertFalse($valida->fails());
    }

    public function test_bloque_1_seg_13_seg_14_hidden_baja_policies_y_xss(): void
    {
        // SEG-13a: tipo_usuario no deshidratado en UserResource
        $userRes = File::get(app_path('Filament/Resources/UserResource.php'));
        $this->assertStringContainsString("Hidden::make('tipo_usuario')", $userRes);
        $this->assertStringContainsString('->dehydrated(false)', $userRes);

        // SEG-13b: CreateFormSchema oculta estado 'Dado de baja' para Servicio Social
        $createSchema = File::get(app_path('Filament/Resources/InventarioResource/Schemas/CreateFormSchema.php'));
        $this->assertStringContainsString('unset($opciones[EstadoInventario::DadoDeBaja->value])', $createSchema);

        // SEG-13c: 4 policies alineadas con lectura SS de Catálogos
        $this->seed(RolesAndPermissionsSeeder::class);
        $ss = User::factory()->create([
            'tipo_usuario' => RoleEnum::SERVICIO_TIPO->value,
            'activo' => true,
        ]);
        $ss->assignRole(RoleEnum::SERVICIO_SOCIAL->value);

        $this->assertTrue(Gate::forUser($ss)->allows('viewAny', Departamento::class));
        $this->assertTrue(Gate::forUser($ss)->allows('viewAny', MarcaMaterial::class));
        $this->assertTrue(Gate::forUser($ss)->allows('viewAny', TipoMaterial::class));
        $this->assertTrue(Gate::forUser($ss)->allows('viewAny', UnidadMedida::class));
        $this->assertFalse(Gate::forUser($ss)->allows('create', Departamento::class));

        // SEG-14: DOM XSS cerrado en sigem-network.js y catalogTip()
        $networkJs = File::get(public_path('js/sigem-network.js'));
        $this->assertStringContainsString("document.createElement('span')", $networkJs);
        $this->assertStringContainsString('span.textContent =', $networkJs);
        $this->assertStringNotContainsString('toast_preview', $networkJs);
        $this->assertStringNotContainsString('spinner_preview', $networkJs);

        $tipPlaceholder = SubformSlideOverHelper::catalogTip('<script>alert(1)</script>');
        $html = (string) $tipPlaceholder->getContent();
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function test_bloque_2_per_10_per_11_indice_observer_y_brotli(): void
    {
        $mig = File::get(database_path('migrations/2026_12_07_000001_drop_redundant_inventario_usuario_baja_index.php'));
        $this->assertStringContainsString('inventario_id_usuario_baja_idx', $mig);
        $this->assertStringContainsString("'mysql', 'mariadb'", $mig);

        $panelConfig = File::get(app_path('Providers/Filament/Concerns/ConPanelConfig.php'));
        $this->assertStringNotContainsString('observe(document.body', $panelConfig);
        $this->assertStringContainsString('modal-opened', $panelConfig);
        $this->assertStringContainsString('modal-closed', $panelConfig);

        $dockerfile = File::get(base_path('Dockerfile'));
        $this->assertStringContainsString('brotli', $dockerfile);
        $this->assertStringContainsString('BROTLI_COMPRESS', $dockerfile);
    }

    public function test_bloque_3_bd_07_seeder_sanitizado_y_codigo_con_transaccion_y_retry(): void
    {
        $seeder = File::get(database_path('seeders/MantenimientoTableSeeder.php'));
        $this->assertStringNotContainsString('wey', strtolower($seeder));
        $this->assertStringNotContainsString('se le callo', strtolower($seeder));

        $trait = File::get(app_path('Models/Concerns/ConCodigoInventario.php'));
        $this->assertStringContainsString('DB::transaction', $trait);
        $this->assertStringContainsString('UniqueConstraintViolationException', $trait);

        $inv = new Inventario(['modelo' => 'PROBOOK']);
        $codigo = $inv->generarCodigo();
        $this->assertMatchesRegularExpression('/^[A-Z0-9]+-PROBOOK-\d{3}$/', $codigo);
    }

    public function test_bloque_4_cod_10_a_12_codigo_muerto_eliminado_y_filament_ux(): void
    {
        // COD-10: archivos muertos eliminados
        $this->assertFileDoesNotExist(app_path('Support/EstadoBadgeHelper.php'));
        $this->assertFileDoesNotExist(app_path('Observers/SolicitudObserver.php'));
        $this->assertFileDoesNotExist(app_path('Console/Commands/ExportSqlite.php'));
        $this->assertFileDoesNotExist(app_path('Filament/ServicioSocial/Resources/AreaResource/Pages/CreateArea.php'));
        $this->assertFileDoesNotExist(app_path('Filament/ServicioSocial/Resources/AreaResource/Pages/EditArea.php'));
        $this->assertFileDoesNotExist(app_path('Filament/ServicioSocial/Resources/MaterialResource/Pages/CreateMaterial.php'));
        $this->assertFileDoesNotExist(app_path('Filament/ServicioSocial/Resources/ReceptorResource/Pages/EditReceptor.php'));

        $appProvider = File::get(app_path('Providers/AppServiceProvider.php'));
        $this->assertStringNotContainsString('SolicitudObserver', $appProvider);

        $invObserver = File::get(app_path('Observers/InventarioObserver.php'));
        $this->assertStringNotContainsString('use App\Models\Area;', $invObserver);
        $this->assertStringNotContainsString('use App\Models\Departamento;', $invObserver);

        // COD-11: @property PHPDoc en modelos principales
        $this->assertStringContainsString('@property int $id_inventario', File::get(app_path('Models/Inventario.php')));
        $this->assertStringContainsString('@property int $id_solicitud', File::get(app_path('Models/Solicitud.php')));

        // COD-12: label en SelectFilter + sortable + sin defaultPaginationPageOption(10) hardcodeado
        $userRes = File::get(app_path('Filament/Resources/UserResource.php'));
        $this->assertStringContainsString("->label('Tipo de usuario')", $userRes);
        $this->assertStringNotContainsString('->defaultPaginationPageOption(10)', $userRes);

        $mantTable = File::get(app_path('Filament/Resources/MantenimientoResource/Schemas/MantenimientoTableSchema.php'));
        $this->assertStringNotContainsString('->defaultPaginationPageOption(10)', $mantTable);

        $solTable = File::get(app_path('Filament/Resources/SolicitudResource/Schemas/SolicitudTableSchema.php'));
        $this->assertStringNotContainsString('->defaultPaginationPageOption(10)', $solTable);
    }

    public function test_bloque_5_tst_05_example_test_eliminado_y_5_factories_operativas(): void
    {
        $this->assertFileDoesNotExist(base_path('tests/Feature/ExampleTest.php'));

        $depto = Departamento::factory()->create();
        $area = Area::factory()->create();
        $material = Material::factory()->create();
        $receptor = Receptor::factory()->create();
        $proveedor = Proveedor::factory()->create();

        $this->assertNotNull($depto->id_departamento);
        $this->assertNotNull($area->id_area);
        $this->assertNotNull($material->id_producto);
        $this->assertNotNull($receptor->id_receptor);
        $this->assertNotNull($proveedor->id_proveedor);
    }

    public function test_bloque_6_ux_10_y_css_09_a_12_loading_tokens_fuentes_print_y_claro(): void
    {
        // UX-10
        $this->assertStringContainsString('wire:loading.attr="disabled"', File::get(resource_path('views/components/reportes/tab-principales.blade.php')));
        $this->assertStringContainsString('wire:loading.attr="disabled"', File::get(resource_path('views/components/reportes/card-tabla.blade.php')));
        $this->assertStringContainsString('wire:loading.attr="disabled"', File::get(resource_path('views/components/configuracion/config-bitacora.blade.php')));
        $this->assertStringContainsString("'↓ excel':", File::get(public_path('js/sigem-network.js')));

        // CSS-09
        $compiledCss = File::get(public_path('css/sigem-theme.css'));
        $this->assertStringNotContainsString('--sigem-cat-bg-zebra', $compiledCss);
        $this->assertStringNotContainsString('.text-muted-util', $compiledCss);

        // CSS-10
        $chartsJs = File::get(public_path('js/sigem-reportes-charts.js'));
        $this->assertStringContainsString("'DM Sans'", $chartsJs);
        $this->assertStringNotContainsString('Inter,', $chartsJs);
        $this->assertStringNotContainsString('JetBrains Mono', $compiledCss);

        // CSS-11
        $this->assertFileExists(public_path('css/scss/_print.scss'));
        $this->assertStringContainsString('@media print', $compiledCss);

        // CSS-12
        $landing = File::get(resource_path('views/landing.blade.php'));
        $errLayout = File::get(resource_path('views/errors/layout.blade.php'));
        $this->assertStringNotContainsString('prefers-color-scheme: dark', $landing);
        $this->assertStringNotContainsString('prefers-color-scheme: dark', $errLayout);
        $this->assertStringNotContainsString('.dark .tipo-grid-btn', File::get(resource_path('views/filament/forms/components/tipo-equipo-grid.blade.php')));
        $this->assertStringNotContainsString('.dark .choice-card-mant', File::get(resource_path('views/filament/forms/components/tipo-mantenimiento-cards.blade.php')));
        $this->assertStringNotContainsString('.dark .choice-card-sol', File::get(resource_path('views/filament/forms/components/tipo-solicitud-cards.blade.php')));
    }

    public function test_bloque_7_dev_07_y_bd_08_apache_security_y_readme_convencion(): void
    {
        $apacheSec = File::get(base_path('docker/apache-security.conf'));
        $this->assertStringContainsString('ServerTokens Prod', $apacheSec);
        $this->assertStringContainsString('ServerSignature Off', $apacheSec);

        $dockerfile = File::get(base_path('Dockerfile'));
        $this->assertStringContainsString('apache-security.conf', $dockerfile);
        $this->assertStringContainsString('a2enconf sigem-security', $dockerfile);

        $readme = File::get(base_path('README.md'));
        $this->assertStringContainsString('id_*', $readme);
        $this->assertStringContainsString('*_id', $readme);
        $this->assertStringContainsString('chunkById(200)', $readme);
        $this->assertStringNotContainsString('EstadoBadgeHelper', $readme);
    }
}
