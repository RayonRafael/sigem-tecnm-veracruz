<?php

namespace App\Services;

use App\Filament\Concerns\ConModalesBajaCambio;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\Inventario;
use App\Models\User;
use App\Services\Cambio\CambioEstadoService;
use App\Services\Cambio\ValidacionCambioService;
use App\Support\SigemReportExporter;
use Illuminate\Support\Facades\DB;

/**
 * Orquestador transaccional de cambios masivos en inventario (COD-02).
 */
class InventarioCambioService
{
    public static function resolverUsuarioId(): ?int
    {
        return auth()->id()
            ?? User::where('email', config('sigem.superadmin_email', 'admin@tecnm.edu.mx'))->value('id')
            ?? User::first()?->id;
    }

    /**
     * @return array{aplicados: int, omitidos: int}
     */
    public static function aplicarModificarTodos(array $selectedIds, array $data, bool $esAdmin, ?int $userId = null, ?string $fallbackValor = null): array
    {
        abort_unless($esAdmin, 403);

        $authUser = auth()->user();
        if ($authUser && ! $authUser->activo) {
            abort(403);
        }

        $userId ??= self::resolverUsuarioId();
        $campo = $data['campo_a_modificar'];
        $aplicados = 0;
        $omitidos = 0;

        $areaPreload = $campo === 'area' && ! empty($data['nueva_area_id']) ? Area::find($data['nueva_area_id']) : null;
        $deptoPreload = $campo === 'departamento' && ! empty($data['nuevo_departamento_id']) ? Departamento::find($data['nuevo_departamento_id']) : null;

        self::ejecutarConCacheDiferido(function () use ($selectedIds, $data, $campo, $esAdmin, $userId, $fallbackValor, $authUser, $areaPreload, $deptoPreload, &$aplicados, &$omitidos): void {
            $records = Inventario::whereIn('id_inventario', $selectedIds)->get();

            foreach ($records as $record) {
                if (($authUser && ! $authUser->can('update', $record)) || ValidacionCambioService::esEstadoBloqueado($record->estado)) {
                    $omitidos++;
                    continue;
                }

                if (CambioEstadoService::aplicarModificacionCampo($record, $campo, $data, $esAdmin, $userId, $fallbackValor, $areaPreload, $deptoPreload)) {
                    $aplicados++;
                }
            }
        });

        return ['aplicados' => $aplicados, 'omitidos' => $omitidos];
    }

    /**
     * @return array{aplicados: int, omitidos: int}
     */
    public static function aplicarCambioMasivo(array $selectedIds, array $data, bool $esAdmin, ?int $userId = null): array
    {
        $userId ??= self::resolverUsuarioId();
        $ctx = ValidacionCambioService::prepararContextoCambioMasivo($data, $esAdmin, $userId);

        $equipos = Inventario::with(['departamento', 'area'])->whereIn('id_inventario', $selectedIds)->get();
        $propiedadActual = ValidacionCambioService::calcularPropiedadActual($equipos);

        $aplicados = 0;
        $omitidos = 0;

        self::ejecutarConCacheDiferido(function () use ($equipos, $ctx, $esAdmin, $userId, $propiedadActual, &$aplicados, &$omitidos): void {
            foreach ($equipos as $record) {
                if (ValidacionCambioService::esEstadoBloqueado($record->estado)) {
                    $omitidos++;
                    continue;
                }

                // G-09: Excluir equipos no aprobados en solicitudes masivas de SS
                if (! $esAdmin && ($record->estado_registro !== 'Aprobado' || ! $record->aprobado)) {
                    $omitidos++;
                    continue;
                }

                if (CambioEstadoService::aplicarCambioRegistro($record, $ctx, $esAdmin, $userId, $propiedadActual)) {
                    $aplicados++;
                } else {
                    $omitidos++;
                }
            }
        });

        return ['aplicados' => $aplicados, 'omitidos' => $omitidos];
    }

    /**
     * @return array{aplicados: int, omitidos: int}
     */
    public static function aplicarBajaMasiva(array $selectedIds, array $data, bool $esAdmin, ?int $userId = null): array
    {
        $userId ??= self::resolverUsuarioId();
        $motivo = trim((string) ($data['motivo_baja'] ?? ''));
        if ($motivo === '') {
            throw new \InvalidArgumentException('El motivo de baja es obligatorio.');
        }

        $obs = ! empty($data['observaciones_baja']) ? $data['observaciones_baja'] : 'Baja masiva';
        $datosAdicionales = ConModalesBajaCambio::extraerDatosAdicionalesBaja($data);
        $aplicados = 0;
        $omitidos = 0;

        self::ejecutarConCacheDiferido(function () use ($selectedIds, $esAdmin, $userId, $motivo, $obs, $datosAdicionales, &$aplicados, &$omitidos): void {
            $records = Inventario::whereIn('id_inventario', $selectedIds)->get();

            foreach ($records as $record) {
                // G-14: Permitir "Devuelto a Proveedor" en baja masiva (único estado elegible para rentados)
                if (ValidacionCambioService::esEstadoBloqueadoParaBaja($record->estado)) {
                    $omitidos++;
                    continue;
                }

                // G-09: Excluir equipos no aprobados en baja masiva de SS
                if (! $esAdmin && ($record->estado_registro !== 'Aprobado' || ! $record->aprobado)) {
                    $omitidos++;
                    continue;
                }

                if ($esAdmin) {
                    $record->darBajaDirecta($motivo, $obs, $userId, $datosAdicionales);
                } else {
                    $record->solicitarBaja($motivo, $obs, $userId, $datosAdicionales);
                }

                $aplicados++;
            }
        });

        return ['aplicados' => $aplicados, 'omitidos' => $omitidos];
    }

    protected static function ejecutarConCacheDiferido(\Closure $operacion): void
    {
        SigemReportExporter::$deferCacheInvalidation = true;
        try {
            DB::transaction(function () use ($operacion): void {
                $operacion();

                DB::afterCommit(static function (): void {
                    SigemReportExporter::$deferCacheInvalidation = false;
                    SigemReportExporter::clearCache();
                });
            });
        } finally {
            SigemReportExporter::$deferCacheInvalidation = false;
        }
    }
}
