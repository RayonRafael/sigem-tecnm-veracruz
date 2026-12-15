<?php

namespace App\Filament\Resources\InventarioResource\Actions;

use App\Enums\EstadoInventario;
use App\Filament\Resources\InventarioResource;
use App\Models\Area;
use App\Models\Inventario;
use App\Models\MarcaMaterial;
use App\Models\Material;
use App\Models\Receptor;
use App\Models\Salon;
use App\Support\SigemUniqueValidator;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Tables;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class EditarEquipoAction
{
    public static function make(): Tables\Actions\EditAction
    {
        return Tables\Actions\EditAction::make()
            ->iconButton()
            ->tooltip('Modificar')
            ->extraAttributes(['title' => 'Modificar', 'class' => 'icon-btn'])
            ->modalHeading(fn (?Inventario $record) => '✏️ Editar equipo: ' . ($record?->material?->nombre ?? $record?->subtipo ?? 'equipo'))
            ->modalDescription(fn (?Inventario $record) => new HtmlString(
                'Modifica los datos del equipo seleccionado · ID: ' . e($record?->codigo ?? ('#' . $record?->id_inventario)) . ' · ' . e($record?->material?->tipo?->nombre ?? $record?->subtipo ?? 'General')
            ))
            ->slideOver()
            ->modalSubmitActionLabel('Guardar cambios')
            ->modalCancelActionLabel('Cancelar')
            ->mutateRecordDataUsing(fn (array $data, Inventario $record): array => InventarioResource::hidratarDatosEdicion($data, $record))
            ->using(fn (Inventario $record, array $data): Inventario => InventarioResource::guardarCambiosEquipo($record, $data))
            ->successNotificationTitle('Registro actualizado correctamente');
    }

    public static function obtenerTipoEquipoNormalizado(?Inventario $record = null, ?Forms\Get $get = null): string
    {
        if (! $record && $get) {
            $record = $get('record');
        }

        if (! $record) {
            $subtipo = strtolower(trim((string) ($get ? $get('subtipo') : '')));
            $nombre = strtolower(trim((string) ($get ? $get('nombre_equipo') : '')));
            $tipoMat = strtolower(trim((string) ($get ? $get('categoria_display') : '')));
            $combined = " {$subtipo} {$nombre} {$tipoMat} ";
            if (str_contains($combined, 'impresora') || str_contains($combined, 'multifuncional')) return 'imp';
            if (str_contains($combined, 'switch') || str_contains($combined, 'conmutador')) return 'swi';
            if (str_contains($combined, 'monitor') || str_contains($combined, 'pantalla')) return 'mon';
            if (str_contains($combined, 'all in one') || str_contains($combined, 'aio')) return 'aio';
            if (str_contains($combined, 'laptop') || str_contains($combined, 'notebook')) return 'lap';
            if (str_contains($combined, 'cpu') || str_contains($combined, 'computadora') || str_contains($combined, 'gabinete')) return 'cpu';

            return 'otro';
        }

        $subtipo = strtolower(trim((string) ($record->subtipo ?? '')));
        $matNombre = strtolower(trim((string) ($record->material?->nombre ?? '')));
        $matTipo = strtolower(trim((string) ($record->material?->tipo?->nombre ?? '')));
        $componente = strtolower(trim((string) ($record->especificaciones['componente'] ?? '')));
        $tipoEquipo = strtolower(trim((string) ($record->tipo_equipo ?? ($record->especificaciones['tipo_equipo'] ?? ''))));

        $combined = " {$subtipo} {$matNombre} {$matTipo} ";

        if (str_contains($combined, 'all in one') || str_contains($combined, 'all-in-one') || str_contains($combined, 'aio') || $tipoEquipo === 'aio') {
            return 'aio';
        }

        if (str_contains($combined, 'laptop') || str_contains($combined, 'notebook') || str_contains($combined, 'portátil') || str_contains($combined, 'portatil') || $tipoEquipo === 'lap') {
            return 'lap';
        }

        if (str_contains($combined, 'impresora') || str_contains($combined, 'multifuncional') || $tipoEquipo === 'imp' || filled($record->tipo_impresora) || isset($record->especificaciones['tipo_impresora'])) {
            return 'imp';
        }

        if (str_contains($combined, 'switch') || str_contains($combined, 'conmutador') || $tipoEquipo === 'swi' || isset($record->especificaciones['num_puertos'])) {
            return 'swi';
        }

        if (str_contains($combined, 'monitor') || str_contains($combined, 'pantalla') || $componente === 'mon' || $tipoEquipo === 'mon') {
            return 'mon';
        }

        if (
            str_contains($combined, 'teclado') || str_contains($combined, 'keyboard') || $componente === 'tec' || $tipoEquipo === 'tec'
            || str_contains($combined, 'mouse') || str_contains($combined, 'ratón') || str_contains($combined, 'raton') || $componente === 'mou' || $tipoEquipo === 'mou'
            || str_contains($combined, 'proyector') || str_contains($combined, 'cañón') || str_contains($combined, 'canon') || $tipoEquipo === 'proy'
            || str_contains($combined, 'no-break') || str_contains($combined, 'nobreak') || str_contains($combined, 'no break') || str_contains($combined, 'regulador') || str_contains($combined, 'ups') || $tipoEquipo === 'nob'
        ) {
            return 'periferico';
        }

        if (str_contains($combined, 'cpu') || str_contains($combined, 'gabinete') || str_contains($combined, 'computadora') || str_contains($combined, 'escritorio') || str_contains($combined, 'optiplex') || str_contains($combined, 'prodesk') || $componente === 'cpu' || $tipoEquipo === 'cpu' || $tipoEquipo === 'pc') {
            return 'cpu';
        }

        return 'otro';
    }

    public static function hidratarDatosEdicion(array $data, ?Inventario $record = null): array
    {
        if (! $record) {
            return $data;
        }

        $data['codigo'] = $record->codigo ?: ('#' . $record->id_inventario);
        $data['nombre_equipo'] = $record->material?->nombre ?? $record->subtipo ?? '';
        $data['marca'] = $record->especificaciones['marca']
            ?? $record->especificaciones['cpu_marca']
            ?? $record->material?->marca?->nombre
            ?? '';
        $data['departamento_id'] = $record->departamento_id ?? $record->area?->id_departamento;
        $data['id_receptor'] = $record->id_receptor ?? ($record->especificaciones['id_receptor'] ?? null);
        $data['aula'] = $record->aula
            ?? $record->salon?->nombre
            ?? ($record->especificaciones['aula'] ?? null)
            ?? (preg_match('/Aula\s+([A-Za-z0-9_-]+)/i', $record->ubicacion_fisica ?? '', $m) ? $m[1] : null)
            ?? '';
        $data['categoria_display'] = $record->material?->tipo?->nombre ?? $record->subtipo ?? 'General';
        $data['especificacion_texto'] = $record->especificacion_texto ?? ($record->especificaciones['especificaciones'] ?? '');
        $data['procesador'] = $record->procesador ?? ($record->especificaciones['procesador'] ?? '');
        $data['ram'] = $record->ram ?? ($record->especificaciones['ram'] ?? '');
        $data['disco'] = $record->disco ?? ($record->especificaciones['disco'] ?? '');
        $data['sistema_operativo'] = $record->sistema_operativo ?? ($record->especificaciones['sistema_operativo'] ?? '');
        $data['tipo_impresora'] = $record->tipo_impresora ?? ($record->especificaciones['tipo_impresora'] ?? '—');
        $data['num_puertos'] = $record->especificaciones['num_puertos'] ?? '—';
        $data['ip_address'] = $record->ip_address ?? ($record->especificaciones['ip_address'] ?? '');
        $data['mac_address'] = $record->mac_address ?? ($record->especificaciones['mac_address'] ?? '');
        $data['observaciones_adicionales'] = $record->observaciones_generales ?? '';
        $data['renta_fecha_fin'] = $record->tipo_propiedad === 'Rentado'
            ? ($record->especificaciones['renta_fecha_fin'] ?? $record->fecha_fin_renta?->format('Y-m-d'))
            : null;

        return $data;
    }

    public static function guardarCambiosEquipo(Inventario $record, array $data): Inventario
    {
        if (array_key_exists('num_serie', $data) && filled($data['num_serie'])) {
            $errorSn = SigemUniqueValidator::validarSerieInventario((string) $data['num_serie'], $record->getKey());
            if ($errorSn !== null) {
                throw ValidationException::withMessages(['num_serie' => $errorSn]);
            }
        }

        // Bloquear edición directa de departamento/área cuando el equipo ya tiene área asignada
        if (filled($record->area_id)) {
            if (array_key_exists('area_id', $data)) {
                $nuevaAreaId = filled($data['area_id']) ? (int) $data['area_id'] : null;
                if ($nuevaAreaId !== (int) $record->area_id) {
                    Notification::make()
                        ->danger()
                        ->title('No se puede cambiar el área directamente')
                        ->body('Usa la acción "Cambio de área" para registrar motivo y generar el formato oficial.')
                        ->send();

                    throw ValidationException::withMessages([
                        'area_id' => ['Usa la acción "Cambio de área" para registrar motivo y generar el formato oficial.'],
                    ]);
                }
            }

            if (array_key_exists('departamento_id', $data)) {
                $nuevoDeptoId = filled($data['departamento_id']) ? (int) $data['departamento_id'] : null;
                $deptoActual = $record->departamento_id
                    ? (int) $record->departamento_id
                    : ($record->area?->id_departamento ? (int) $record->area->id_departamento : null);
                if ($deptoActual !== null && $nuevoDeptoId !== $deptoActual) {
                    Notification::make()
                        ->danger()
                        ->title('No se puede cambiar el departamento directamente')
                        ->body('Usa la acción "Cambio de área" para registrar motivo y generar el formato oficial.')
                        ->send();

                    throw ValidationException::withMessages([
                        'departamento_id' => ['Usa la acción "Cambio de área" para registrar motivo y generar el formato oficial.'],
                    ]);
                }
            }
        }

        // E-02: Bloquear bypass de flujos (Baja / Mantenimiento) y cambio de estado por SS en servidor
        if (array_key_exists('estado', $data) && filled($data['estado'])) {
            $nuevoEstado = EstadoInventario::normalize((string) $data['estado']);
            $estadoActual = EstadoInventario::normalize((string) $record->estado);

            $user = auth()->user();
            if ($user && $user->esServicioSocial() && ! $user->esAdmin() && $nuevoEstado !== $estadoActual) {
                throw ValidationException::withMessages([
                    'estado' => ['Solo el Administrador puede cambiar el estado del equipo.'],
                ]);
            }

            $estadosProhibidos = [
                EstadoInventario::DadoDeBaja->value,
                EstadoInventario::SolicitudDeBaja->value,
                EstadoInventario::EnMantenimiento->value,
            ];

            if (in_array($nuevoEstado, $estadosProhibidos, true) && ! in_array($estadoActual, $estadosProhibidos, true)) {
                throw ValidationException::withMessages([
                    'estado' => ['Para dar de baja un equipo usa el flujo de "Dar de baja". Para enviarlo a mantenimiento, crea un reporte de mantenimiento.'],
                ]);
            }

            // FN-14: Bloquear "Devuelto a Proveedor" si el equipo no es Rentado (validación en servidor)
            $tipoPropiedadFinal = $data['tipo_propiedad'] ?? $record->tipo_propiedad ?? 'Propio';
            if ($nuevoEstado === EstadoInventario::DevueltoAProveedor->value && $tipoPropiedadFinal !== 'Rentado') {
                throw ValidationException::withMessages([
                    'estado' => ['Solo los equipos rentados pueden marcarse como "Devuelto a Proveedor".'],
                ]);
            }

            $data['estado'] = $nuevoEstado;
        }

        return DB::transaction(function () use ($record, $data) {
            // 1. Nombre y Marca en el registro de inventario
            $nuevoNombre = null;
            if (isset($data['nombre_equipo']) && filled($data['nombre_equipo'])) {
                $nuevoNombre = trim((string) $data['nombre_equipo']);
                $record->subtipo = substr($nuevoNombre, 0, 100);
            }

            $marcaModel = null;
            if (isset($data['marca']) && filled($data['marca'])) {
                $nuevaMarca = trim((string) $data['marca']);
                $specs = $record->especificaciones ?? [];
                $specs['marca'] = $nuevaMarca;
                $record->especificaciones = $specs;

                $marcaModel = SigemUniqueValidator::buscarPorValorNormalizado(MarcaMaterial::class, 'nombre', $nuevaMarca);
                if ($marcaModel instanceof MarcaMaterial) {
                    if ($marcaModel->trashed()) {
                        throw ValidationException::withMessages([
                            'marca' => ["La marca \"{$marcaModel->nombre}\" está en la Papelera. Restáurala desde Configuración → Papelera o elige otra."],
                        ]);
                    }
                    $specs['marca'] = $marcaModel->nombre;
                    $record->especificaciones = $specs;
                } else {
                    $marcaModel = MarcaMaterial::create(['nombre' => $nuevaMarca]);
                }
            }

            // 2. Actualizar Material sin afectar otros equipos que compartan id_producto (FIX INT-01)
            $cambioMaterial = $nuevoNombre !== null
                || $marcaModel !== null
                || (isset($data['modelo']) && filled($data['modelo']));

            if ($record->material && $cambioMaterial) {
                $targetNombre = $nuevoNombre ?? $record->material->nombre;
                $targetMarcaId = $marcaModel ? $marcaModel->id_marca : $record->material->id_marca;
                $targetModelo = (isset($data['modelo']) && filled($data['modelo']))
                    ? trim((string) $data['modelo'])
                    : ($record->modelo ?? $record->material->modelo);

                $compartido = Inventario::withTrashed()
                    ->where('id_producto', $record->id_producto)
                    ->where('id_inventario', '!=', $record->id_inventario)
                    ->exists();

                if ($compartido) {
                    $queryMat = Material::withTrashed()
                        ->where('nombre', substr($targetNombre, 0, 150))
                        ->where('id_marca', $targetMarcaId);

                    if ($targetModelo !== null && $targetModelo !== '') {
                        $queryMat->where('modelo', substr($targetModelo, 0, 100));
                    } else {
                        $queryMat->whereNull('modelo');
                    }

                    $nuevoMaterial = $queryMat->first();
                    if ($nuevoMaterial && $nuevoMaterial->trashed()) {
                        throw ValidationException::withMessages([
                            'nombre_equipo' => ["El material \"{$nuevoMaterial->nombre}\" está en la Papelera. Restáuralo desde Configuración → Papelera o usa otro nombre."],
                        ]);
                    } elseif (! $nuevoMaterial) {
                        $nuevoMaterial = Material::create([
                            'nombre' => substr($targetNombre, 0, 150),
                            'id_marca' => $targetMarcaId,
                            'modelo' => $targetModelo ? substr($targetModelo, 0, 100) : null,
                            'id_tipodematerial' => $record->material->id_tipodematerial,
                            'id_unidad' => $record->material->id_unidad,
                            'requiere_control_individual' => $record->material->requiere_control_individual ?? true,
                            'stock_minimo' => $record->material->stock_minimo ?? 0,
                        ]);
                    }

                    $record->id_producto = $nuevoMaterial->id_producto;
                    $record->setRelation('material', $nuevoMaterial);
                    $data['id_producto'] = $nuevoMaterial->id_producto;
                } else {
                    $record->material->update([
                        'nombre' => substr($targetNombre, 0, 150),
                        'id_marca' => $targetMarcaId,
                        'modelo' => $targetModelo ? substr($targetModelo, 0, 100) : null,
                    ]);
                }
            }

            // 3. Aula (columna física + especificaciones + sincronización limpia de salon_id)
            if (array_key_exists('aula', $data)) {
                $nuevaAula = filled($data['aula']) ? trim((string) $data['aula']) : null;
                $record->aula = $nuevaAula;
                $data['aula'] = $nuevaAula;

                $specs = $record->especificaciones ?? [];
                if ($nuevaAula !== null) {
                    $specs['aula'] = $nuevaAula;
                } else {
                    unset($specs['aula']);
                }
                $record->especificaciones = $specs;

                $targetAreaId = $data['area_id'] ?? $record->area_id;
                if ($targetAreaId && $nuevaAula !== null) {
                    $salon = Salon::where('area_id', $targetAreaId)
                        ->where('nombre', $nuevaAula)
                        ->first();
                    $record->salon_id = $salon?->id;
                } else {
                    $record->salon_id = null;
                }
            }

            // 4. IP & MAC
            if (isset($data['ip_address'])) {
                $record->ip_address = $data['ip_address'];
                $specs = $record->especificaciones ?? [];
                $specs['ip_address'] = $data['ip_address'];
                $record->especificaciones = $specs;
            }
            if (isset($data['mac_address'])) {
                $record->mac_address = $data['mac_address'];
                $specs = $record->especificaciones ?? [];
                $specs['mac_address'] = $data['mac_address'];
                $record->especificaciones = $specs;
            }

            // 5. Departamento, Área y Receptor (E-01 + E-09)
            if (array_key_exists('departamento_id', $data)) {
                $record->departamento_id = filled($data['departamento_id']) ? (int) $data['departamento_id'] : null;
            }
            if (array_key_exists('area_id', $data)) {
                $nuevaAreaId = filled($data['area_id']) ? (int) $data['area_id'] : null;
                if ($nuevaAreaId !== null && $nuevaAreaId !== (int) $record->area_id) {
                    $record->fecha_cambio_area = now();
                }
                $record->area_id = $nuevaAreaId;
                if ($nuevaAreaId !== null) {
                    $area = Area::find($nuevaAreaId);
                    if ($area && $area->id_departamento) {
                        $record->departamento_id = $area->id_departamento;
                    }
                } else {
                    $record->salon_id = null;
                }
            }
            if (array_key_exists('id_receptor', $data)) {
                $specs = $record->especificaciones ?? [];
                if (filled($data['id_receptor'])) {
                    $receptorId = (int) $data['id_receptor'];
                    $record->id_receptor = $receptorId;
                    $receptor = Receptor::find($receptorId);
                    if ($receptor) {
                        $specs['id_receptor'] = $receptor->id_receptor;
                        $specs['receptor_nombre'] = $receptor->nombre_completo;
                    }
                } else {
                    $record->id_receptor = null;
                    unset($specs['id_receptor'], $specs['receptor_nombre']);
                }
                $record->especificaciones = $specs;
                unset($data['id_receptor']);
            }

            // 6. Datos técnicos, modelo y número de serie
            $specs = $record->especificaciones ?? [];
            foreach (['num_serie', 'modelo', 'procesador', 'ram', 'disco', 'sistema_operativo'] as $campo) {
                if (array_key_exists($campo, $data)) {
                    $val = filled($data[$campo]) ? trim((string) $data[$campo]) : null;
                    $record->{$campo} = $val;
                    if ($val !== null) {
                        $specs[$campo] = $val;
                    } else {
                        unset($specs[$campo]);
                    }
                }
            }
            $record->especificaciones = $specs;

            // 7. Observaciones adicionales (FIX INT-11)
            if (array_key_exists('observaciones_adicionales', $data)) {
                $record->observaciones_generales = $data['observaciones_adicionales'] ?? null;
                unset($data['observaciones_adicionales']);
            }

            // 7b. Seguimiento de renta (3 años máximo, guardado en especificaciones sin migración)
            $tipoPropFinal = $data['tipo_propiedad'] ?? $record->tipo_propiedad;
            $specs = $record->especificaciones ?? [];
            if ($tipoPropFinal === 'Propio') {
                unset($specs['renta_fecha_fin']);
                $record->fecha_fin_renta = null;
                $record->fecha_inicio_renta = null;
                $record->observaciones_renta = null;
                if (($data['tipo_propiedad'] ?? null) === 'Propio' && $record->getOriginal('tipo_propiedad') === 'Rentado') {
                    $record->id_proveedor = null;
                    unset($data['id_proveedor']);
                }
                unset($data['fecha_inicio_renta'], $data['observaciones_renta']);
            } elseif ($tipoPropFinal === 'Rentado') {
                if (array_key_exists('renta_fecha_fin', $data) && filled($data['renta_fecha_fin'])) {
                    $finStr = Carbon::parse($data['renta_fecha_fin'])->format('Y-m-d');
                    $specs['renta_fecha_fin'] = $finStr;
                    $record->fecha_fin_renta = $finStr;
                } elseif (empty($specs['renta_fecha_fin']) && ! $record->fecha_fin_renta) {
                    $fechaRegRef = $data['fecha_registro'] ?? $record->fecha_registro ?? now();
                    $finStr = Carbon::parse($fechaRegRef)->addYears(3)->format('Y-m-d');
                    $specs['renta_fecha_fin'] = $finStr;
                    $record->fecha_fin_renta = $finStr;
                }
            }
            $record->especificaciones = $specs;
            unset($data['renta_fecha_fin']);

            // 8. Fill other allowable fields
            $record->fill($data);
            $record->save();

            return $record;
        });
    }
}
