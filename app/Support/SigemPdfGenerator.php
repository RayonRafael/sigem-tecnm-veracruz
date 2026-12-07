<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SigemPdfGenerator
{
    /** @var array<string, ?string> */
    private static array $logoCache = [];
    /**
     * Instancia y configura DomPDF con los defaults institucionales de SIGEM.
     */
    protected static function crearPdf(string $vista, array $datos): \Barryvdh\DomPDF\PDF
    {
        $config = $datos['config'] ?? self::datosInstitucionales();

        $pdf = Pdf::loadView($vista, $datos);
        $pdf->setPaper(
            $config['pdf']['tamaño'] ?? 'letter',
            $config['pdf']['orientacion'] ?? 'portrait'
        );
        $pdf->setOption('isRemoteEnabled', false);
        $pdf->setOption('enable_font_subsetting', true);

        return $pdf;
    }

    /**
     * Genera un PDF desde una vista Blade con configuración institucional.
     */
    public static function generar(string $vista, array $datos = [], ?string $nombreArchivo = null): \Barryvdh\DomPDF\PDF
    {
        $config = self::datosInstitucionales();

        return self::crearPdf($vista, array_merge($datos, [
            'config' => $config,
        ]));
    }

    /**
     * Envía un PDF como StreamedResponse compatible con descargas de Livewire y navegador.
     */
    protected static function descargarPdf(\Barryvdh\DomPDF\PDF $pdf, string $nombreArchivo): StreamedResponse
    {
        $contenido = $pdf->output();

        return response()->streamDownload(function () use ($contenido): void {
            echo $contenido;
        }, $nombreArchivo, [
            'Content-Type' => 'application/pdf',
        ]);
    }

    /**
     * Genera y descarga un PDF.
     */
    public static function descargar(string $vista, array $datos, string $nombreArchivo): StreamedResponse
    {
        $pdf = self::generar($vista, $datos, $nombreArchivo);

        return self::descargarPdf($pdf, $nombreArchivo . '.pdf');
    }

    /**
     * Genera un PDF multipágina (1 página por cada registro).
     */
    public static function generarMultipagina(string $vista, array $registros, string $nombreArchivo): StreamedResponse
    {
        $config = self::datosInstitucionales();

        $pdf = self::crearPdf($vista, [
            'registros' => $registros,
            'config' => $config,
        ]);

        return self::descargarPdf($pdf, $nombreArchivo . '.pdf');
    }

    /**
     * Obtiene los datos institucionales con jefe de departamento desde BD.
     */
    public static function datosInstitucionales(): array
    {
        $config = config('sigem');

        // Buscar jefe del Centro de Cómputo desde BD
        try {
            $departamento = \App\Models\Departamento::where('nombre', 'Centro de Cómputo')->first()
                ?? \App\Models\Departamento::where('nombre', 'Centro de Computo')->first();
            if ($departamento && $departamento->encargado) {
                $config['centro_computo']['jefe'] = $departamento->encargado;
            }
        } catch (\Throwable $e) {
            Log::warning('SigemPdfGenerator::datosInstitucionales error al consultar departamento: ' . $e->getMessage());
        }

        return $config;
    }

    /**
     * Convierte un recurso de imagen local (en public/) en Data URI Base64 para DomPDF,
     * usando caché estático por proceso para evitar lecturas repetidas a disco (PER-09).
     */
    public static function logoDataUri(string $rutaRelativa): ?string
    {
        if (array_key_exists($rutaRelativa, self::$logoCache)) {
            return self::$logoCache[$rutaRelativa];
        }

        $ruta = public_path($rutaRelativa);
        if (! File::exists($ruta)) {
            return self::$logoCache[$rutaRelativa] = null;
        }

        $extension = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
        $mime = match ($extension) {
            'svg' => 'image/svg+xml',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'image/png',
        };

        return self::$logoCache[$rutaRelativa] = 'data:' . $mime . ';base64,' . base64_encode(File::get($ruta));
    }

    /**
     * Construye los datos reales para el Formato 2: Solicitud-Orden de Trabajo de Mantenimiento.
     */
    public static function datosOrdenTrabajo(\App\Models\Mantenimiento $mantenimiento): array
    {
        $mantenimiento->loadMissing(['inventario.departamento', 'inventario.area.departamento', 'usuarioSolicita']);

        $config = self::datosInstitucionales();

        // Departamento del equipo (dinámico desde BD)
        $departamento = $mantenimiento->inventario?->departamento?->nombre
            ?? $mantenimiento->inventario?->area?->departamento?->nombre
            ?? $mantenimiento->inventario?->area?->nombre
            ?? '—';

        // Solicitante (usuario que solicita o encargado del departamento)
        $solicitante = '';
        if ($mantenimiento->usuarioSolicita) {
            $solicitante = self::unirNombre(
                $mantenimiento->usuarioSolicita->name,
                $mantenimiento->usuarioSolicita->apellido_paterno,
                $mantenimiento->usuarioSolicita->apellido_materno
            );
        }
        if ($solicitante === '' && $mantenimiento->inventario?->departamento?->encargado) {
            $solicitante = $mantenimiento->inventario->departamento->encargado;
        }

        return array_merge([
            'config' => $config,
            'departamento' => $departamento,
            'area' => $mantenimiento->inventario?->area?->nombre ?? '—',
            'receptor' => $mantenimiento->inventario?->receptor_nombre ?: '—',
            'solicitante' => $solicitante,
            'fecha' => self::formatearFechaPdf($mantenimiento->fecha_solicitud),
            'hora' => $mantenimiento->created_at ? $mantenimiento->created_at->format('H:i') : now()->format('H:i'),
            'tipoPropiedad' => $mantenimiento->inventario?->tipo_propiedad ?? 'Propio',
            'descripcion_falla' => $mantenimiento->descripcion_falla ?: '—',
        ], self::logosInstitucionales($config));
    }

    /**
     * Une partes no vacías de un nombre propio en una sola cadena.
     */
    protected static function unirNombre(?string ...$partes): string
    {
        return trim(collect($partes)->filter(fn ($v) => filled($v))->implode(' '));
    }

    /**
     * Formatea una fecha a dd/mm/YYYY con fallback a la fecha actual.
     */
    protected static function formatearFechaPdf(mixed $fecha): string
    {
        return filled($fecha)
            ? \Carbon\Carbon::parse($fecha)->format('d/m/Y')
            : now()->format('d/m/Y');
    }

    /**
     * Genera el PDF del Formato 2: Solicitud-Orden de Trabajo de Mantenimiento.
     */
    public static function generarOrdenTrabajo(\App\Models\Mantenimiento $mantenimiento): \Barryvdh\DomPDF\PDF
    {
        return self::crearPdf('pdf.formato-orden-trabajo', self::datosOrdenTrabajo($mantenimiento));
    }

    /**
     * Descarga el Formato 2.
     */
    public static function descargarOrdenTrabajo(\App\Models\Mantenimiento $mantenimiento): StreamedResponse
    {
        $pdf = self::generarOrdenTrabajo($mantenimiento);

        return self::descargarPdf($pdf, 'orden-trabajo-' . $mantenimiento->id_mantenimiento . '.pdf');
    }

    /**
     * Construye los datos reales para el Formato 3: Lista de Verificación de Mantenimiento.
     */
    public static function datosListaVerificacion(\App\Models\Mantenimiento $mantenimiento): array
    {
        $mantenimiento->loadMissing(['inventario.area.departamento', 'inventario.departamento']);

        $config = self::datosInstitucionales();

        $jefeCentroComputo = filled($config['centro_computo']['jefe'] ?? null)
            ? $config['centro_computo']['jefe']
            : '—';

        $subdireccion = filled($config['subdireccion']['nombre'] ?? null)
            ? $config['subdireccion']['nombre']
            : '—';

        $jefeSubdireccion = filled($config['subdireccion']['responsable'] ?? null)
            ? $config['subdireccion']['responsable']
            : '—';

        $fecha = self::formatearFechaPdf($mantenimiento->fecha_fin ?: $mantenimiento->fecha_solicitud);
        $hora = $mantenimiento->created_at ? $mantenimiento->created_at->format('H:i') : now()->format('H:i');

        $espacioRevisado = filled($mantenimiento->inventario?->area?->nombre)
            ? $mantenimiento->inventario->area->nombre
            : 'Mantenimiento y Equipo';

        $departamento = $mantenimiento->inventario?->departamento?->nombre
            ?? $mantenimiento->inventario?->area?->departamento?->nombre
            ?? '—';

        $receptor = $mantenimiento->inventario?->receptor_nombre ?: '—';
        $tipoPropiedad = $mantenimiento->inventario?->tipo_propiedad ?? 'Propio';

        $hallazgo = collect([
            $mantenimiento->descripcion_trabajo,
            $mantenimiento->observaciones,
            $mantenimiento->descripcion_falla,
        ])->first(fn ($valor) => filled($valor)) ?? '—';

        $atendidoSi = $mantenimiento->estado === 'Completado';

        $nombreTecnico = filled($mantenimiento->nombre_tecnico)
            ? $mantenimiento->nombre_tecnico
            : '—';

        return array_merge([
            'config' => $config,
            'jefeCentroComputo' => $jefeCentroComputo,
            'subdireccion' => $subdireccion,
            'jefeSubdireccion' => $jefeSubdireccion,
            'fecha' => $fecha,
            'hora' => $hora,
            'espacioRevisado' => $espacioRevisado,
            'departamento' => $departamento,
            'receptor' => $receptor,
            'tipoPropiedad' => $tipoPropiedad,
            'hallazgo' => $hallazgo,
            'atendidoSi' => $atendidoSi,
            'nombreTecnico' => $nombreTecnico,
        ], self::logosInstitucionales($config));
    }

    /**
     * Genera el PDF del Formato 3: Lista de Verificación de Mantenimiento.
     */
    public static function generarListaVerificacion(\App\Models\Mantenimiento $mantenimiento): \Barryvdh\DomPDF\PDF
    {
        return self::crearPdf('pdf.formato-lista-verificacion', self::datosListaVerificacion($mantenimiento));
    }

    /**
     * Descarga el Formato 3.
     */
    public static function descargarListaVerificacion(\App\Models\Mantenimiento $mantenimiento): StreamedResponse
    {
        $pdf = self::generarListaVerificacion($mantenimiento);

        return self::descargarPdf($pdf, 'lista-verificacion-' . $mantenimiento->id_mantenimiento . '.pdf');
    }

    /**
     * Construye los datos reales para el Formato 1: Entrega de Equipo/Bien.
     */
    public static function datosActaEntrega(
        \App\Models\Solicitud $solicitud,
        ?\App\Models\DetalleSolicitud $detalle = null
    ): array {
        $solicitud->loadMissing([
            'receptor.area.departamento',
            'usuario',
            'autorizadoPor',
            'detalles.inventario.material.marca',
            'detalles.inventario.area.departamento',
            'detalles.inventario.departamento',
            'detalles.material.marca',
        ]);

        $config = self::datosInstitucionales();
        $detalle = $detalle ?? $solicitud->detalles->first();
        $inventario = $detalle?->inventario;
        $material = $inventario?->material ?? $detalle?->material;

        $bienEntrega = self::unirNombre($material?->nombre, $inventario?->codigo) ?: '—';

        $receptor = $solicitud->receptor;
        $unidadOrganica = $receptor
            ? (self::unirNombre($receptor->nombre, $receptor->apellido_paterno, $receptor->apellido_materno) ?: '—')
            : '—';

        $departamento = $inventario?->departamento?->nombre
            ?? $inventario?->area?->departamento?->nombre
            ?? $receptor?->area?->departamento?->nombre
            ?? $receptor?->departamento
            ?? '—';

        $area = $inventario?->area?->nombre
            ?? $receptor?->area?->nombre
            ?? '—';

        $tipoPropiedad = $inventario?->tipo_propiedad ?? 'Propio';

        $fecha = self::formatearFechaPdf($solicitud->fecha_solicitud ?: $inventario?->fecha_asignacion);
        $hora = $solicitud->created_at
            ? $solicitud->created_at->format('H:i')
            : now()->format('H:i');

        $descripcion = collect([
            $inventario?->especificacion_texto,
            $material?->descripcion,
            $inventario?->subtipo,
        ])->first(fn ($valor) => filled($valor)) ?? '—';

        $marca = $material?->marca?->nombre
            ?? (is_array($inventario?->especificaciones) ? ($inventario->especificaciones['marca'] ?? null) : null);
        $modelo = $inventario?->modelo ?: $material?->modelo;
        $numSerie = $inventario?->num_serie ?: 'S/N';
        $marcaModeloSerie = self::unirNombre($marca, $modelo, $numSerie) ?: '—';

        $observaciones = collect([
            $solicitud->observaciones,
            $inventario?->observaciones_generales,
        ])->first(fn ($valor) => filled($valor)) ?? '—';

        $usuarioEntrega = auth()->user() ?? $solicitud->autorizadoPor ?? $solicitud->usuario;
        $nombreEntrega = $usuarioEntrega
            ? (self::unirNombre($usuarioEntrega->name, $usuarioEntrega->apellido_paterno, $usuarioEntrega->apellido_materno) ?: '—')
            : '—';

        return array_merge([
            'config' => $config,
            'bienEntrega' => $bienEntrega,
            'unidadOrganica' => $unidadOrganica,
            'departamento' => $departamento,
            'area' => $area,
            'tipoPropiedad' => $tipoPropiedad,
            'fecha' => $fecha,
            'hora' => $hora,
            'descripcion' => $descripcion,
            'marcaModeloSerie' => $marcaModeloSerie,
            'observaciones' => $observaciones,
            'nombreEntrega' => $nombreEntrega,
            'nombreRecepcion' => $unidadOrganica,
        ], self::logosInstitucionales($config));
    }

    /**
     * Resuelve los Data URIs de los logos institucionales para formatos PDF.
     */
    protected static function logosInstitucionales(array $config): array
    {
        return [
            'logoSep' => self::logoDataUri($config['logos']['sep'] ?? 'images/sep-logo.png'),
            'logoTecnm' => self::logoDataUri($config['logos']['tecnm'] ?? 'images/tecnm-logo.png'),
            'logoItv' => self::logoDataUri($config['logos']['itv'] ?? 'images/itv-logo.png'),
            'logoIso9001' => self::logoDataUri($config['logos']['iso_9001'] ?? 'images/iso-9001.png'),
            'logoIso14001' => self::logoDataUri($config['logos']['iso_14001'] ?? 'images/iso-14001.png'),
            'logoEducacion' => self::logoDataUri($config['logos']['educacion'] ?? 'images/logo-educacion-sep.png'),
            'logoBandera' => self::logoDataUri($config['logos']['bandera'] ?? 'images/bandera-mexico.png'),
            'logoMargaritaMaza' => self::logoDataUri($config['logos']['margarita_maza'] ?? 'images/margarita-maza-2026.png'),
            'logoCertificaciones' => self::logoDataUri($config['logos']['certificaciones'] ?? 'images/logos-certificaciones.png'),
        ];
    }

    /**
     * Genera el PDF del Formato 1: Entrega de Equipo/Bien.
     */
    public static function generarActaEntrega(
        \App\Models\Solicitud $solicitud,
        ?\App\Models\DetalleSolicitud $detalle = null
    ): \Barryvdh\DomPDF\PDF {
        return self::crearPdf('pdf.formato-entrega', self::datosActaEntrega($solicitud, $detalle));
    }

    /**
     * Descarga el Formato 1.
     */
    public static function descargarActaEntrega(
        \App\Models\Solicitud $solicitud,
        ?\App\Models\DetalleSolicitud $detalle = null
    ): StreamedResponse {
        $pdf = self::generarActaEntrega($solicitud, $detalle);

        return self::descargarPdf($pdf, 'acta-entrega-' . $solicitud->id_solicitud . '.pdf');
    }

    /**
     * Construye los datos reales para el Formato 4: Trámite de Baja (lote o individual).
     *
     * @param  iterable<\App\Models\Inventario>  $inventarios
     */
    public static function datosFormatosBaja($inventarios): array
    {
        $registros = $inventarios instanceof \Illuminate\Support\Collection
            ? $inventarios
            : collect($inventarios);

        if ($registros instanceof \Illuminate\Database\Eloquent\Collection) {
            $registros->loadMissing(['departamento', 'area.departamento', 'material.marca']);
        } else {
            $soloModelos = $registros
                ->filter(fn ($item): bool => $item instanceof \App\Models\Inventario)
                ->values()
                ->all();

            if (! empty($soloModelos)) {
                \Illuminate\Database\Eloquent\Collection::make($soloModelos)
                    ->loadMissing(['departamento', 'area.departamento', 'material.marca']);
            }
        }

        $config = self::datosInstitucionales();

        return array_merge([
            'config' => $config,
            'registros' => $registros,
        ], self::logosInstitucionales($config));
    }

    /**
     * Genera el PDF del Formato 4: Trámite de Baja (individual — 1 página).
     */
    public static function generarFormatoBaja(\App\Models\Inventario $inventario): \Barryvdh\DomPDF\PDF
    {
        return self::generarFormatosBaja(collect([$inventario]));
    }

    /**
     * Genera el PDF del Formato 4: Trámite de Baja (lote multipágina: 1 página por bien).
     *
     * @param  iterable<\App\Models\Inventario>  $inventarios
     */
    public static function generarFormatosBaja($inventarios): \Barryvdh\DomPDF\PDF
    {
        return self::crearPdf('pdf.formato-baja', self::datosFormatosBaja($inventarios));
    }

    /**
     * Descarga el Formato 4 (individual).
     */
    public static function descargarFormatoBaja(\App\Models\Inventario $inventario): StreamedResponse
    {
        $pdf = self::generarFormatoBaja($inventario);
        $codigo = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($inventario->codigo ?: $inventario->num_serie ?: $inventario->id_inventario));

        return self::descargarPdf($pdf, 'tramite-baja-' . trim((string) $codigo, '-') . '.pdf');
    }

    /**
     * Descarga el Formato 4 (lote multipágina).
     *
     * @param  iterable<\App\Models\Inventario>  $inventarios
     */
    public static function descargarFormatosBajaLote($inventarios): StreamedResponse
    {
        $pdf = self::generarFormatosBaja($inventarios);

        return self::descargarPdf($pdf, 'tramites-baja-lote.pdf');
    }

    /**
     * Construye los datos reales para el Formato de Cambio de Área.
     */
    public static function datosCambioArea(
        \App\Models\Inventario $inventario,
        ?string $motivo = null,
        ?string $destinatarioNombre = null,
        ?string $destinatarioCargo = null,
        ?array $camposSeleccionados = null
    ): array {
        $inventario->loadMissing([
            'departamento',
            'area.departamento',
            'material.marca',
            'material.tipo',
            'salon',
        ]);

        $config = self::datosInstitucionales();
        $specs = is_array($inventario->especificaciones) ? $inventario->especificaciones : [];

        // Si tiene componentes asociados a la misma estación física, incluirlos en la tabla
        $equipos = collect();
        if (filled($inventario->estacion)) {
            $equipos = \App\Models\Inventario::where('estacion', $inventario->estacion)
                ->with(['material.marca', 'material.tipo'])
                ->get();
        }
        if ($equipos->isEmpty()) {
            $equipos = collect([$inventario]);
        }

        // Origen y Destino
        $solicitudUbicacion = is_array($inventario->ubicacion_solicitada) ? $inventario->ubicacion_solicitada : [];
        if (! empty($solicitudUbicacion['departamento_id']) || ! empty($solicitudUbicacion['area_id'])) {
            $origenDeptoObj = $inventario->departamento ?? $inventario->area?->departamento;
            $origenAreaObj = $inventario->area;

            $destinoDeptoObj = ! empty($solicitudUbicacion['departamento_id'])
                ? \App\Models\Departamento::find($solicitudUbicacion['departamento_id'])
                : null;
            $destinoAreaObj = ! empty($solicitudUbicacion['area_id'])
                ? \App\Models\Area::with('departamento')->find($solicitudUbicacion['area_id'])
                : null;
            if (! $destinoDeptoObj && $destinoAreaObj) {
                $destinoDeptoObj = $destinoAreaObj->departamento;
            }
        } else {
            $destinoDeptoObj = $inventario->departamento ?? $inventario->area?->departamento;
            $destinoAreaObj = $inventario->area;
            $origenDeptoObj = null;
            $origenAreaObj = null;
        }

        $origenDepto = $specs['cambio_origen_depto']
            ?? $origenDeptoObj?->nombre
            ?? ($config['centro_computo']['nombre'] ?? 'Departamento de Centro de Cómputo');
        $origenArea = $specs['cambio_origen_area']
            ?? $origenAreaObj?->nombre
            ?? 'Centro de Cómputo';
        $jefeOrigen = $specs['cambio_jefe_origen']
            ?? $origenDeptoObj?->encargado
            ?? ($config['centro_computo']['jefe'] ?: 'Jefe de Centro de Cómputo');

        $deptoNombre = $destinoDeptoObj?->nombre ?? 'Centro de Cómputo';
        $destinoArea = $destinoAreaObj?->nombre ?? $deptoNombre;

        $destNombre = $destinatarioNombre
            ?: ($specs['jefe_destino'] ?? null)
            ?: ($destinoDeptoObj?->encargado
                ?? $destinoAreaObj?->responsable
                ?? 'ENCARGADO DEL DEPARTAMENTO');

        $destCargo = $destinatarioCargo
            ?: ('JEFE DEL DEPARTAMENTO DE ' . mb_strtoupper($deptoNombre, 'UTF-8'));

        $nuevaAula = $specs['cambio_nueva_aula']
            ?? $inventario->aula
            ?? $inventario->salon?->nombre
            ?? ($specs['aula'] ?? null)
            ?? '—';

        $motivoFinal = $motivo
            ?: ($solicitudUbicacion['motivo'] ?? null)
            ?: ($specs['cambio_motivo'] ?? null);

        // Entrega: Usuario autenticado o soporte técnico institucional
        $nombreEntrega = '';
        if (auth()->check()) {
            $u = auth()->user();
            $nombreEntrega = self::unirNombre($u->name, $u->apellido_paterno ?? '', $u->apellido_materno ?? '');
        }
        if ($nombreEntrega === '') {
            $nombreEntrega = $config['centro_computo']['jefe'] ?: 'SOPORTE TÉCNICO';
        }

        // Fecha en formato institucional (ej. 28/Octubre/2026)
        $meses = [
            1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
            5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
            9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
        ];
        $ahora = now();
        $fechaTexto = $ahora->day . '/' . ($meses[$ahora->month] ?? $ahora->format('m')) . '/' . $ahora->year;

        $camposActivos = $camposSeleccionados ?? [
            'num_serie',
            'origen',
            'destino',
            'jefe_destino',
            'fecha_cambio',
        ];

        return array_merge([
            'config' => $config,
            'inventario' => $inventario,
            'equipos' => $equipos,
            'fecha' => $fechaTexto,
            'fechaCorta' => $ahora->format('d/m/Y'),
            'hora' => $ahora->format('H:i'),
            'receptor' => $inventario->receptor_nombre ?: '—',
            'tipoPropiedad' => $inventario->tipo_propiedad ?? 'Propio',
            'origenDepto' => $origenDepto,
            'origenArea' => $origenArea,
            'jefeOrigen' => $jefeOrigen,
            'destinoDepto' => $deptoNombre,
            'destinoArea' => $destinoArea,
            'jefeDestino' => $destNombre,
            'nuevaAula' => $nuevaAula,
            'destinatarioNombre' => mb_strtoupper($destNombre, 'UTF-8'),
            'destinatarioCargo' => mb_strtoupper($destCargo, 'UTF-8'),
            'destinatarioDepto' => mb_strtoupper($deptoNombre, 'UTF-8'),
            'nombreEntrega' => mb_strtoupper($nombreEntrega, 'UTF-8'),
            'cargoEntrega' => 'SOPORTE TÉCNICO',
            'deptoEntrega' => mb_strtoupper($config['centro_computo']['nombre'] ?? 'DEPARTAMENTO DE CENTRO DE CÓMPUTO', 'UTF-8'),
            'motivo' => $motivoFinal,
            'camposSeleccionados' => $camposActivos,
        ], self::logosInstitucionales($config));
    }

    /**
     * Genera el PDF del Formato de Cambio de Área.
     */
    public static function generarCambioArea(
        \App\Models\Inventario $inventario,
        ?string $motivo = null,
        ?string $destinatarioNombre = null,
        ?string $destinatarioCargo = null,
        ?array $camposSeleccionados = null
    ): \Barryvdh\DomPDF\PDF {
        return self::crearPdf(
            'pdf.formato-cambio-area',
            self::datosCambioArea($inventario, $motivo, $destinatarioNombre, $destinatarioCargo, $camposSeleccionados)
        );
    }

    /**
     * Descarga el Formato de Cambio de Área como StreamedResponse.
     */
    public static function descargarCambioArea(
        \App\Models\Inventario $inventario,
        ?string $motivo = null,
        ?string $destinatarioNombre = null,
        ?string $destinatarioCargo = null,
        ?array $camposSeleccionados = null
    ): StreamedResponse {
        $pdf = self::generarCambioArea($inventario, $motivo, $destinatarioNombre, $destinatarioCargo, $camposSeleccionados);
        $codigo = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) ($inventario->codigo ?: $inventario->num_serie ?: $inventario->id_inventario));

        return self::descargarPdf($pdf, 'formato-cambio-area-' . trim((string) $codigo, '-') . '.pdf');
    }
}

