<?php

namespace App\Providers;

use App\Listeners\VerifyPanelAccessOnLogin;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\DetalleSolicitud;
use App\Models\HistorialEstado;
use App\Models\Inventario;
use App\Models\Mantenimiento;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Proveedor;
use App\Models\Receptor;
use App\Models\Salon;
use App\Models\Solicitud;
use App\Models\TipoMaterial;
use App\Models\TipoReceptor;
use App\Models\UnidadMedida;
use App\Models\User;
use App\Observers\InventarioObserver;
use App\Observers\MantenimientoObserver;
use App\Support\SigemReportExporter;
use App\Support\UbicacionHelper;
use App\Policies\AreaPolicy;
use App\Policies\DepartamentoPolicy;
use App\Policies\InventarioPolicy;
use App\Policies\MantenimientoPolicy;
use App\Policies\MarcaMaterialPolicy;
use App\Policies\MaterialPolicy;
use App\Policies\ProveedorPolicy;
use App\Policies\ReceptorPolicy;
use App\Policies\SalonPolicy;
use App\Policies\SolicitudPolicy;
use App\Policies\TipoMaterialPolicy;
use App\Policies\TipoReceptorPolicy;
use App\Policies\UnidadMedidaPolicy;
use App\Policies\UserPolicy;
use App\Services\SafeDeleteService;
use App\Support\SigemPagination;
use Filament\Facades\Filament;
use Filament\Tables\Table;
use Illuminate\Auth\Events\Attempting;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        app()->setLocale('es');

        // Política global de contraseñas (SEG-12): protege EditProfile, ResetPassword y validaciones Laravel
        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        if (config('app.env') === 'production') {
            URL::forceScheme('https');
        }

        // Configuración centralizada de paginado para tablas Filament
        Table::configureUsing(function (Table $table): void {
            $table
                ->paginationPageOptions(fn () => SigemPagination::getPageOptions())
                ->defaultPaginationPageOption(fn () => SigemPagination::getPageOption());
        });

        Gate::before(function ($user, $ability, array $arguments = []) {
            if (! $user || ! $user->activo) {
                return false;
            }

            // SF-04: forceDelete bloqueado globalmente vía Gate/Policies (purga controlada solo vía PapeleraService)
            if ($ability === 'forceDelete') {
                return false;
            }

            // Dejar que las Policies decidan sobre restore
            if ($ability === 'restore') {
                return null;
            }

            if (isset($arguments[0]) && $arguments[0] instanceof \Illuminate\Database\Eloquent\Model) {
                $target = $arguments[0];

                // Mantenimiento: delegar delete/update/view a MantenimientoPolicy (delete siempre retorna false)
                if ($target instanceof Mantenimiento && in_array($ability, ['delete', 'update'], true)) {
                    return null;
                }

                // Inventario: delegar update a InventarioPolicy (bloquea equipos Dado de baja / Solicitud de baja)
                if ($target instanceof Inventario && $ability === 'update') {
                    return null;
                }

                // Solicitud: delegar update a SolicitudPolicy (FN-03: bloquea editar solicitudes cerradas)
                if ($target instanceof Solicitud && $ability === 'update') {
                    return null;
                }

                // User: proteger superadmin y auto-eliminación
                if ($target instanceof User && $ability === 'delete') {
                    if ($target->esSuperAdmin() || (int) $target->getKey() === (int) $user->getKey()) {
                        return false;
                    }
                }
            }

            return ($user->hasRole('Administrador') || $user->hasRole('Admin') || $user->hasRole('Super Admin')) ? true : null;
        });

        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Inventario::class, InventarioPolicy::class);
        Gate::policy(Solicitud::class, SolicitudPolicy::class);
        Gate::policy(Mantenimiento::class, MantenimientoPolicy::class);
        Gate::policy(Departamento::class, DepartamentoPolicy::class);
        Gate::policy(Area::class, AreaPolicy::class);
        Gate::policy(Material::class, MaterialPolicy::class);
        Gate::policy(MarcaMaterial::class, MarcaMaterialPolicy::class);
        Gate::policy(TipoMaterial::class, TipoMaterialPolicy::class);
        Gate::policy(UnidadMedida::class, UnidadMedidaPolicy::class);
        Gate::policy(Proveedor::class, ProveedorPolicy::class);
        Gate::policy(Receptor::class, ReceptorPolicy::class);
        Gate::policy(TipoReceptor::class, TipoReceptorPolicy::class);
        Gate::policy(Salon::class, SalonPolicy::class);

        Inventario::observe(InventarioObserver::class);
        Mantenimiento::observe(MantenimientoObserver::class);

        // Última línea de defensa de integridad referencial en deleting() para modelos sin observer propio
        $guardDeleting = static function (\Illuminate\Database\Eloquent\Model $record): void {
            $motivo = SafeDeleteService::verificar($record);
            if ($motivo !== null) {
                throw \Illuminate\Validation\ValidationException::withMessages(['eliminar' => [$motivo]]);
            }
        };
        foreach ([
            Area::class,
            Departamento::class,
            User::class,
            Solicitud::class,
            Material::class,
            TipoMaterial::class,
            MarcaMaterial::class,
            UnidadMedida::class,
            Proveedor::class,
            Receptor::class,
            TipoReceptor::class,
        ] as $protectedModel) {
            $protectedModel::deleting($guardDeleting);
        }

        // Invalidación automática O(1) del caché de reportes y catálogos ante cambios en modelos fuente (PER-09)
        $invalidateReportsCache = static function (): void {
            SigemReportExporter::clearCache();
        };
        foreach ([
            Inventario::class,
            Mantenimiento::class,
            Solicitud::class,
            DetalleSolicitud::class,
            HistorialEstado::class,
            Departamento::class,
            Area::class,
            Salon::class,
            TipoMaterial::class,
            MarcaMaterial::class,
            UnidadMedida::class,
            Proveedor::class,
            Receptor::class,
            TipoReceptor::class,
            Material::class,
            User::class,
        ] as $modelClass) {
            $modelClass::saved($invalidateReportsCache);
            $modelClass::deleted($invalidateReportsCache);
            if (method_exists($modelClass, 'restored')) {
                $modelClass::restored($invalidateReportsCache);
            }
        }

        // PK-17: Invalidar caché cuando se registran eventos de bitácora sin mutación de modelo fuente
        \Spatie\Activitylog\Models\Activity::created($invalidateReportsCache);

        // Limpiar caché en memoria de ubicaciones cuando cambian Departamento/Area/Salon
        $clearUbicacionCache = static function (): void {
            UbicacionHelper::clearMemoryCache();
        };
        foreach ([Departamento::class, Area::class, Salon::class] as $ubicModel) {
            $ubicModel::saved($clearUbicacionCache);
            $ubicModel::deleted($clearUbicacionCache);
            if (method_exists($ubicModel, 'restored')) {
                $ubicModel::restored($clearUbicacionCache);
            }
        }

        // Validar conectividad de BD también en el endpoint /up de Laravel (DEV-04)
        Event::listen(DiagnosingHealth::class, static function (): void {
            DB::select('SELECT 1');
        });

        Event::listen(Attempting::class, VerifyPanelAccessOnLogin::class);

        // Adjuntar contexto mínimo de usuario a Sentry cuando existe sesión activa y DSN configurado
        Event::listen(\Illuminate\Auth\Events\Authenticated::class, static function (\Illuminate\Auth\Events\Authenticated $event): void {
            if (! filled(config('sentry.dsn'))) {
                return;
            }

            $user = $event->user;
            \Sentry\Laravel\Integration::configureScope(static function (\Sentry\State\Scope $scope) use ($user): void {
                $scope->setUser([
                    'id' => $user->getAuthIdentifier(),
                    'email' => $user->email ?? null,
                    'tipo' => $user->tipo_usuario ?? null,
                ]);
            });
        });
    }
}
