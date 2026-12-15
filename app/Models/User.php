<?php

namespace App\Models;

use App\Enums\RoleEnum;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property string|null $apellido_paterno
 * @property string|null $apellido_materno
 * @property string|null $num_control
 * @property string|null $carrera
 * @property string|null $RFC
 * @property string|null $tipo_usuario
 * @property bool $activo
 */
class User extends Authenticatable implements FilamentUser
{
    use HasFactory, HasRoles, LogsActivity, Notifiable;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'activo', 'tipo_usuario', 'num_control', 'RFC'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(function (string $eventName) {
                return match ($eventName) {
                    'created' => 'creado',
                    'updated' => 'actualizado',
                    'deleted' => 'eliminado',
                    default => $eventName,
                };
            });
    }

    /**
     * Los atributos que se pueden asignar en masa.
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'apellido_paterno',
        'apellido_materno',
        'num_control',
        'carrera',
        'RFC',
        'tipo_usuario',
        'activo',
    ];

    /**
     * Los atributos que deben ocultarse para la serialización.
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Obtener los atributos que deben ser convertidos.
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'activo' => 'boolean',
        ];
    }

    /**
     * Método requerido por Filament para permitir el acceso al panel.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->activo) {
            return false;
        }

        if ($panel->getId() === 'admin') {
            return $this->hasPermissionTo(RoleEnum::PERM_ACCESS_ADMIN) || $this->tipo_usuario === RoleEnum::ADMIN->value;
        }
        if ($panel->getId() === 'servicio-social') {
            return $this->hasPermissionTo(RoleEnum::PERM_ACCESS_SERVICIO) || $this->tipo_usuario === RoleEnum::SERVICIO_TIPO->value;
        }

        return false;
    }

    /**
     * Helpers centralizados de roles (COD-04).
     */
    public function esAdmin(): bool
    {
        return (bool) ($this->activo && (
            $this->hasRole(RoleEnum::ADMIN->value)
            || $this->hasRole('Admin')
            || $this->hasRole('admin')
            || $this->tipo_usuario === RoleEnum::ADMIN->value
            || $this->can(RoleEnum::PERM_ACCESS_ADMIN)
        ));
    }

    public function esServicioSocial(): bool
    {
        return (bool) ($this->activo && (
            $this->hasRole(RoleEnum::SERVICIO_SOCIAL->value)
            || $this->tipo_usuario === RoleEnum::SERVICIO_TIPO->value
            || $this->can(RoleEnum::PERM_ACCESS_SERVICIO)
        ));
    }

    public function etiquetaRol(): string
    {
        if ($this->esAdmin()) {
            return 'Administrador';
        }

        if ($this->esServicioSocial()) {
            return 'Servicio Social';
        }

        return $this->tipo_usuario ?: 'Usuario';
    }

    public function esSuperAdmin(): bool
    {
        $superAdminEmail = strtolower((string) config('sigem.superadmin_email', 'admin@tecnm.edu.mx'));

        return ($superAdminEmail !== '' && strtolower((string) $this->email) === $superAdminEmail)
            || $this->hasRole('Super Admin');
    }

    // ==========================================
    // RELACIONES CON OTROS MODELOS
    // ==========================================

    public function inventarios()
    {
        return $this->hasMany(Inventario::class, 'id_usuario', 'id');
    }

    public function inventariosAprobados()
    {
        return $this->hasMany(Inventario::class, 'aprobado_por', 'id');
    }

    public function inventariosDadosDeBaja()
    {
        return $this->hasMany(Inventario::class, 'id_usuario_baja', 'id');
    }

    public function solicitudes()
    {
        return $this->hasMany(Solicitud::class, 'id_usuario', 'id');
    }

    public function autorizaciones()
    {
        return $this->hasMany(Solicitud::class, 'autorizado_por', 'id');
    }

    public function mantenimientosSolicitados()
    {
        return $this->hasMany(Mantenimiento::class, 'id_usuario_solicita', 'id');
    }

    public function historialEstados()
    {
        return $this->hasMany(HistorialEstado::class, 'id_usuario', 'id');
    }
}
