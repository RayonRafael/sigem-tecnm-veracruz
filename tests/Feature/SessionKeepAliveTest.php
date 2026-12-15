<?php

namespace Tests\Feature;

use App\Enums\RoleEnum;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SessionKeepAliveTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $inactivo;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['name' => RoleEnum::ADMIN->value, 'guard_name' => 'web']);
        $permAdmin = Permission::firstOrCreate(['name' => RoleEnum::PERM_ACCESS_ADMIN, 'guard_name' => 'web']);
        $adminRole->givePermissionTo($permAdmin);

        $this->admin = User::factory()->create([
            'name' => 'Admin Sesion',
            'tipo_usuario' => RoleEnum::ADMIN->value,
            'activo' => true,
        ]);
        $this->admin->assignRole($adminRole);

        $this->inactivo = User::factory()->create([
            'name' => 'Usuario Inactivo',
            'tipo_usuario' => RoleEnum::ADMIN->value,
            'activo' => false,
        ]);
        $this->inactivo->assignRole($adminRole);
    }

    public function test_usuario_activo_recibe_204_en_session_keep_alive(): void
    {
        $response = $this->actingAs($this->admin)
            ->post('/session/keep-alive');

        $response->assertNoContent();
    }

    public function test_invitado_no_puede_renovar_sesion_en_keep_alive(): void
    {
        $response = $this->post('/session/keep-alive');
        $response->assertRedirect('/admin/login');

        $jsonResponse = $this->postJson('/session/keep-alive');
        $jsonResponse->assertUnauthorized();
    }

    public function test_usuario_inactivo_es_bloqueado_en_session_keep_alive(): void
    {
        $response = $this->actingAs($this->inactivo)
            ->post('/session/keep-alive');

        $this->assertTrue(in_array($response->status(), [302, 403], true));
        $this->assertGuest();
    }

    public function test_endpoint_keep_alive_aplica_throttle_30_por_minuto(): void
    {
        $this->actingAs($this->admin);

        for ($i = 0; $i < 30; $i++) {
            $this->post('/session/keep-alive')->assertNoContent();
        }

        $this->post('/session/keep-alive')->assertStatus(429);
    }

    public function test_meta_tags_y_script_keep_alive_solo_se_renderizan_para_usuarios_autenticados(): void
    {
        $loginHtml = $this->get('/admin/login')->assertOk()->getContent();
        $this->assertStringNotContainsString('sigem-session-lifetime', $loginHtml);
        $this->assertStringNotContainsString('sigem-session.js', $loginHtml);

        $adminHtml = $this->actingAs($this->admin)->get('/admin')->assertOk()->getContent();
        $this->assertStringContainsString('sigem-session-lifetime', $adminHtml);
        $this->assertStringContainsString('sigem-keepalive-url', $adminHtml);
        $this->assertStringContainsString('sigem-session.js', $adminHtml);
    }

    public function test_login_muestra_alerta_clara_cuando_sesion_expiro_por_inactividad(): void
    {
        $adminLogin = $this->get('/admin/login?expired=1')->assertOk()->getContent();
        $this->assertStringContainsString('Tu sesión se cerró por inactividad', $adminLogin);

        $ssLogin = $this->get('/servicio-social/login?expired=1')->assertOk()->getContent();
        $this->assertStringContainsString('Tu sesión se cerró por inactividad', $ssLogin);
    }

    public function test_render_yaml_y_dockerfile_tienen_buffer_session_lifetime_35_y_script_maneja_inactividad(): void
    {
        $renderYaml = file_get_contents(base_path('render.yaml'));
        $dockerfile = file_get_contents(base_path('Dockerfile'));
        $sessionJs = file_get_contents(public_path('js/sigem-session.js'));

        $this->assertNotFalse($renderYaml);
        $this->assertNotFalse($dockerfile);
        $this->assertNotFalse($sessionJs);

        $this->assertMatchesRegularExpression('/SESSION_LIFETIME\s*\r?\n\s*value:\s*"35"/', $renderYaml);
        $this->assertStringContainsString('SESSION_LIFETIME=35', $dockerfile);
        $this->assertStringContainsString('Continuar sesión', $sessionJs);
        $this->assertStringContainsString('sigem_last_activity_ts', $sessionJs);
        $this->assertStringContainsString('sigem:session-expired', $sessionJs);
    }
}
