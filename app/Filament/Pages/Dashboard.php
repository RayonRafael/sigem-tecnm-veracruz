<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ConDashboardComun;
use App\Models\Inventario;
use App\Services\SafeDeleteService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Database\QueryException;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class Dashboard extends BaseDashboard
{
    use ConDashboardComun;

    protected static ?string $navigationIcon = 'heroicon-o-home';

    protected static ?string $navigationGroup = 'Panel principal';

    protected static ?string $navigationLabel = 'Panel principal';

    protected static ?int $navigationSort = -2;

    protected static ?string $title = 'SIGEM - TecNM Veracruz';

    protected static string $view = 'filament.pages.dashboard';

    public function cambiarAreaAction(): Action
    {
        return $this->construirCambioAreaAction(true);
    }

    public function cambiarArea($id): void
    {
        $this->mountAction('cambiarArea', ['id' => $id, 'record' => $id]);
    }

    public function darBajaAction(): Action
    {
        return $this->construirBajaAction(true);
    }

    public function darBaja($id): void
    {
        $this->mountAction('darBaja', ['id' => $id, 'record' => $id]);
    }

    public function eliminarEquipoAction(): Action
    {
        return DeleteAction::make('eliminarEquipo')
            ->authorize(fn (?Inventario $record = null): bool => (bool) (auth()->user()?->activo && ($record ? auth()->user()?->can('delete', $record) : auth()->user()?->can('viewAny', Inventario::class))))
            ->label('Eliminar equipo')
            ->modalHeading(fn (?Inventario $record) => '¿Eliminar ' . ($record?->material?->nombre ?? $record?->subtipo ?? 'equipo') . '?')
            ->modalDescription(function (?Inventario $record) {
                $idTxt = e($record?->codigo ?? $record?->num_serie ?? '—');
                if ($record) {
                    $motivo = SafeDeleteService::verificar($record);
                    if ($motivo !== null) {
                        return new HtmlString('ID: ' . $idTxt . ' · ⚠️ ' . e($motivo));
                    }
                }

                return new HtmlString('ID: ' . $idTxt . ' · ' . e(SafeDeleteService::textoConfirmacion(Inventario::class)));
            })
            ->model(Inventario::class)
            ->record(function (array $arguments) {
                $id = $arguments['id'] ?? $arguments['record'] ?? null;

                return $id ? Inventario::find($id) : null;
            })
            ->using(function (?Inventario $record, DeleteAction $action): bool {
                if (! $record) {
                    return false;
                }

                $motivo = SafeDeleteService::verificar($record);
                if ($motivo !== null) {
                    Notification::make()
                        ->title('No se puede eliminar')
                        ->body($motivo)
                        ->danger()
                        ->persistent()
                        ->send();

                    $action->halt();

                    return false;
                }

                try {
                    return (bool) $record->delete();
                } catch (ValidationException $e) {
                    Notification::make()
                        ->title('No se puede eliminar')
                        ->body($e->getMessage())
                        ->danger()
                        ->persistent()
                        ->send();

                    $action->halt();

                    return false;
                } catch (QueryException) {
                    Notification::make()
                        ->title('No se puede eliminar')
                        ->body('El equipo está en uso por otros elementos del sistema.')
                        ->danger()
                        ->persistent()
                        ->send();

                    $action->halt();

                    return false;
                }
            })
            ->successNotification(fn (?Inventario $record) => Notification::make()
                ->title('Equipo enviado a la papelera')
                ->body(($record?->codigo ?: 'El equipo') . ' se envió a la papelera. Puedes restaurarlo.')
                ->success());
    }

    public function eliminarEquipo($id): void
    {
        $this->mountAction('eliminarEquipo', ['id' => $id, 'record' => $id]);
    }

    public function getViewData(): array
    {
        return array_merge(
            $this->obtenerEstadisticasAdmin(),
            $this->obtenerDatosTablaYEstadoComun()
        );
    }
}
