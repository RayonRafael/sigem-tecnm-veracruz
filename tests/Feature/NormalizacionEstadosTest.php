<?php

namespace Tests\Feature;

use App\Enums\EstadoInventario;
use App\Enums\EstadoMantenimiento;
use App\Enums\EstadoRegistroInventario;
use App\Enums\EstadoSolicitud;
use App\Models\HistorialEstado;
use App\Models\Inventario;
use App\Models\Mantenimiento;
use App\Models\Receptor;
use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NormalizacionEstadosTest extends TestCase
{
    use RefreshDatabase;

    public function test_enums_normalizan_todos_los_sinonimos_a_valores_canonicos(): void
    {
        // EstadoInventario
        $this->assertSame('Dado de baja', EstadoInventario::normalize('Baja'));
        $this->assertSame('Dado de baja', EstadoInventario::normalize('Baja definitiva'));
        $this->assertSame('En Mantenimiento', EstadoInventario::normalize('En mantenimiento'));
        $this->assertSame('Dañado', EstadoInventario::normalize('Daño'));
        $this->assertSame('Asignado', EstadoInventario::normalize('Asignación Permanente'));
        $this->assertSame('Disponible', EstadoInventario::normalize('Disponible'));
        $this->assertNull(EstadoInventario::normalize(null));

        // EstadoMantenimiento
        $this->assertSame('Pendiente Revision Admin', EstadoMantenimiento::normalize('Solicitado'));
        $this->assertSame('Pendiente Revision Admin', EstadoMantenimiento::normalize('En revisión'));
        $this->assertSame('En proceso', EstadoMantenimiento::normalize('En Proceso'));
        $this->assertSame('Completado', EstadoMantenimiento::normalize('Terminado'));
        $this->assertSame('Cancelado', EstadoMantenimiento::normalize('Rechazado'));
        $this->assertSame('En revisión', EstadoMantenimiento::labelFor('Pendiente Revision Admin'));
        $this->assertSame('Completado', EstadoMantenimiento::labelFor('Completado'));
        $this->assertSame('Cancelado', EstadoMantenimiento::labelFor('Cancelado'));

        // EstadoSolicitud
        $this->assertSame('Pendiente', EstadoSolicitud::normalize('Solicitado'));
        $this->assertSame('Pendiente', EstadoSolicitud::normalize('En revisión'));
        $this->assertSame('Pendiente', EstadoSolicitud::normalize('Pendiente Revision Admin'));
        $this->assertSame('Completado', EstadoSolicitud::normalize('Terminado'));

        // EstadoRegistroInventario
        $this->assertSame('Pendiente', EstadoRegistroInventario::normalize('Pendiente de Revisión'));
        $this->assertSame('Aprobado', EstadoRegistroInventario::normalize('Aprobado'));
    }

    public function test_mutators_de_modelos_normalizan_sinonimos_automaticamente(): void
    {
        $user = User::factory()->create();
        $receptor = Receptor::factory()->create();

        // Inventario: 'Baja' -> 'Dado de baja' y 'Pendiente de Revisión' -> 'Pendiente'
        $inv = Inventario::factory()->create([
            'id_usuario' => $user->id,
            'estado' => 'Baja',
            'estado_registro' => 'Pendiente de Revisión',
        ]);

        $this->assertSame(EstadoInventario::DadoDeBaja->value, $inv->fresh()->estado);
        $this->assertSame(EstadoRegistroInventario::Pendiente->value, $inv->fresh()->estado_registro);

        // Mantenimiento: 'Solicitado' -> 'Pendiente Revision Admin' y 'Terminado' -> 'Completado'
        $mant = Mantenimiento::create([
            'id_inventario' => $inv->id_inventario,
            'id_usuario_solicita' => $user->id,
            'tipo_servicio' => 'Servicio Social',
            'tipo_mantenimiento' => 'Correctivo',
            'nombre_tecnico' => 'Técnico Compat',
            'descripcion_falla' => 'Prueba normalización',
            'fecha_solicitud' => now()->toDateString(),
            'estado' => 'Solicitado',
        ]);

        $this->assertSame(EstadoMantenimiento::PendienteRevisionAdmin->value, $mant->fresh()->estado);

        $mant->update(['estado' => 'Terminado']);
        $this->assertSame(EstadoMantenimiento::Completado->value, $mant->fresh()->estado);

        // Solicitud: 'Terminado' -> 'Completado'
        $sol = Solicitud::create([
            'id_usuario' => $user->id,
            'id_receptor' => $receptor->id_receptor,
            'tipo_movimiento' => 'Asignacion Temporal',
            'estado' => 'Terminado',
            'fecha_solicitud' => now()->toDateString(),
        ]);

        $this->assertSame(EstadoSolicitud::Completado->value, $sol->fresh()->estado);

        // HistorialEstado: 'Baja' -> 'Dado de baja'
        $hist = HistorialEstado::create([
            'id_inventario' => $inv->id_inventario,
            'id_usuario' => $user->id,
            'estado_anterior' => 'En mantenimiento',
            'estado_nuevo' => 'Baja',
            'motivo_cambio' => 'Prueba mutator historial',
            'fecha_cambio' => now(),
        ]);

        $this->assertSame(EstadoInventario::EnMantenimiento->value, $hist->fresh()->estado_anterior);
        $this->assertSame(EstadoInventario::DadoDeBaja->value, $hist->fresh()->estado_nuevo);
    }

    public function test_migracion_normaliza_datos_en_lotes_y_down_revierte_solo_filas_modificadas(): void
    {
        $user = User::factory()->create();

        // Crear un registro ya canónico y otro con sinónimo insertado directo en BD (evitando mutators)
        $invCanonico = Inventario::factory()->create([
            'id_usuario' => $user->id,
            'estado' => EstadoInventario::DadoDeBaja->value,
        ]);
        $invSinonimo = Inventario::factory()->create([
            'id_usuario' => $user->id,
            'estado' => EstadoInventario::Disponible->value,
        ]);

        DB::table('inventario')
            ->where('id_inventario', $invSinonimo->id_inventario)
            ->update(['estado' => 'Baja']);

        $mantCanonicoId = DB::table('mantenimiento')->insertGetId([
            'id_inventario' => $invCanonico->id_inventario,
            'id_usuario_solicita' => $user->id,
            'tipo_servicio' => 'Servicio Social',
            'tipo_mantenimiento' => 'Preventivo',
            'nombre_tecnico' => 'Técnico Canónico',
            'descripcion_falla' => 'Falla A',
            'fecha_solicitud' => now()->toDateString(),
            'estado' => 'Pendiente Revision Admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $mantSinonimoId = DB::table('mantenimiento')->insertGetId([
            'id_inventario' => $invSinonimo->id_inventario,
            'id_usuario_solicita' => $user->id,
            'tipo_servicio' => 'Servicio Social',
            'tipo_mantenimiento' => 'Correctivo',
            'nombre_tecnico' => 'Técnico Sinónimo',
            'descripcion_falla' => 'Falla B',
            'fecha_solicitud' => now()->toDateString(),
            'estado' => 'Solicitado',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $histSinonimoId = DB::table('historial_estados')->insertGetId([
            'id_inventario' => $invSinonimo->id_inventario,
            'id_usuario' => $user->id,
            'estado_anterior' => 'En mantenimiento',
            'estado_nuevo' => 'Baja',
            'motivo_cambio' => 'Registro histórico con sinónimo',
            'fecha_cambio' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_08_000001_normalize_estados_sinonimos.php');

        // Ejecutar up(): normaliza los sinónimos y deja 0 sinónimos en BD
        $migration->up();

        $this->assertSame('Dado de baja', DB::table('inventario')->where('id_inventario', $invSinonimo->id_inventario)->value('estado'));
        $this->assertSame('Dado de baja', DB::table('inventario')->where('id_inventario', $invCanonico->id_inventario)->value('estado'));
        $this->assertSame('Pendiente Revision Admin', DB::table('mantenimiento')->where('id_mantenimiento', $mantSinonimoId)->value('estado'));
        $this->assertSame('En Mantenimiento', DB::table('historial_estados')->where('id_historial', $histSinonimoId)->value('estado_anterior'));
        $this->assertSame('Dado de baja', DB::table('historial_estados')->where('id_historial', $histSinonimoId)->value('estado_nuevo'));

        $this->assertSame(0, DB::table('inventario')->where('estado', 'Baja')->count());
        $this->assertSame(0, DB::table('mantenimiento')->where('estado', 'Solicitado')->count());
        $this->assertSame(0, DB::table('historial_estados')->where('estado_nuevo', 'Baja')->count());

        // Ejecutar down(): revierte EXACTAMENTE las filas modificadas sin corromper las canónicas
        $migration->down();

        $this->assertSame('Baja', DB::table('inventario')->where('id_inventario', $invSinonimo->id_inventario)->value('estado'));
        $this->assertSame('Dado de baja', DB::table('inventario')->where('id_inventario', $invCanonico->id_inventario)->value('estado'));
        $this->assertSame('Solicitado', DB::table('mantenimiento')->where('id_mantenimiento', $mantSinonimoId)->value('estado'));
        $this->assertSame('Pendiente Revision Admin', DB::table('mantenimiento')->where('id_mantenimiento', $mantCanonicoId)->value('estado'));
        $this->assertSame('En mantenimiento', DB::table('historial_estados')->where('id_historial', $histSinonimoId)->value('estado_anterior'));
        $this->assertSame('Baja', DB::table('historial_estados')->where('id_historial', $histSinonimoId)->value('estado_nuevo'));
    }
}
