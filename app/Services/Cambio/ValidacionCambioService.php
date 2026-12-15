<?php

namespace App\Services\Cambio;

use App\Enums\EstadoInventario;
use App\Models\Area;
use App\Models\Departamento;
use App\Models\Proveedor;
use App\Models\Receptor;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;

/**
 * Valida, autoriza y normaliza parámetros de operaciones masivas de inventario (COD-02).
 */
class ValidacionCambioService
{
    public const ESTADOS_BLOQUEADOS = [
        EstadoInventario::DadoDeBaja->value,
        EstadoInventario::SolicitudDeBaja->value,
        EstadoInventario::EnMantenimiento->value,
        EstadoInventario::DevueltoAProveedor->value,
        EstadoInventario::CambioDeArea->value,
    ];

    /**
     * Estados que NO pueden entrar a baja masiva (G-14: permite "Devuelto a Proveedor" para rentados devueltos).
     */
    public const ESTADOS_BLOQUEADOS_PARA_BAJA = [
        EstadoInventario::DadoDeBaja->value,
        EstadoInventario::SolicitudDeBaja->value,
        EstadoInventario::EnMantenimiento->value,
        EstadoInventario::CambioDeArea->value,
    ];

    public static function esEstadoBloqueado(?string $estado): bool
    {
        return in_array(EstadoInventario::normalize($estado), self::ESTADOS_BLOQUEADOS, true);
    }

    public static function esEstadoBloqueadoParaBaja(?string $estado): bool
    {
        return in_array(EstadoInventario::normalize($estado), self::ESTADOS_BLOQUEADOS_PARA_BAJA, true);
    }

    /**
     * Valida permisos/estado y precarga catálogos compartidos para aplicarCambioMasivo().
     *
     * @return array<string, mixed>
     */
    public static function prepararContextoCambioMasivo(array $data, bool $esAdmin, ?int $userId): array
    {
        $nuevoEstado = ! empty($data['nuevo_estado'])
            ? EstadoInventario::normalize((string) $data['nuevo_estado'])
            : null;

        $estadosPermitidos = array_merge(
            array_keys(EstadoInventario::options()),
            ['Cambio de propiedad']
        );
        if ($nuevoEstado !== null && ! in_array($nuevoEstado, $estadosPermitidos, true)) {
            throw new AuthorizationException('Estado no permitido en cambio masivo.');
        }

        if (! $esAdmin) {
            if ($nuevoEstado === null && (! empty($data['nueva_area_id']) || ! empty($data['nuevo_departamento_id']))) {
                $nuevoEstado = EstadoInventario::CambioDeArea->value;
            }

            $estadosPermitidosSS = [
                EstadoInventario::CambioDeArea->value,
                EstadoInventario::SolicitudDeBaja->value,
                EstadoInventario::DadoDeBaja->value,
            ];
            if ($nuevoEstado === null || ! in_array($nuevoEstado, $estadosPermitidosSS, true)) {
                throw new AuthorizationException('No autorizado para aplicar este cambio masivo.');
            }
        }

        $nuevoDeptoId = ! empty($data['nuevo_departamento_id']) ? $data['nuevo_departamento_id'] : null;
        $nuevaAreaId = ! empty($data['nueva_area_id']) ? $data['nueva_area_id'] : null;
        $nuevoReceptorId = ! empty($data['nuevo_receptor_id']) ? $data['nuevo_receptor_id'] : null;
        $proveedorId = ! empty($data['proveedor_id']) ? $data['proveedor_id'] : null;
        $nuevoTipoPropiedad = ! empty($data['nuevo_tipo_propiedad']) ? $data['nuevo_tipo_propiedad'] : null;

        $estadosSinTipoPropiedad = [
            EstadoInventario::DadoDeBaja->value,
            EstadoInventario::SolicitudDeBaja->value,
            EstadoInventario::EnMantenimiento->value,
            EstadoInventario::Danado->value,
            EstadoInventario::DevueltoAProveedor->value,
        ];
        if (($nuevoEstado && in_array($nuevoEstado, $estadosSinTipoPropiedad, true)) || ! $esAdmin) {
            $nuevoTipoPropiedad = null;
        }

        $areaModel = $nuevaAreaId ? Area::find($nuevaAreaId) : null;
        $deptoDestinoId = $nuevoDeptoId ?: $areaModel?->id_departamento;

        return [
            'nuevo_estado' => $nuevoEstado,
            'depto_destino_id' => $deptoDestinoId,
            'nueva_area_id' => $nuevaAreaId,
            'nueva_aula' => ! empty($data['nueva_aula']) ? trim((string) $data['nueva_aula']) : null,
            'motivo_baja' => ! empty($data['motivo_baja']) ? $data['motivo_baja'] : 'Baja masiva',
            'descripcion_baja' => ! empty($data['descripcion_baja']) ? $data['descripcion_baja'] : 'Baja masiva',
            'descripcion_dano' => ! empty($data['descripcion_dano']) ? $data['descripcion_dano'] : null,
            'nivel_dano' => ! empty($data['nivel_dano']) ? $data['nivel_dano'] : 'Menor',
            'tipo_servicio' => ! empty($data['tipo_servicio']) ? $data['tipo_servicio'] : 'Preventivo',
            'descripcion_falla' => ! empty($data['descripcion_falla']) ? $data['descripcion_falla'] : 'Falla reportada en cambio masivo',
            'proveedor_id' => $proveedorId,
            'motivo_devolucion' => ! empty($data['motivo_devolucion']) ? $data['motivo_devolucion'] : 'Devolución masiva',
            'nuevo_tipo_propiedad' => $nuevoTipoPropiedad,
            'motivo' => ! empty($data['motivo']) ? $data['motivo'] : 'Cambio masivo',
            'area_model' => $areaModel,
            'depto_model' => $deptoDestinoId ? Departamento::find($deptoDestinoId) : null,
            'user_model' => $nuevoEstado === EstadoInventario::EnMantenimiento->value && $userId ? User::find($userId) : null,
            'proveedor_model' => $proveedorId ? Proveedor::find($proveedorId) : null,
            'receptor_model' => $nuevoReceptorId ? Receptor::find($nuevoReceptorId) : null,
        ];
    }

    public static function calcularPropiedadActual(Collection $equipos): string
    {
        $propiedades = $equipos->pluck('tipo_propiedad')->unique()->filter();
        if ($propiedades->count() === 0) {
            return 'Sin definir';
        }

        return $propiedades->count() === 1 ? (string) $propiedades->first() : 'Mixto';
    }
}
